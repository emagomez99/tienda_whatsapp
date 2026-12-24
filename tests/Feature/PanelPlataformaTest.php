<?php

namespace Tests\Feature;

use App\Http\Controllers\Central\IngresoController;
use App\Http\Controllers\Central\TenantController;
use App\Mail\CorreoConCodigoParaEliminar;
use App\Mail\CorreoConCodigoParaIngresar;
use App\Models\Administrador;
use App\Models\Tenant;
use App\Services\CodigoPorCorreo;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * El panel de la plataforma (todas las tiendas): solo en el dominio central, en una
 * dirección que no se adivina (config plataforma.ruta), con su propio ingreso.
 */
class PanelPlataformaTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testpanelplataforma';
    const TENANT_DOMAIN = 'testpanelplataforma.test';

    const EMAIL = 'test-panel@tiendawa.test';
    const CLAVE = 'una-clave-bien-larga';
    const OTRO  = 'nuevo-admin@tiendawa.test';

    /** @var string http://{primer dominio central}/3devs.tenants */
    private $panel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        // La tabla es de la base real (como las tiendas de prueba): se limpia antes y después.
        Administrador::whereIn('email', [self::EMAIL, self::OTRO])->delete();
        Administrador::create(['nombre' => 'Prueba', 'email' => self::EMAIL, 'password' => Hash::make(self::CLAVE)]);

        $this->panel = 'http://' . config('tenancy.central_domains')[0] . '/' . config('plataforma.ruta');
    }

    protected function tearDown(): void
    {
        Administrador::whereIn('email', [self::EMAIL, self::OTRO])->delete();
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    /**
     * Entra como en la consola: la contraseña y después el código que llega al correo.
     * Si la contraseña no pasa, devuelve esa respuesta.
     */
    private function ingresar(string $email, string $clave)
    {
        Mail::fake();
        $respuesta = $this->post($this->panel . '/login', ['email' => $email, 'password' => $clave]);
        if (!$respuesta->isRedirect($this->panel . '/login/codigo')) {
            return $respuesta;
        }

        return $this->post($this->panel . '/login/codigo', ['codigo' => $this->codigoEnviado(CorreoConCodigoParaIngresar::class)]);
    }

    /** Elimina la tienda como en la consola: pide el código, lo lee del correo y lo escribe. */
    private function eliminarConCodigo(string $slug)
    {
        Mail::fake();
        $tienda = $this->panel . '/tiendas/' . $slug;
        $this->post($tienda . '/eliminar')->assertRedirect($tienda . '/eliminar');

        return $this->delete($tienda, ['codigo' => $this->codigoEnviado()]);
    }

    /** El código del último correo de ese tipo que se mandó. */
    private function codigoEnviado(string $tipo = CorreoConCodigoParaEliminar::class): string
    {
        $codigo = '';
        Mail::assertSent($tipo, function ($correo) use (&$codigo) {
            $codigo = $correo->codigo;

            return $correo->hasTo(self::EMAIL);
        });

        return $codigo;
    }

    /**
     * Sin haber entrado, el panel "no existe": ni siquiera lleva al ingreso, para no
     * delatar dónde está. Solo /login (la dirección completa) muestra el formulario.
     *
     * @test
     */
    public function sin_haber_entrado_todo_da_404_menos_el_login()
    {
        $this->get($this->panel)->assertNotFound()->assertSee('NO HAY')->assertDontSee('/login');
        $this->get($this->panel . '/login')->assertOk()->assertSee('SOLO PERSONAL')->assertSee('noindex', false);

        $this->delete($this->panel . '/tiendas/' . self::TENANT_ID)->assertNotFound();
        $this->post($this->panel . '/tiendas', ['slug' => 'colada'])->assertNotFound();
        $this->assertNotNull(Tenant::find(self::TENANT_ID));

        // La dirección vieja no existe, ni lleva a la nueva (no la delata).
        $this->get('http://' . config('tenancy.central_domains')[0] . '/tenants')
            ->assertNotFound()->assertDontSee(config('plataforma.ruta'));

        // Desde el dominio de una tienda, el panel no existe.
        $this->get($this->urlTenant(config('plataforma.ruta') . '/login'))->assertNotFound();
    }

    /**
     * Con el correo y la contraseña no alcanza: hace falta el código que llega al correo.
     *
     * @test
     */
    public function para_entrar_hace_falta_el_codigo_que_llega_al_correo()
    {
        Mail::fake();
        $login = $this->panel . '/login';

        // Sin haber escrito la contraseña, no hay código que escribir.
        $this->get($login . '/codigo')->assertRedirect($login);

        $this->post($login, ['email' => self::EMAIL, 'password' => self::CLAVE, 'recordarme' => '1'])->assertRedirect($login . '/codigo');
        $this->assertGuest('plataforma');
        $this->get($this->panel)->assertNotFound();
        Mail::assertSent(CorreoConCodigoParaIngresar::class, function ($correo) {
            return $correo->hasTo(self::EMAIL) && $correo->ip === '127.0.0.1';
        });
        $codigo = $this->codigoEnviado(CorreoConCodigoParaIngresar::class);
        $this->get($login . '/codigo')->assertOk()
            ->assertSee('Te mandamos un código de 6 números a <strong>' . self::EMAIL . '</strong>', false);

        $mal = $codigo === '000000' ? '111111' : '000000';
        $this->post($login . '/codigo', ['codigo' => $mal])->assertRedirect($login . '/codigo')
            ->assertSessionHasErrors(['codigo' => 'Ese no es el código. Te quedan 4 intentos.']);
        $this->assertGuest('plataforma');

        $this->post($login . '/codigo', ['codigo' => $codigo])->assertRedirect($this->panel);
        $this->assertAuthenticated('plataforma');
        $this->get($this->panel)->assertOk();
        $this->assertNotNull(Administrador::where('email', self::EMAIL)->value('remember_token'));   // "Recordarme"

        // Usado, no sirve otra vez.
        $this->post($this->panel . '/salir');
        $this->post($login . '/codigo', ['codigo' => $codigo])->assertRedirect($login);
        $this->assertGuest('plataforma');
    }

    /** @test */
    public function el_codigo_para_entrar_vence_y_aguanta_cinco_intentos()
    {
        Mail::fake();
        $login = $this->panel . '/login';
        $conClave = function () use ($login) {
            return $this->post($login, ['email' => self::EMAIL, 'password' => self::CLAVE]);
        };

        // Escribir la contraseña otra vez enseguida no manda otro: sigue valiendo el primero.
        $conClave()->assertRedirect($login . '/codigo');
        $conClave()->assertRedirect($login . '/codigo')->assertSessionHas('aviso', 'Ya te mandamos un código hace un momento: usá ese.');
        Mail::assertSent(CorreoConCodigoParaIngresar::class, 1);
        $codigo = $this->codigoEnviado(CorreoConCodigoParaIngresar::class);
        $mal = $codigo === '000000' ? '111111' : '000000';

        // Cinco equivocados y deja de valer, aunque después llegue el bueno.
        for ($i = 1; $i < CodigoPorCorreo::INTENTOS; $i++) {
            $this->post($login . '/codigo', ['codigo' => $mal])->assertSessionHasErrors('codigo');
        }
        $this->post($login . '/codigo', ['codigo' => $mal])->assertRedirect($login)
            ->assertSessionHasErrors(['email' => 'El código venció o se probó demasiadas veces. Escribí de nuevo tu contraseña para recibir otro.']);
        $this->post($login . '/codigo', ['codigo' => $codigo])->assertRedirect($login);
        $this->assertGuest('plataforma');

        // Otro, recién al minuto.
        $conClave()->assertSessionHasErrors(['email' => 'Ya pediste un código hace un momento. Podés pedir otro en 1 minuto.']);
        $this->travel(IngresoController::ESPERA_ENTRE_CODIGOS + 1)->minutes();
        $conClave()->assertRedirect($login . '/codigo');
        Mail::assertSent(CorreoConCodigoParaIngresar::class, 2);

        // Y vence a los diez minutos.
        $codigo = $this->codigoEnviado(CorreoConCodigoParaIngresar::class);
        $this->travel(CodigoPorCorreo::MINUTOS + 1)->minutes();
        $this->post($login . '/codigo', ['codigo' => $codigo])->assertRedirect($login)->assertSessionHasErrors('email');
        $this->assertGuest('plataforma');
    }

    /** @test */
    public function pedir_codigos_nuevos_no_da_intentos_sin_fin()
    {
        $login = $this->panel . '/login';
        $clave = ['email' => self::EMAIL, 'password' => self::CLAVE];
        $aviso = '/^Se escribieron demasiados códigos equivocados\. Probá de nuevo en \d+ minutos\.$/';

        // Tres códigos, cinco equivocaciones con cada uno.
        for ($i = 1; $i <= CodigoPorCorreo::FALLOS_POR_HORA; $i++) {
            if ($i % CodigoPorCorreo::INTENTOS === 1) {
                $this->travel(IngresoController::ESPERA_ENTRE_CODIGOS + 1)->minutes();
                Mail::fake();
                $this->post($login, $clave)->assertRedirect($login . '/codigo');
                $codigo = $this->codigoEnviado(CorreoConCodigoParaIngresar::class);
            }
            $respuesta = $this->post($login . '/codigo', ['codigo' => $codigo === '000000' ? '111111' : '000000']);
        }
        $respuesta->assertRedirect($login)->assertSessionHasErrors('email');
        $this->assertMatchesRegularExpression($aviso, session('errors')->first('email'));

        // Con la contraseña bien ya no manda otro…
        $this->travel(IngresoController::ESPERA_ENTRE_CODIGOS + 1)->minutes();
        Mail::fake();
        $this->post($login, $clave)->assertSessionHasErrors('email');
        $this->assertMatchesRegularExpression($aviso, session('errors')->first('email'));
        Mail::assertNothingSent();

        // …hasta que pasa la hora.
        $this->travel(61)->minutes();
        $this->ingresar(self::EMAIL, self::CLAVE)->assertRedirect($this->panel);
        $this->assertAuthenticated('plataforma');
    }

    /**
     * Si el correo no sale no se puede entrar; con PLATAFORMA_CODIGO_AL_INGRESAR=false
     * (desde el servidor) se entra con la contraseña sola, como antes.
     *
     * @test
     */
    public function sin_correo_no_se_entra_salvo_que_se_apague_el_codigo()
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('El servidor de correo no responde'));
        $datos = ['email' => self::EMAIL, 'password' => self::CLAVE];

        $this->post($this->panel . '/login', $datos)->assertSessionHasErrors([
            'email' => 'No se pudo mandar el código por correo, así que no se puede entrar. Revisá la configuración de correo del servidor.',
        ]);
        $this->assertGuest('plataforma');

        config(['plataforma.codigo_al_ingresar' => false]);
        $this->post($this->panel . '/login', $datos)->assertRedirect($this->panel);
        $this->assertAuthenticated('plataforma');
    }

    /** @test */
    public function entra_con_su_clave_ve_las_tiendas_y_sale()
    {
        $this->ingresar(self::EMAIL, 'otra-clave')
            ->assertRedirect()
            ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);
        $this->assertGuest('plataforma');

        // El correo, sin importar mayúsculas.
        $this->ingresar(strtoupper(self::EMAIL), self::CLAVE)->assertRedirect($this->panel);
        $this->assertAuthenticated('plataforma');
        $this->assertNotNull(Administrador::where('email', self::EMAIL)->value('ultimo_ingreso_at'));

        // La lista, con el botón que abre el panel de cada tienda (el ingreso lo hace uno).
        $this->get($this->panel)->assertOk()
            ->assertSee('Entrar a la tienda')
            ->assertSee('href="http://' . self::TENANT_DOMAIN . '/admin"', false);

        // Ya adentro, el ingreso lleva a la lista.
        $this->get($this->panel . '/login')->assertRedirect($this->panel);

        $this->post($this->panel . '/salir')->assertRedirect($this->panel . '/login');
        $this->assertGuest('plataforma');
        $this->get($this->panel)->assertNotFound();
    }

    /**
     * De punta a punta: el formulario del panel crea la tienda (esquema, tablas,
     * dominio y datos iniciales), la tienda abre, y el panel la borra con su esquema.
     *
     * @test
     */
    public function crea_y_borra_una_tienda_desde_el_panel()
    {
        $slug = 'testcreadapanel';
        $this->borrarTiendaSiQuedo($slug);

        $this->ingresar(self::EMAIL, self::CLAVE);
        $this->post($this->panel . '/tiendas', [
            'slug' => $slug, 'nombre' => 'Creada desde el panel', 'email' => 'duenio@' . $slug . '.test',
            'dominio' => $slug . '.test', 'plan' => 'free', 'seed' => '1',
            'modo_imagen_producto' => 'ambos', 'imagenes_adicionales_activas' => 'false', 'max_imagenes_adicionales' => '5',
        ])->assertRedirect($this->panel)->assertSessionHas('success');

        try {
            $tienda = Tenant::find($slug);
            $this->assertNotNull($tienda);
            $this->assertSame([$slug . '.test'], $tienda->domains->pluck('domain')->all());
            $this->assertTrue($this->existeEsquema('tenant_' . $slug));
            // Lo elegido, no lo de los datos iniciales.
            $this->assertSame(['imagenes_adicionales_activas' => 'false', 'max_imagenes_adicionales' => '5', 'modo_imagen_producto' => 'ambos'], $this->ajustesDeImagenes($tienda));

            // Con los datos iniciales: el usuario para entrar a su panel.
            tenancy()->initialize($tienda);
            $this->assertTrue(\App\Models\User::where('email', 'tredevs@gmail.com')->exists());
            tenancy()->end();

            // Aparece en la lista, y la tienda abre en su dominio. (En la prueba el pedido
            // al panel deja "plataforma" como guard por defecto; en la vida real cada
            // pedido arranca de cero y la sesión del panel no viaja al dominio de la tienda.)
            $this->get($this->panel)->assertSee('Creada desde el panel')->assertSee('http://' . $slug . '.test/admin', false);
            \Illuminate\Support\Facades\Auth::shouldUse('web');
            $this->get('http://' . $slug . '.test/')->assertOk();
            $this->get('http://' . $slug . '.test/sitemap-productos-1.xml')->assertOk();
            tenancy()->end();

            // Lo que no vive en su base: archivos subidos, una planilla importada, y sus
            // ajustes y sitemaps en caché (los dejaron las visitas de arriba).
            $cache = ['tenant_' . $slug . '_config_nombre_tienda', 'sitemap_total_paginas_' . $slug, 'sitemap_productos_1_' . $slug];
            foreach ($cache as $clave) {
                $this->assertTrue(\Illuminate\Support\Facades\Cache::has($clave), $clave);
            }
            \Illuminate\Support\Facades\Storage::disk('public')->put($slug . '/productos/foto.jpg', 'x');
            \Illuminate\Support\Facades\Storage::disk('local')->put('importaciones/' . $slug . '/planilla.xlsx', 'x');

            $this->eliminarConCodigo($slug)->assertRedirect($this->panel)->assertSessionHas('success');
            $this->assertNull(Tenant::find($slug));
            $this->assertFalse($this->existeEsquema('tenant_' . $slug));
            $this->assertFalse(\Illuminate\Support\Facades\Storage::disk('public')->exists($slug));
            $this->assertFalse(\Illuminate\Support\Facades\Storage::disk('local')->exists('importaciones/' . $slug));
            foreach ($cache as $clave) {
                $this->assertFalse(\Illuminate\Support\Facades\Cache::has($clave), $clave);
            }
        } finally {
            $this->borrarTiendaSiQuedo($slug);
        }
    }

    /**
     * Como lo hace el panel para mostrar el avance: primero la tienda y su base, después
     * los datos iniciales (una sola vez aunque se repita el pedido). Los errores de los
     * datos vuelven como 422, para marcarlos en el formulario.
     *
     * @test
     */
    public function crea_una_tienda_en_dos_pasos_para_mostrar_el_avance()
    {
        $slug = 'testcreadajson';
        $this->borrarTiendaSiQuedo($slug);
        // En un subdominio de la plataforma: llega sólo el nombre, y en mayúsculas.
        config(['tenancy.central_domains' => array_merge(['tiendawa.com.ar'], config('tenancy.central_domains'))]);
        $datos = [
            'slug' => $slug, 'nombre' => 'En dos pasos', 'email' => 'duenio@' . $slug . '.test',
            'tipo_direccion' => 'subdominio', 'dominio' => 'Test-Creada-Json', 'plan' => 'free', 'seed' => '1',
            'modo_imagen_producto' => 'solo_archivo', 'imagenes_adicionales_activas' => 'true', 'max_imagenes_adicionales' => '8',
        ];
        $elegido = ['imagenes_adicionales_activas' => 'true', 'max_imagenes_adicionales' => '8', 'modo_imagen_producto' => 'solo_archivo'];

        $this->ingresar(self::EMAIL, self::CLAVE);
        $paso1 = $this->postJson($this->panel . '/tiendas', $datos)
            ->assertOk()
            ->assertJson(['tienda' => $slug, 'listo' => $this->panel]);

        try {
            $tienda = Tenant::find($slug);
            $this->assertSame(['test-creada-json.tiendawa.com.ar'], $tienda->domains->pluck('domain')->all());
            $usuarios = function () use ($tienda) {
                tenancy()->initialize($tienda);
                $cuantos = \App\Models\User::where('email', 'tredevs@gmail.com')->count();
                tenancy()->end();
                return $cuantos;
            };
            $this->assertSame(0, $usuarios());   // la base está, los datos todavía no
            $this->assertSame($elegido, $this->ajustesDeImagenes($tienda));

            $this->postJson($paso1->json('datosIniciales'))->assertOk()->assertJson(['listo' => $this->panel]);
            $this->assertSame(1, $usuarios());
            $this->assertSame($elegido, $this->ajustesDeImagenes($tienda));   // los datos iniciales no los pisan
            $this->postJson($paso1->json('datosIniciales'))->assertOk();   // un reintento no duplica
            $this->assertSame(1, $usuarios());

            // El mismo identificador otra vez: 422 con el error en su campo.
            $this->postJson($this->panel . '/tiendas', $datos)->assertStatus(422)
                ->assertJsonValidationErrors(['slug', 'email', 'dominio' => 'Esa dirección ya es de otra tienda.']);
        } finally {
            $this->borrarTiendaSiQuedo($slug);
        }
    }

    /**
     * Una tienda que no llegó a armar su base ("Su base no está armada") se elimina
     * igual, sin que la consola termine en un error.
     *
     * @test
     */
    public function elimina_una_tienda_que_no_tiene_base()
    {
        $slug = 'testsinbase';
        $this->borrarTiendaSiQuedo($slug);
        $tienda = Tenant::withoutEvents(function () use ($slug) {   // sin eventos: no se arma su base
            return Tenant::create(['id' => $slug, 'nombre' => 'Sin base', 'email' => 'duenio@' . $slug . '.test', 'plan' => 'free', 'activo' => true]);
        });
        $tienda->domains()->create(['domain' => $slug . '.test']);
        $this->assertFalse($this->existeEsquema('tenant_' . $slug));

        try {
            $this->ingresar(self::EMAIL, self::CLAVE);
            $this->eliminarConCodigo($slug)->assertRedirect($this->panel)->assertSessionHas('success');
            $this->assertNull(Tenant::find($slug));
            $this->assertFalse(\Illuminate\Support\Facades\DB::table('domains')->where('domain', $slug . '.test')->exists());
        } finally {
            Tenant::withoutEvents(function () use ($slug) {
                Tenant::whereKey($slug)->delete();
            });
        }
    }

    /**
     * Con la contraseña sola no se borra una tienda: hace falta el código que llega al
     * correo del administrador. Vale una sola vez y solo para esa tienda.
     *
     * @test
     */
    public function eliminar_pide_el_codigo_que_llega_al_correo()
    {
        Mail::fake();
        $slug = 'testconcodigo';
        $this->borrarTiendaSiQuedo($slug);
        Tenant::withoutEvents(function () use ($slug) {   // sin base: alcanza para borrarla
            return Tenant::create(['id' => $slug, 'nombre' => 'Con código', 'email' => 'duenio@' . $slug . '.test', 'plan' => 'free', 'activo' => true]);
        });
        $tienda = $this->panel . '/tiendas/' . $slug;

        try {
            $this->ingresar(self::EMAIL, self::CLAVE);
            $this->get($tienda . '/editar')->assertSee('te mandamos un código a tu correo');

            // Sin haber pedido el código, no se borra ni se muestra dónde escribirlo.
            $this->delete($tienda, ['codigo' => '123456'])->assertRedirect($tienda . '/editar')->assertSessionHas('error');
            $this->get($tienda . '/eliminar')->assertRedirect($tienda . '/editar');
            $this->assertNotNull(Tenant::find($slug));

            $this->post($tienda . '/eliminar')->assertRedirect($tienda . '/eliminar');
            Mail::assertSent(CorreoConCodigoParaEliminar::class, 1);
            $codigo = $this->codigoEnviado();
            $this->assertMatchesRegularExpression('/^\d{6}$/', $codigo);
            $this->get($tienda . '/eliminar')->assertOk()->assertSee('Te mandamos un código de 6 números a <strong>' . self::EMAIL . '</strong>', false);

            // Uno equivocado no borra y dice cuántos intentos quedan.
            $mal = $codigo === '000000' ? '111111' : '000000';
            $this->delete($tienda, ['codigo' => $mal])->assertRedirect($tienda . '/eliminar')
                ->assertSessionHasErrors(['codigo' => 'Ese no es el código. Te quedan 4 intentos.']);
            $this->assertNotNull(Tenant::find($slug));

            // El de esta tienda no sirve para otra.
            $this->delete($this->panel . '/tiendas/' . self::TENANT_ID, ['codigo' => $codigo])->assertSessionHas('error');
            $this->assertNotNull(Tenant::find(self::TENANT_ID));

            $this->delete($tienda, ['codigo' => $codigo])->assertRedirect($this->panel)->assertSessionHas('success');
            $this->assertNull(Tenant::find($slug));
        } finally {
            Tenant::withoutEvents(function () use ($slug) {
                Tenant::whereKey($slug)->delete();
            });
        }
    }

    /** @test */
    public function el_codigo_vence_aguanta_cinco_intentos_y_se_pide_uno_por_hora()
    {
        Mail::fake();
        $this->ingresar(self::EMAIL, self::CLAVE);
        $tienda = $this->panel . '/tiendas/' . self::TENANT_ID;

        // Pedirlo otra vez enseguida no manda otro: sigue valiendo el primero.
        $this->post($tienda . '/eliminar');
        $this->post($tienda . '/eliminar')->assertRedirect($tienda . '/eliminar')
            ->assertSessionHas('aviso', 'Ya te mandamos un código: usá ese. Podés pedir otro en 60 minutos.');
        Mail::assertSent(CorreoConCodigoParaEliminar::class, 1);
        $codigo = $this->codigoEnviado();
        $mal = $codigo === '000000' ? '111111' : '000000';

        // Cinco equivocados y deja de valer, aunque después llegue el bueno.
        for ($i = 1; $i < CodigoPorCorreo::INTENTOS; $i++) {
            $this->delete($tienda, ['codigo' => $mal])->assertSessionHasErrors('codigo');
        }
        $this->delete($tienda, ['codigo' => $mal])->assertRedirect($tienda . '/editar')
            ->assertSessionHas('error', 'El código venció o se probó demasiadas veces, así que la tienda no se eliminó. Podés pedir otro en 60 minutos.');
        $this->delete($tienda, ['codigo' => $codigo])->assertRedirect($tienda . '/editar')->assertSessionHas('error');
        $this->assertNotNull(Tenant::find(self::TENANT_ID));

        // Otro código recién a la hora del anterior, aunque ese ya no valga.
        $this->travel(CodigoPorCorreo::MINUTOS + 1)->minutes();
        $this->post($tienda . '/eliminar')->assertRedirect($tienda . '/editar')
            ->assertSessionHas('error', 'Ya pediste un código hace poco. Podés pedir otro en 49 minutos.');
        Mail::assertSent(CorreoConCodigoParaEliminar::class, 1);

        $this->travel(TenantController::ESPERA_PARA_ELIMINAR)->minutes();
        $this->post($tienda . '/eliminar')->assertRedirect($tienda . '/eliminar');
        Mail::assertSent(CorreoConCodigoParaEliminar::class, 2);

        // Y vence a los diez minutos.
        $codigo = $this->codigoEnviado();
        $this->travel(CodigoPorCorreo::MINUTOS + 1)->minutes();
        $this->delete($tienda, ['codigo' => $codigo])->assertRedirect($tienda . '/editar')->assertSessionHas('error');
        $this->assertNotNull(Tenant::find(self::TENANT_ID));
    }

    /** Si el correo no sale, no queda código: la tienda no se puede eliminar. @test */
    public function si_no_sale_el_correo_no_se_puede_eliminar()
    {
        $this->ingresar(self::EMAIL, self::CLAVE);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('El servidor de correo no responde'));
        $tienda = $this->panel . '/tiendas/' . self::TENANT_ID;

        $this->post($tienda . '/eliminar')->assertRedirect($tienda . '/editar')
            ->assertSessionHas('error', 'No se pudo mandar el código por correo, así que la tienda no se puede eliminar. Revisá la configuración de correo del servidor.');
        $this->get($tienda . '/eliminar')->assertRedirect($tienda . '/editar');
        $this->assertNotNull(Tenant::find(self::TENANT_ID));
    }

    /** Los ajustes de imágenes de esa tienda, leídos de su base (sin la caché). */
    private function ajustesDeImagenes(Tenant $tienda): array
    {
        tenancy()->initialize($tienda);
        try {
            return \App\Models\Configuracion::whereIn('clave', ['modo_imagen_producto', 'imagenes_adicionales_activas', 'max_imagenes_adicionales'])
                ->orderBy('clave')->pluck('valor', 'clave')->all();
        } finally {
            tenancy()->end();
        }
    }

    private function existeEsquema(string $esquema): bool
    {
        return \Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'))
            ->table('information_schema.schemata')->where('schema_name', $esquema)->exists();
    }

    /** Si una corrida anterior se cortó a la mitad, la tienda de prueba quedó: se borra. */
    private function borrarTiendaSiQuedo(string $slug): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        if ($tienda = Tenant::find($slug)) {
            $tienda->delete();
        }
    }

    /**
     * La lista trae los números de cada tienda (productos, pedidos de 30 días, último
     * pedido) en dos consultas para todas, sin entrar a cada una.
     *
     * @test
     */
    public function la_lista_muestra_los_numeros_de_cada_tienda()
    {
        $this->enTenant(function () {
            $proveedor = \App\Models\Proveedor::create(['nombre' => 'Proveedor'])->id;
            $moneda = \App\Models\Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true])->id;
            foreach (['Uno', 'Dos', 'Tres'] as $nombre) {
                \App\Models\Producto::create(['proveedor_id' => $proveedor, 'descripcion' => $nombre, 'precio' => 1, 'moneda_id' => $moneda, 'disponible' => true, 'stock' => 1]);
            }
        });

        $tiendas = Tenant::all();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $resumen = \App\Services\ResumenDeTiendas::de($tiendas);
        $this->assertCount(2, \Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertSame(['productos' => 3, 'pedidos' => 0, 'ultimoPedido' => null], $resumen[self::TENANT_ID]);

        $this->ingresar(self::EMAIL, self::CLAVE);
        $this->get($this->panel)->assertOk()->assertSee('Productos')->assertSee('Nunca');
    }

    /** @test */
    public function crear_pide_un_identificador_valido()
    {
        $this->ingresar(self::EMAIL, self::CLAVE);
        $this->get($this->panel . '/tiendas/crear')->assertOk()->assertSee('Nueva tienda')->assertSee('Cargar los datos iniciales')
            ->assertSee('Cómo se cargan')->assertSee('id="modo_solo_url" value="solo_url" autocomplete="off" checked', false)
            ->assertSee('Imágenes adicionales por producto')->assertSee('Máximo por producto');

        // La dirección se sugiere con el dominio de la plataforma: el primero que sirve de
        // dominio (no uno con guion bajo como tienda_mc.test, localhost ni una IP).
        config(['tenancy.central_domains' => array_merge(['tienda_mc.test', 'localhost', '127.0.0.1', 'tiendawa.com.ar'], config('tenancy.central_domains'))]);
        $this->get($this->panel . '/tiendas/crear')->assertSee('data-sufijo="tiendawa.com.ar"', false)
            ->assertSee('id="tipo_subdominio" value="subdominio" autocomplete="off" checked', false)
            ->assertSee('Dominio propio')->assertSee('<span class="input-group-text" id="dominio-sufijo">.tiendawa.com.ar</span>', false);

        // Con subdominio: un solo nivel (el comodín no cubre a.b.tiendawa.com.ar), sin guion
        // en las puntas, ni www (lleva a la landing), ni uno que ya sea de otra tienda.
        Tenant::find(self::TENANT_ID)->domains()->create(['domain' => 'ocupada.tiendawa.com.ar']);
        $errores = [
            'a.b'     => 'El subdominio va sin espacios, tildes ni puntos',
            '-x'      => 'El subdominio va sin espacios, tildes ni puntos',
            'www'     => 'Ese subdominio está reservado.',
            'Ocupada' => 'Esa dirección ya es de otra tienda.',
        ];
        foreach ($errores as $subdominio => $error) {
            $this->postJson($this->panel . '/tiendas', ['tipo_direccion' => 'subdominio', 'dominio' => $subdominio, 'slug' => 'Mal'])
                ->assertStatus(422)->assertJsonValidationErrors(['dominio' => $error]);
        }
        $this->postJson($this->panel . '/tiendas', ['tipo_direccion' => 'subdominio', 'dominio' => 'Farmacia-Sol', 'slug' => 'Mal'])
            ->assertStatus(422)->assertJsonMissingValidationErrors('dominio');

        $this->postJson($this->panel . '/tiendas', [
            'slug' => 'Con Espacios', 'nombre' => 'X', 'email' => 'x@x.test', 'dominio' => 'http://mal', 'plan' => 'free',
            'modo_imagen_producto' => 'otro', 'max_imagenes_adicionales' => '25',
        ])->assertStatus(422)->assertJsonValidationErrors(['slug', 'dominio', 'modo_imagen_producto', 'max_imagenes_adicionales']);
        $this->assertNull(Tenant::find('Con Espacios'));
    }

    /**
     * Con varias instancias, la barra lleva a la consola de la otra; fuera de
     * producción se marca en ámbar y la pestaña lo dice. Sin la lista, la insignia.
     *
     * @test
     */
    public function el_selector_lleva_a_la_consola_de_la_otra_instancia()
    {
        $this->ingresar(self::EMAIL, self::CLAVE);
        $this->get($this->panel)->assertOk()->assertSee('<span class="plataforma-insignia', false)->assertDontSee('<nav class="plataforma-consolas"', false);

        $central = config('tenancy.central_domains')[0];
        config(['plataforma.consolas' => 'Producción=https://tiendawa.com.ar/, Pruebas=http://' . $central]);
        $this->get($this->panel)->assertOk()
            ->assertSee('<span class="plataforma-consola actual pruebas" aria-current="page">Pruebas</span>', false)
            ->assertSee('href="https://tiendawa.com.ar/' . config('plataforma.ruta') . '/login"', false)
            ->assertSee('<title>Pruebas · Tiendas', false);

        config(['plataforma.consolas' => 'Producción=http://' . $central . ',Pruebas=https://pruebas.tiendawa.com.ar']);
        $this->get($this->panel)->assertOk()
            ->assertSee('<span class="plataforma-consola actual " aria-current="page">Producción</span>', false)
            ->assertSee('href="https://pruebas.tiendawa.com.ar/' . config('plataforma.ruta') . '/login"', false)
            ->assertDontSee('<title>Producción', false);

        // Sin landing (instancia de pruebas), el menú no ofrece la página de inicio.
        $this->get($this->panel)->assertSee('Página de inicio');
        config(['plataforma.landing' => false]);
        $this->get($this->panel)->assertDontSee('Página de inicio');
    }

    /**
     * Las direcciones de la plataforma no pueden ser de una tienda: la de otra consola
     * va a otra instancia y la tienda nunca se vería.
     *
     * @test
     */
    public function una_tienda_no_puede_usar_una_direccion_de_la_plataforma()
    {
        $this->ingresar(self::EMAIL, self::CLAVE);
        config([
            'tenancy.central_domains' => array_merge(['tiendawa.com.ar'], config('tenancy.central_domains')),
            'plataforma.consolas'     => 'Producción=https://tiendawa.com.ar,Pruebas=https://pruebas.tiendawa.com.ar',
        ]);

        $this->postJson($this->panel . '/tiendas', ['tipo_direccion' => 'subdominio', 'dominio' => 'pruebas', 'slug' => 'Mal'])
            ->assertStatus(422)->assertJsonValidationErrors(['dominio' => 'Ese subdominio está reservado.']);
        foreach (['pruebas.tiendawa.com.ar', 'tiendawa.com.ar', 'www.tiendawa.com.ar'] as $direccion) {
            $this->postJson($this->panel . '/tiendas', ['tipo_direccion' => 'propio', 'dominio' => $direccion, 'slug' => 'Mal'])
                ->assertStatus(422)->assertJsonValidationErrors(['dominio' => 'Esa dirección es de la plataforma']);
        }

        $tienda = Tenant::find(self::TENANT_ID);
        $this->put($this->panel . '/tiendas/' . self::TENANT_ID, [
            'nombre' => $tienda->nombre, 'email' => $tienda->email, 'plan' => 'free',
            'dominios' => [self::TENANT_DOMAIN, 'Pruebas.TiendaWA.com.ar'],
        ])->assertSessionHasErrors('dominios.1');
        $this->assertSame([self::TENANT_DOMAIN], $tienda->domains()->pluck('domain')->all());
    }

    /** @test */
    public function edita_los_datos_y_las_direcciones_de_una_tienda()
    {
        $this->ingresar(self::EMAIL, self::CLAVE);
        $editar = $this->panel . '/tiendas/' . self::TENANT_ID;
        $this->get($editar . '/editar')->assertOk()->assertSee(self::TENANT_DOMAIN)->assertSee('Eliminar la tienda');

        $otra = 'otra-' . self::TENANT_DOMAIN;
        $this->put($editar, [
            'nombre' => 'Nombre nuevo', 'email' => 'nuevo@' . self::TENANT_DOMAIN, 'plan' => 'pro',
            'dominios' => [self::TENANT_DOMAIN, ' ' . strtoupper($otra) . ' ', ''],
        ])->assertRedirect($editar . '/editar')->assertSessionHas('success');

        $tienda = Tenant::find(self::TENANT_ID);
        $this->assertSame(['Nombre nuevo', 'pro'], [$tienda->nombre, $tienda->plan]);
        $this->assertEqualsCanonicalizing([self::TENANT_DOMAIN, $otra], $tienda->domains()->pluck('domain')->all());

        // Quitar una dirección; y sin ninguna, no se guarda.
        $this->put($editar, ['nombre' => 'Nombre nuevo', 'email' => $tienda->email, 'plan' => 'pro', 'dominios' => [self::TENANT_DOMAIN]]);
        $this->assertSame([self::TENANT_DOMAIN], $tienda->domains()->pluck('domain')->all());
        $this->put($editar, ['nombre' => 'Nombre nuevo', 'email' => $tienda->email, 'plan' => 'pro', 'dominios' => ['']])
            ->assertSessionHasErrors('dominios');
        $this->assertSame([self::TENANT_DOMAIN], $tienda->domains()->pluck('domain')->all());

        // La dirección de otra tienda, no.
        $ajeno = \Stancl\Tenancy\Database\Models\Domain::where('tenant_id', '!=', self::TENANT_ID)->value('domain');
        if ($ajeno) {
            $this->put($editar, ['nombre' => 'Nombre nuevo', 'email' => $tienda->email, 'plan' => 'pro', 'dominios' => [$ajeno]])
                ->assertSessionHasErrors('dominios.0');
        }
    }

    /** @test */
    public function desactiva_y_vuelve_a_activar_una_tienda()
    {
        $this->ingresar(self::EMAIL, self::CLAVE);
        $estado = $this->panel . '/tiendas/' . self::TENANT_ID . '/estado';

        $this->post($estado)->assertRedirect()->assertSessionHas('success');
        $this->assertFalse(Tenant::find(self::TENANT_ID)->activo);
        $this->get($this->panel)->assertSee('Inactiva');

        $this->post($estado);
        $this->assertTrue(Tenant::find(self::TENANT_ID)->activo);
    }

    /** @test */
    public function limita_los_intentos()
    {
        for ($i = 0; $i < 5; $i++) {
            $this->ingresar(self::EMAIL, 'probando-' . $i);
        }

        // Al sexto, ni con la clave buena.
        $this->ingresar(self::EMAIL, self::CLAVE)->assertSessionHasErrors('email');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('email'));
        $this->assertGuest('plataforma');
    }

    /** @test */
    public function el_comando_crea_administradores_y_cambia_contrasenas()
    {
        $this->artisan('plataforma:admin', ['email' => 'Nuevo-Admin@TiendaWA.test', '--generar' => true])
            ->assertExitCode(0);
        $this->assertSame('nuevo-admin', Administrador::where('email', self::OTRO)->value('nombre'));

        $this->artisan('plataforma:admin', ['email' => self::EMAIL])
            ->expectsConfirmation(self::EMAIL . ' ya es administrador. ¿Le cambiás la contraseña?', 'yes')
            ->expectsQuestion('Contraseña (al menos 10 letras)', 'clave-nueva-larga')
            ->expectsQuestion('Repetila', 'clave-nueva-larga')
            ->assertExitCode(0);
        $this->assertTrue(Hash::check('clave-nueva-larga', Administrador::where('email', self::EMAIL)->value('password')));

        // Corta: no se cambia nada.
        $this->artisan('plataforma:admin', ['email' => self::EMAIL])
            ->expectsConfirmation(self::EMAIL . ' ya es administrador. ¿Le cambiás la contraseña?', 'yes')
            ->expectsQuestion('Contraseña (al menos 10 letras)', 'corta')
            ->assertExitCode(1);
        $this->assertTrue(Hash::check('clave-nueva-larga', Administrador::where('email', self::EMAIL)->value('password')));
    }
}
