<?php

namespace Tests\Feature;

use App\Models\Moneda;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\SeoService;
use Database\Seeders\PermisoSeeder;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * Lo que encontró la revisión de seguridad: cada caso es algo que antes se podía hacer.
 */
class SeguridadTiendaTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testseguridad';
    const TENANT_DOMAIN = 'testseguridad.test';

    /** @var Producto */
    private $visible;

    /** @var Producto */
    private $oculto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            (new PermisoSeeder())->run();
            $proveedor = Proveedor::create(['nombre' => 'Droguería'])->id;
            $moneda = Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true])->id;
            $this->visible = Producto::create(['proveedor_id' => $proveedor, 'descripcion' => 'Alcohol en gel', 'precio' => 10, 'moneda_id' => $moneda, 'disponible' => true, 'stock' => 5]);
            $this->oculto = Producto::create(['proveedor_id' => $proveedor, 'descripcion' => 'Jarabe retirado', 'precio' => 10, 'moneda_id' => $moneda, 'disponible' => false, 'stock' => 5]);
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    private function urlDe(Producto $producto): string
    {
        return $this->enTenant(function () use ($producto) {
            return $this->urlTenant('producto/' . $producto->slugUrl() . '/' . $producto->id);
        });
    }

    /** @test */
    public function un_producto_oculto_no_se_ve_ni_se_puede_pedir()
    {
        $this->get($this->urlDe($this->visible))->assertOk();
        $this->get($this->urlDe($this->oculto))->assertNotFound();

        $this->postJson($this->urlTenant('carrito/agregar/' . $this->oculto->id), ['cantidad' => 1], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertJson(['success' => false]);
        $this->assertArrayNotHasKey($this->oculto->id, session('carrito', []));

        // Si se ocultó con el producto ya en el carrito, sale antes de mandar el pedido.
        $this->withSession(['carrito' => [$this->oculto->id => 2, $this->visible->id => 1]])
            ->get($this->urlTenant('carrito/checkout'))->assertOk()->assertSee('ya no está a la venta');
        $this->assertSame([$this->visible->id => 1], session('carrito'));
    }

    /** @test */
    public function quien_edita_productos_si_ve_el_oculto_para_revisarlo()
    {
        $admin = $this->enTenant(function () {
            return User::create(['name' => 'Dueño', 'email' => 'duenio@' . self::TENANT_DOMAIN, 'password' => bcrypt('secreto'), 'is_admin' => true, 'activo' => true]);
        });

        $this->actingAs($admin)->get($this->urlDe($this->oculto))->assertOk();
    }

    /** @test */
    public function la_cantidad_tiene_que_ser_un_numero_entero_positivo()
    {
        $url = $this->urlTenant('carrito/agregar/' . $this->visible->id);

        foreach (['abc', '0', '-3', '1.5'] as $cantidad) {
            $this->postJson($url, ['cantidad' => $cantidad])->assertStatus(422);
        }
        $this->assertEmpty(session('carrito', []));

        $this->postJson($url, ['cantidad' => '2'], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => true]);
        $this->assertSame([$this->visible->id => 2], session('carrito'));
    }

    /** @test */
    public function la_descripcion_detallada_no_ejecuta_codigo_ni_la_guardada_antes()
    {
        // Guardada directo en la base, como quedó lo que se cargó antes de esta corrección.
        $this->enTenant(function () {
            $this->visible->forceFill(['detalle' => '<p>Uso externo</p><img src="x" onerror="alert(1)"><script>alert(2)</script>'])->save();
        });

        $this->get($this->urlDe($this->visible))->assertOk()
            ->assertSee('<p>Uso externo</p>', false)
            ->assertDontSee('alert(1)', false)
            ->assertDontSee('alert(2)', false);
    }

    /** @test */
    public function un_nombre_con_script_no_rompe_el_json_ld()
    {
        $json = SeoService::jsonLd(['name' => 'Crema </script><script>alert(1)</script>']);

        $this->assertStringNotContainsString('</script>', $json);
        $this->assertSame('Crema </script><script>alert(1)</script>', json_decode($json, true)['name']);
    }

    /** @test */
    public function las_respuestas_llevan_cabeceras_de_seguridad()
    {
        $this->get($this->urlTenant('/'))
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Powered-By');
    }

    /**
     * La portada del dominio central es la landing, pública. Antes daba 404: la
     * portada de las tiendas, registrada después con la misma dirección, la pisaba.
     *
     * @test
     */
    public function la_portada_del_dominio_central_es_la_landing()
    {
        $central = config('tenancy.central_domains')[0];

        // Sin WhatsApp ni correo, no hay botones de contacto rotos; la firma del pie sí.
        config(['plataforma.whatsapp' => '', 'plataforma.email' => '']);
        $this->get('http://' . $central . '/')
            ->assertOk()
            ->assertSee('<title>TiendaWA · Tu tienda online con los pedidos por WhatsApp</title>', false)
            ->assertDontSee('Quiero mi tienda')
            ->assertSee('Creado por')
            ->assertSee('href="https://wa.me/542915387194"', false)
            ->assertSee('img/tiendawa/icono.svg" type="image/svg+xml"', false)
            ->assertSee('rel="apple-touch-icon"', false);
        foreach (['icono.svg', 'favicon.ico', 'apple-touch-icon.png'] as $icono) {
            $this->assertFileExists(public_path('img/tiendawa/' . $icono));
        }

        config(['plataforma.whatsapp' => '+54 9 11 1234-5678']);
        $this->get('http://' . $central . '/')
            ->assertSee('https://wa.me/5491112345678?text=', false)
            ->assertSee('Quiero mi tienda');

        // Los subdominios de ejemplo usan el dominio de la plataforma del .env.
        config(['tenancy.central_domains' => array_merge(['otraplataforma.com'], config('tenancy.central_domains'))]);
        $this->get('http://' . $central . '/')
            ->assertSee('tunegocio.otraplataforma.com/admin')
            ->assertDontSee('tiendawa.com.ar');
        config(['tenancy.central_domains' => array_values(array_diff(config('tenancy.central_domains'), ['otraplataforma.com']))]);

        // www va al dominio sin www, con el mismo camino.
        $this->get('http://www.' . $central . '/?utm_source=ig')
            ->assertStatus(301)
            ->assertRedirect('http://' . $central . '/?utm_source=ig');

        // Una página que no existe en la plataforma: la suya, no la de una tienda. (Antes
        // de pedir una tienda: en la prueba la tienda queda inicializada entre pedidos.)
        $this->get('http://' . $central . '/no-existe')->assertNotFound()
            ->assertSee('Esta página no existe')->assertSee('NO HAY')->assertDontSee('Tienda MC');

        // En una tienda "/" sigue siendo la tienda.
        $this->get($this->urlTenant('/'))->assertOk()->assertDontSee('Tu tienda online con los pedidos');
    }

    /**
     * En una instancia de pruebas (PLATAFORMA_LANDING=false) la portada no repite la
     * landing: da NO HAY, como una página que no existe. La consola sigue en su lugar.
     *
     * @test
     */
    public function sin_landing_la_portada_del_dominio_central_da_no_hay()
    {
        $central = config('tenancy.central_domains')[0];
        config(['plataforma.landing' => false]);

        $this->get('http://' . $central . '/')->assertNotFound()
            ->assertSee('NO HAY')->assertDontSee('Tu tienda online con los pedidos');
        $this->get('http://' . $central . '/' . config('plataforma.ruta') . '/login')->assertOk();
    }

    /**
     * Una tienda dada de baja: el cartel de CERRADO, y al dueño el contacto de la plataforma.
     *
     * @test
     */
    public function una_tienda_inactiva_muestra_el_cartel_de_cerrado()
    {
        \App\Models\Tenant::find(self::TENANT_ID)->update(['activo' => false]);
        config(['plataforma.whatsapp' => '542915387194']);

        $this->get($this->urlTenant('/'))->assertStatus(503)
            ->assertSee('Esta tienda está cerrada')
            ->assertSee('CERRADO')
            ->assertSee('https://wa.me/542915387194?text=', false);
    }

    /** @test */
    public function rutas_internas_del_formulario_piden_permiso()
    {
        $sinPermisos = $this->enTenant(function () {
            $perfil = \App\Models\Perfil::create(['nombre' => 'Mirón', 'activo' => true]);

            return User::create(['name' => 'Mirón', 'email' => 'miron@' . self::TENANT_DOMAIN, 'password' => bcrypt('secreto'), 'is_admin' => true, 'activo' => true, 'perfil_id' => $perfil->id]);
        });

        $this->actingAs($sinPermisos)->getJson($this->urlTenant('admin/productos/preview-slug?descripcion=x'))->assertStatus(403);
    }

    /** @test */
    public function no_se_leen_archivos_del_servidor_por_la_ruta_del_paquete()
    {
        $this->assertFalse(\Route::has('stancl.tenancy.asset'));
        $this->get('http://' . self::TENANT_DOMAIN . '/tenancy/assets/../../../composer.json')->assertNotFound();
        $this->get($this->urlTenant('tenancy/assets/.gitignore'))->assertNotFound();
    }

    /** @test */
    public function una_sesion_no_sirve_en_otra_tienda()
    {
        $this->withSession(['_tenant_id' => 'otra-tienda'])->get($this->urlTenant('/'))->assertStatus(403);
    }

    /** @test */
    public function mirar_productos_no_deja_afuera_del_ingreso()
    {
        for ($i = 0; $i < 12; $i++) {
            $this->get($this->urlDe($this->visible))->assertOk();
        }

        $this->post($this->urlTenant('login'), ['email' => 'nadie@ejemplo.com', 'password' => 'incorrecta'])->assertStatus(302);
    }

    /** @test */
    public function solo_se_borran_archivos_de_la_propia_tienda()
    {
        \Storage::fake('public');
        $ajeno = 'otra-tienda/config/logo.png';
        $propio = self::TENANT_ID . '/productos/foto.webp';
        \Storage::disk('public')->put($ajeno, 'x');
        \Storage::disk('public')->put($propio, 'x');

        $this->enTenant(function () use ($ajeno, $propio) {
            // Un producto que ya quedó apuntando a un archivo ajeno: cambiarle la foto no lo borra.
            foreach ([$ajeno, self::TENANT_ID . '/../' . $ajeno, $propio] as $ruta) {
                $this->visible->forceFill(['url_imagen' => $ruta])->save();
                (new \App\Services\GaleriaProducto())->sincronizar($this->visible, ['url:https://ejemplo.com/nueva.jpg'], []);
            }
        });

        \Storage::disk('public')->assertExists($ajeno);
        \Storage::disk('public')->assertMissing($propio);
    }

    /** @test */
    public function una_direccion_mal_armada_no_da_error()
    {
        $enorme = '99999999999999999999';

        // Un id que no puede existir: no encontrado.
        foreach (['proveedor', 'etiqueta', 'menu_id'] as $parametro) {
            foreach (['abc', '1.5', '1e5', '-1', $enorme] as $valor) {
                $this->get($this->urlTenant("productos/ajax?{$parametro}={$valor}"))->assertNotFound();
            }
        }
        foreach (['proveedor', 'etiqueta', 'menu'] as $parametro) {
            $this->get($this->urlTenant("?{$parametro}={$enorme}"))->assertNotFound();
        }

        // Un filtro que no tiene la forma esperada: se ignora y se ven los productos.
        foreach (['filtros=x', 'filtros[abc]=x', "filtros[{$enorme}]=x", 'filtros[1][]=x', 'especificacion[]=x', 'especificacion=%FF'] as $consulta) {
            $this->get($this->urlTenant('productos/ajax?' . $consulta))->assertOk()->assertJson(['total' => 1]);
        }
        foreach (['f1[]=x', 'especificacion[]=x', 'especificacion=%FF'] as $consulta) {
            $this->get($this->urlTenant('?' . $consulta))->assertOk()->assertSee('Alcohol en gel');
        }
        $etiqueta = $this->enTenant(function () {
            return \App\Models\Etiqueta::create(['nombre' => 'Forma', 'visible_usuarios' => true])->id;
        });
        $this->get($this->urlTenant("productos/ajax?etiqueta={$etiqueta}&etiqueta_valor[]=x"))->assertOk();

        // Bien armada, sigue filtrando.
        $proveedor = $this->visible->proveedor_id;
        $this->get($this->urlTenant("productos/ajax?proveedor={$proveedor}"))->assertOk()->assertJson(['total' => 1]);
        $this->get($this->urlTenant('productos/ajax?proveedor=' . ($proveedor + 1)))->assertOk()->assertJson(['total' => 0]);
        $this->get($this->urlTenant("productos/ajax?filtros[{$etiqueta}]=Redonda"))->assertOk()->assertJson(['total' => 0]);
    }

    /** @test */
    public function el_mismo_envio_no_crea_dos_pedidos()
    {
        $carrito = [$this->visible->id => 1];
        $datos = [
            'nombre' => 'Ana', 'apellido' => 'Pérez', 'email' => 'ana@ejemplo.com', 'celular' => '1155555555',
            'direccion' => 'Calle 1', 'localidad' => 'CABA', 'provincia' => 'BA', 'cp' => '1000',
            'envio' => '0b0e7c1e-6a53-4c55-9a1b-0c3f0e1f2a3b',
        ];
        $enviar = function (array $carrito) use ($datos) {
            return $this->withSession(['carrito' => $carrito])->post($this->urlTenant('carrito/enviar'), $datos);
        };
        $pedidos = function () {
            return $this->enTenant(function () { return \App\Models\Pedido::count(); });
        };

        $this->withSession(['carrito' => $carrito])->get($this->urlTenant('carrito/checkout'))->assertOk()->assertSee('name="envio"', false);

        $whatsapp = $enviar($carrito)->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('api.whatsapp.com', $whatsapp);

        // El segundo clic: con el carrito todavía lleno (llegaron juntos) o ya vacío.
        $enviar($carrito)->assertRedirect($whatsapp);
        $this->assertEmpty(session('carrito', []));
        $enviar([])->assertRedirect($whatsapp);
        $this->assertSame(1, $pedidos());

        // Volvió atrás y cambió el carrito: es otro pedido.
        $enviar([$this->visible->id => 2])->assertRedirect();
        $this->assertSame(2, $pedidos());
    }
}
