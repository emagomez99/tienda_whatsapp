<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\Moneda;
use App\Models\Perfil;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use Database\Seeders\PermisoSeeder;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * El catálogo de punta a punta, como lo usa el dueño de la tienda desde el panel:
 * crear una característica, una categoría que la pide y un producto; después
 * borrar la característica y la categoría y comprobar que nada queda roto ni
 * huérfano. También lo que no tiene que pasar nunca: que un nombre escrito por
 * alguien del equipo se ejecute como HTML, en el panel o en la tienda.
 */
class CicloDelCatalogoTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testciclocatalogo';
    const TENANT_DOMAIN = 'testciclocatalogo.test';

    const MALICIOSO = '<img src=x onerror=alert(1)>';

    /** @var array */
    protected $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();

        $this->enTenant(function () {
            (new PermisoSeeder())->run();
            $this->ids = [
                'proveedor' => Proveedor::create(['nombre' => 'Proveedor'])->id,
                'moneda'    => Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true])->id,
            ];
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    /** El dueño (sin perfil: puede todo) o alguien con un perfil que sólo tiene esos permisos. */
    private function como(?array $permisos = null)
    {
        $usuario = $this->enTenant(function () use ($permisos) {
            $perfilId = null;
            if ($permisos !== null) {
                $perfil = Perfil::create(['nombre' => 'Perfil ' . uniqid(), 'activo' => true]);
                $perfil->permisos()->sync(Permiso::whereIn('nombre', $permisos)->pluck('id'));
                $perfilId = $perfil->id;
            }

            return User::create([
                'name' => 'Persona', 'email' => uniqid() . '@' . self::TENANT_DOMAIN, 'password' => bcrypt('secreto'),
                'is_admin' => true, 'activo' => true, 'perfil_id' => $perfilId,
            ]);
        });

        return $this->actingAs($usuario);
    }

    private function producto(array $extra = []): array
    {
        return $extra + [
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => 'Coca 1,5', 'stock' => 0,
            'precio' => 100, 'moneda_id' => $this->ids['moneda'], 'modo_precio_venta' => Producto::MODO_PRECIO_MANUAL,
            'disponible' => 1,
        ];
    }

    /** @test */
    public function crear_y_borrar_caracteristica_categoria_y_producto_no_deja_nada_roto()
    {
        // 1. Una característica y una categoría que la pide como obligatoria (más una nueva, escrita ahí).
        $this->como()->post($this->urlTenant('admin/etiquetas'), ['nombre' => 'Sabor', 'visible_usuarios' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $sabor = $this->enTenant(function () { return Etiqueta::where('nombre', 'Sabor')->value('id'); });

        $this->como()->post($this->urlTenant('admin/categorias'), [
            'nombre' => 'Gaseosas', 'visible' => 1,
            'caracteristicas' => [
                ['etiqueta_id' => $sabor, 'obligatoria' => 1],
                ['nueva' => 'Contenido', 'obligatoria' => 0],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        [$gaseosas, $contenido] = $this->enTenant(function () use ($sabor) {
            $categoria = Categoria::where('nombre', 'Gaseosas')->firstOrFail();
            $this->assertSame(['Sabor', 'Contenido'], $categoria->caracteristicas->pluck('nombre')->all());
            $this->assertTrue((bool) $categoria->caracteristicas->firstWhere('id', $sabor)->pivot->obligatoria);

            return [$categoria->id, Etiqueta::where('nombre', 'Contenido')->value('id')];
        });

        // 2. Un producto en esa categoría: sin la obligatoria no se guarda; con ella sí.
        $this->como()->post($this->urlTenant('admin/productos'), $this->producto(['categorias' => [$gaseosas]]))
            ->assertSessionHasErrors();
        $this->enTenant(function () { $this->assertSame(0, Producto::count()); });

        $this->como()->post($this->urlTenant('admin/productos'), $this->producto([
            'categorias' => [$gaseosas],
            'etiquetas'  => [
                ['etiqueta_id' => $sabor, 'valor' => 'Cola'],
                ['etiqueta_id' => $contenido, 'valor' => '1,5 litros'],
            ],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $producto = $this->enTenant(function () {
            $producto = Producto::where('descripcion', 'Coca 1,5')->firstOrFail();
            $this->assertEqualsCanonicalizing(['Cola', '1,5 litros'], $producto->etiquetas->pluck('pivot.valor')->all());

            return $producto->id;
        });

        // La lista de características dice dónde se pide cada una.
        // Y el aviso de borrar cuenta que la categoría la deja de pedir.
        $this->como()->get($this->urlTenant('admin/etiquetas'))->assertOk()->assertSee('La pide: Gaseosas')
            ->assertSee('Además, la categoría Gaseosas ya no la va a pedir.');

        // 3. Se borra la característica obligatoria: desaparece de la categoría y del producto, y todo sigue abriendo.
        $this->como()->delete($this->urlTenant('admin/etiquetas/' . $sabor))->assertRedirect()->assertSessionHasNoErrors();

        $this->enTenant(function () use ($sabor, $gaseosas, $producto) {
            $this->assertNull(Etiqueta::find($sabor));
            $this->assertSame(['Contenido'], Categoria::find($gaseosas)->caracteristicas->pluck('nombre')->all());
            $this->assertSame(['1,5 litros'], Producto::find($producto)->etiquetas->pluck('pivot.valor')->all());
            $this->assertSame(0, \DB::table('etiqueta_valores')->where('etiqueta_id', $sabor)->count(), 'No quedan valores huérfanos.');
            $this->assertSame(0, \DB::table('producto_etiqueta')->where('etiqueta_id', $sabor)->count(), 'No quedan valores huérfanos en productos.');
        });

        foreach (['admin/etiquetas', 'admin/categorias', 'admin/categorias/' . $gaseosas . '/edit', 'admin/productos', 'admin/productos/' . $producto . '/edit', 'admin/productos/create'] as $pantalla) {
            $this->como()->get($this->urlTenant($pantalla))->assertOk();
        }

        // El producto se puede volver a guardar: ya no se le exige lo que se borró.
        $this->como()->put($this->urlTenant('admin/productos/' . $producto), $this->producto([
            'categorias' => [$gaseosas],
            'etiquetas'  => [['etiqueta_id' => $contenido, 'valor' => '2 litros']],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        // 4. Se borra la categoría: el producto queda, sin categoría, y se sigue pudiendo abrir y guardar.
        $this->como()->delete($this->urlTenant('admin/categorias/' . $gaseosas))->assertRedirect()->assertSessionHasNoErrors();

        $this->enTenant(function () use ($gaseosas, $producto, $contenido) {
            $this->assertNull(Categoria::find($gaseosas));
            $this->assertNotNull(Producto::find($producto), 'Borrar la categoría no borra el producto.');
            $this->assertSame(0, Producto::find($producto)->categorias()->count());
            $this->assertSame(1, Producto::sinCategoria()->count());
            $this->assertNotNull(Etiqueta::find($contenido), 'Borrar la categoría no borra sus características.');
            $this->assertSame(0, \DB::table('categoria_caracteristica')->where('categoria_id', $gaseosas)->count());
            $this->assertSame(0, \DB::table('categoria_producto')->where('categoria_id', $gaseosas)->count());
        });

        $this->como()->get($this->urlTenant('admin/productos/' . $producto . '/edit'))->assertOk();
        $this->como()->put($this->urlTenant('admin/productos/' . $producto), $this->producto())->assertRedirect()->assertSessionHasNoErrors();

        // 5. Se borra el producto: no quedan sus valores colgando.
        $this->como()->delete($this->urlTenant('admin/productos/' . $producto))->assertRedirect()->assertSessionHasNoErrors();
        $this->enTenant(function () use ($producto) {
            $this->assertNull(Producto::find($producto));
            $this->assertSame(0, \DB::table('producto_etiqueta')->where('producto_id', $producto)->count());
        });
        $this->como()->get($this->urlTenant('admin/etiquetas'))->assertOk();
        $this->como()->get($this->urlTenant('/'))->assertOk();
    }

    /** @test */
    public function dos_veces_el_mismo_nombre_no_duplica_ni_rompe()
    {
        $this->como()->post($this->urlTenant('admin/etiquetas'), ['nombre' => 'Marca', 'visible_usuarios' => 1])->assertSessionHasNoErrors();
        // El doble clic en "Crear": la segunda vuelve con el error, no con una página rota.
        $this->como()->post($this->urlTenant('admin/etiquetas'), ['nombre' => 'Marca', 'visible_usuarios' => 1])->assertSessionHasErrors('nombre');
        $this->como()->post($this->urlTenant('admin/etiquetas'), ['nombre' => '', 'visible_usuarios' => 1])->assertSessionHasErrors('nombre');
        $this->como()->post($this->urlTenant('admin/etiquetas'), ['nombre' => str_repeat('a', 300)])->assertSessionHasErrors('nombre');
        // Los mensajes empiezan con mayúscula aunque arranquen con el nombre del campo.
        $this->assertSame('El nombre no puede tener más de 255 letras.', session('errors')->first('nombre'));

        // "marca" y "Márca" son "Marca": ni con otras mayúsculas ni con tildes se crea otra.
        foreach (['marca', ' MARCA ', 'Márca'] as $parecido) {
            $this->como()->post($this->urlTenant('admin/etiquetas'), ['nombre' => $parecido, 'visible_usuarios' => 1])->assertSessionHasErrors('nombre');
            $this->assertStringContainsString('Ya hay una característica que se llama «Marca»', session('errors')->first('nombre'));
        }
        // Tampoco renombrando otra; pero a la propia sí se le puede cambiar la mayúscula.
        $otra = $this->enTenant(function () { return Etiqueta::create(['nombre' => 'Sabor', 'visible_usuarios' => true])->id; });
        $this->como()->put($this->urlTenant('admin/etiquetas/' . $otra), ['nombre' => 'marca', 'visible_usuarios' => 1])->assertSessionHasErrors('nombre');
        $this->como()->put($this->urlTenant('admin/etiquetas/' . $otra), ['nombre' => 'SABOR', 'visible_usuarios' => 1])->assertSessionHasNoErrors();
        // Dos repetidas de antes (se podían crear) se siguen pudiendo editar sin renombrarlas.
        $vieja = $this->enTenant(function () { return Etiqueta::create(['nombre' => 'MARCA', 'visible_usuarios' => true])->id; });
        $this->como()->put($this->urlTenant('admin/etiquetas/' . $vieja), ['nombre' => 'MARCA', 'visible_usuarios' => 0])->assertSessionHasNoErrors();
        $this->enTenant(function () use ($otra, $vieja) {
            $this->assertSame('SABOR', Etiqueta::find($otra)->nombre);
            $this->assertFalse((bool) Etiqueta::find($vieja)->visible_usuarios);
            Etiqueta::whereIn('id', [$otra, $vieja])->delete();
        });

        // Escrita en una categoría con otras mayúsculas: usa la que ya existe.
        $this->como()->post($this->urlTenant('admin/categorias'), [
            'nombre' => 'Almacén', 'visible' => 1, 'caracteristicas' => [['nueva' => '  marca ', 'obligatoria' => 0]],
        ])->assertSessionHasNoErrors();

        $this->enTenant(function () {
            $this->assertSame(1, Etiqueta::count());
            $this->assertSame(['Marca'], Categoria::where('nombre', 'Almacén')->firstOrFail()->caracteristicas->pluck('nombre')->all());
        });
    }

    /** @test */
    public function un_nombre_con_html_no_se_ejecuta_en_ninguna_pantalla()
    {
        [$categoria, $producto] = $this->enTenant(function () {
            $etiqueta  = Etiqueta::create(['nombre' => self::MALICIOSO, 'visible_usuarios' => true, 'global' => true]);
            $categoria = Categoria::create(['nombre' => self::MALICIOSO, 'visible' => true, 'orden' => 1]);
            $categoria->caracteristicas()->sync([$etiqueta->id => ['obligatoria' => false, 'orden' => 0]]);

            $producto = Producto::create([
                'proveedor_id' => $this->ids['proveedor'], 'descripcion' => self::MALICIOSO, 'precio' => 100, 'stock' => 5,
                'moneda_id' => $this->ids['moneda'], 'modo_precio_venta' => Producto::MODO_PRECIO_MANUAL, 'disponible' => true,
            ]);
            $producto->categorias()->sync([$categoria->id]);
            $producto->etiquetas()->attach($etiqueta->id, ['valor' => self::MALICIOSO]);

            return [$categoria, $producto];
        });

        $pantallas = [
            'admin/etiquetas', 'admin/categorias', 'admin/categorias/' . $categoria->id . '/edit', 'admin/categorias/create',
            'admin/productos', 'admin/productos/create', 'admin/productos/' . $producto->id . '/edit', 'admin/menus/create',
            '/', 'categoria/' . $categoria->slug,
        ];
        foreach ($pantallas as $pantalla) {
            $html = $this->como()->get($this->urlTenant($pantalla))->assertOk()->getContent();
            // Ni como etiqueta HTML ni dentro de un <script> (ahí Laravel escribe <).
            $this->assertStringNotContainsString('<img src=x', $html, "El nombre se escribió sin escapar en {$pantalla}.");
        }
    }

    /**
     * Los avisos que arma JavaScript llevan nombres de productos y variantes: se
     * escriben como texto. Y el panel tiene showToast (antes sólo la tienda, y la
     * pantalla de Variantes lo llamaba igual).
     *
     * @test
     */
    public function los_avisos_de_javascript_escriben_texto_y_no_html()
    {
        $tienda = $this->get($this->urlTenant('/'))->assertOk()->getContent();
        $panel  = $this->como()->get($this->urlTenant('admin'))->assertOk()->getContent();

        foreach (['la tienda' => $tienda, 'el panel' => $panel] as $donde => $html) {
            $this->assertSame(1, substr_count($html, 'function showToast('), "showToast tiene que estar una sola vez en {$donde}.");
            $this->assertStringContainsString('document.createTextNode(', $html);
            $this->assertStringNotContainsString("' + message + '", $html, "El mensaje del aviso no se concatena como HTML en {$donde}.");
        }

        // Filtros en cascada de la tienda: ni lo que busca el visitante ni el nombre de la característica van crudos.
        $cascada = file_get_contents(resource_path('views/components/filtros-cascada.blade.php'));
        $this->assertStringNotContainsString('<strong>${busqueda}</strong>', $cascada);
        $this->assertStringNotContainsString('Seleccionar ${nombre}', $cascada);
    }

    /** @test */
    public function la_pantalla_vieja_de_todos_los_productos_lleva_a_caracteristicas()
    {
        $this->como()->get($this->urlTenant('admin/categorias/todos'))
            ->assertRedirect($this->urlTenant('admin/etiquetas'));
        // Sin sesión, como cualquier otra del panel: al inicio de sesión, no a la pantalla.
        auth()->logout();
        $this->get($this->urlTenant('admin/categorias/todos'))->assertRedirect($this->urlTenant('login'));
    }

    /** @test */
    public function cada_uno_llega_a_caracteristicas_segun_lo_que_puede()
    {
        // Con las dos: una sola opción en el menú (Categorías) y el botón para entrar.
        $html = $this->como(['dashboard.ver', 'categorias.ver', 'etiquetas.ver'])->get($this->urlTenant('admin/categorias'))->assertOk()->getContent();
        $this->assertStringContainsString($this->urlTenant('admin/etiquetas'), $html);
        $this->assertDoesNotMatchRegularExpression('/class="panel-menu-item[^"]*"[^>]*>\s*<i class="bi bi-ui-checks"><\/i> Características/', $html);

        // Sólo Características: la ve en el menú (si no, no tendría cómo llegar) y no puede entrar a Categorías.
        $html = $this->como(['dashboard.ver', 'etiquetas.ver'])->get($this->urlTenant('admin/etiquetas'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="panel-menu-item active"\s*aria-current="page"\s*>\s*<i class="bi bi-ui-checks"><\/i> Características/', $html);
        $this->assertStringNotContainsString('Volver a Categorías', $html);

        // Sólo Categorías: no ve el botón ni puede entrar escribiendo la dirección.
        $html = $this->como(['dashboard.ver', 'categorias.ver'])->get($this->urlTenant('admin/categorias'))->assertOk()->getContent();
        $this->assertStringNotContainsString('href="' . $this->urlTenant('admin/etiquetas') . '"', $html);
        $this->como(['dashboard.ver', 'categorias.ver'])->get($this->urlTenant('admin/etiquetas'))->assertRedirect();

        // Ver no alcanza para cambiar: ni crear, ni editar, ni borrar, ni tocar valores.
        $id = $this->enTenant(function () { return Etiqueta::create(['nombre' => 'Marca', 'visible_usuarios' => true])->id; });
        $soloVer = ['dashboard.ver', 'categorias.ver', 'etiquetas.ver'];
        $this->como($soloVer)->post($this->urlTenant('admin/etiquetas'), ['nombre' => 'Otra'])->assertRedirect();
        $this->como($soloVer)->put($this->urlTenant('admin/etiquetas/' . $id), ['nombre' => 'Cambiada', 'global' => 1, 'obligatoria_global' => 1])->assertRedirect();
        $this->como($soloVer)->delete($this->urlTenant('admin/etiquetas/' . $id))->assertRedirect();
        $this->como($soloVer)->post($this->urlTenant('admin/categorias'), ['nombre' => 'Nueva', 'visible' => 1])->assertRedirect();

        $this->enTenant(function () use ($id) {
            $etiqueta = Etiqueta::find($id);
            $this->assertNotNull($etiqueta);
            $this->assertSame('Marca', $etiqueta->nombre);
            $this->assertFalse((bool) $etiqueta->global);
            $this->assertSame(1, Etiqueta::count());
            $this->assertSame(0, Categoria::count());
        });
    }
}
