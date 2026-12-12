<?php

namespace Tests\Feature;

use App\Models\Perfil;
use App\Models\User;
use App\Support\TemasDeAyuda;
use Database\Seeders\PermisoSeeder;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/** Menú lateral › Ayuda: todos los temas, cada uno con su permiso. */
class AyudaTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testayuda';
    const TENANT_DOMAIN = 'testayuda.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            (new PermisoSeeder())->run();
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    private function como(?string $perfil)
    {
        $usuario = $this->enTenant(function () use ($perfil) {
            return User::create([
                'name' => $perfil ?: 'Dueño', 'email' => uniqid() . '@' . self::TENANT_DOMAIN, 'password' => bcrypt('secreto'),
                'is_admin' => true, 'activo' => true, 'perfil_id' => $perfil ? Perfil::where('nombre', $perfil)->value('id') : null,
            ]);
        });

        return $this->actingAs($usuario);
    }

    /** @test */
    public function el_menu_tiene_ayuda_y_ya_no_repite_ver_tienda_ni_cerrar_sesion()
    {
        $html = $this->como(null)->get($this->urlTenant('admin'))->assertOk()->getContent();

        $pie = substr($html, strpos($html, 'panel-menu-pie'), 600);
        $this->assertStringContainsString('/admin/ayuda', $pie);
        $this->assertStringNotContainsString('Cerrar sesión', $pie);
        $this->assertStringNotContainsString('Ver mi tienda', $pie);
        // Siguen arriba, en la barra.
        $this->assertSame(1, substr_count($html, 'Cerrar sesión'));
        $this->assertStringContainsString('Ver tienda', $html);
    }

    /** @test */
    public function configuracion_es_un_menu_aparte_que_abre_solo_en_sus_pantallas()
    {
        $entre = function (string $html, string $desde, string $hasta): string {
            $inicio = strpos($html, $desde);
            return substr($html, $inicio, strpos($html, $hasta, $inicio) - $inicio);
        };

        $html = $this->como(null)->get($this->urlTenant('admin'))->assertOk()->getContent();
        $this->assertStringContainsString('data-menu-vista="configuracion"', $html);
        $this->assertDoesNotMatchRegularExpression('/<aside class="panel-menu[^"]*en-configuracion/', $html);

        // Lo que se ajusta una vez ya no está en el menú de todos los días: está en Configuración.
        $principal = $entre($html, 'panel-menu-vista-principal', '</nav>');
        $configuracion = $entre($html, 'panel-menu-vista-configuracion', '</nav>');
        foreach (['Medios de pago', 'Monedas', 'Usuarios', 'Perfiles', 'Apariencia'] as $texto) {
            $this->assertStringNotContainsString('title="' . $texto . '"', $principal);
            $this->assertStringContainsString('title="' . $texto . '"', $configuracion);
        }
        $this->assertStringContainsString('title="Pedidos"', $principal);
        // Cada pestaña de Ajustes es una opción; "Avanzada" sólo para el superadministrador.
        $this->assertStringContainsString('admin/configuraciones#pane-seo', $configuracion);
        $this->assertStringNotContainsString('pane-avanzada', $configuracion);

        // En una pantalla de configuración el menú ya abre ahí y marca dónde estás.
        $html = $this->get($this->urlTenant('admin/monedas'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<aside class="panel-menu[^"]*en-configuracion/', $html);
        $this->assertStringContainsString('title="Monedas" class="panel-menu-item active"', $html);
    }

    /** @test */
    public function el_panel_tiene_modo_oscuro_y_menu_que_se_achica()
    {
        $html = $this->como(null)->get($this->urlTenant('admin'))->assertOk()->getContent();

        // Los dos botones de la barra, y las preferencias aplicadas antes de los estilos (sin parpadeo).
        $this->assertStringContainsString('id="cambiar-tema"', $html);
        $this->assertStringContainsString('id="plegar-menu"', $html);
        // Los campos de números no dejan escribir "e", "+" ni lo que no corresponde.
        $this->assertStringContainsString('id="numeros-sin-letras"', $html);
        $this->assertLessThan(strpos($html, 'css/admin.css'), strpos($html, "localStorage.getItem('panel-tema')"));
        // Achicado quedan sólo los íconos: cada opción dice su nombre en el title.
        $this->assertStringContainsString('title="Pedidos" class="panel-menu-item', $html);
    }

    /** @test */
    public function el_dueno_ve_todos_los_temas_y_cada_uno_abre()
    {
        $this->como(null)->get($this->urlTenant('admin/ayuda'))->assertOk()
            ->assertSee('Empezá por acá')
            ->assertSee('Variantes: opciones con su stock')
            ->assertSee('Preguntas frecuentes')
            ->assertSee('¿Categoría o característica?');

        $dueno = $this->enTenant(function () { return User::latest('id')->first(); });
        foreach (array_keys(TemasDeAyuda::para($dueno)) as $slug) {
            $this->get($this->urlTenant('admin/ayuda/' . $slug))->assertOk();
        }
        $this->get($this->urlTenant('admin/ayuda/categorias'))->assertSee('estante-y-dato', false)->assertSee('Ir a Categorías');
        $this->get($this->urlTenant('admin/ayuda/no-existe'))->assertNotFound();

        // Cada "Cómo funciona" lleva a la Ayuda completa.
        $this->get($this->urlTenant('admin/categorias'))->assertSee('Ver toda la ayuda');
        // Ajustes también tiene su "Cómo funciona" (el tema existía pero la pantalla no lo mostraba).
        $this->get($this->urlTenant('admin/configuraciones'))->assertOk()->assertSee('Cómo funcionan los ajustes');
        $this->get($this->urlTenant('admin/ayuda/historial'))->assertOk()->assertSee('el cuaderno del stock');
    }

    /** @test */
    public function cada_uno_ve_los_temas_de_lo_que_puede_usar()
    {
        $this->como('Operador')->get($this->urlTenant('admin/ayuda'))->assertOk()
            ->assertSee('Productos')
            ->assertDontSee('Usuarios y perfiles');

        $this->get($this->urlTenant('admin/ayuda/usuarios'))->assertNotFound();
        $this->get($this->urlTenant('admin/ayuda/primeros-pasos'))->assertOk();
    }
}
