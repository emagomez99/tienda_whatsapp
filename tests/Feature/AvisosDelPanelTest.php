<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Perfil;
use App\Models\User;
use Database\Seeders\PermisoSeeder;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/** El globito del menú con los pedidos sin confirmar, y su actualización sin recargar. */
class AvisosDelPanelTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testavisos';
    const TENANT_DOMAIN = 'testavisos.test';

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

    private function pedido(string $estado): void
    {
        $this->enTenant(function () use ($estado) {
            Pedido::create(['nombre' => 'Ana', 'apellido' => '', 'email' => '', 'celular' => '', 'estado' => $estado]);
        });
    }

    private function usuario(bool $admin, string $perfil = null): User
    {
        return $this->enTenant(function () use ($admin, $perfil) {
            return User::create([
                'name' => 'Persona', 'email' => uniqid() . '@' . self::TENANT_DOMAIN, 'password' => bcrypt('secreto'),
                'is_admin' => $admin, 'activo' => true,
                'perfil_id' => $perfil ? Perfil::where('nombre', $perfil)->value('id') : null,
            ]);
        });
    }

    /** @test */
    public function el_menu_cuenta_los_pedidos_sin_confirmar()
    {
        $this->pedido('pendiente');
        $this->pedido('pendiente');
        $this->pedido('confirmado');
        $admin = $this->usuario(true);

        $this->actingAs($admin)->get($this->urlTenant('admin'))->assertOk()
            ->assertSee('data-aviso="pedidos"', false)
            ->assertSee('<span data-aviso-numero>2</span>', false);
        $this->get($this->urlTenant('admin/avisos'))->assertOk()->assertExactJson(['pedidos' => 2]);

        // Una venta nueva: la ruta ya la cuenta (el panel la pregunta cada minuto).
        $this->pedido('pendiente');
        $this->get($this->urlTenant('admin/avisos'))->assertExactJson(['pedidos' => 3]);
    }

    /** @test */
    public function sin_pedidos_pendientes_el_globito_no_se_ve()
    {
        $this->pedido('confirmado');

        $html = $this->actingAs($this->usuario(true))->get($this->urlTenant('admin'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-aviso="pedidos"\s+hidden/', $html);
    }

    /** @test */
    public function quien_no_ve_pedidos_no_tiene_globito()
    {
        $this->pedido('pendiente');
        $sinPedidos = $this->enTenant(function () {
            $perfil = Perfil::create(['nombre' => 'Sólo productos', 'descripcion' => '', 'es_superadmin' => false, 'activo' => true]);
            $perfil->permisos()->sync(\App\Models\Permiso::whereIn('nombre', ['dashboard.ver', 'productos.ver'])->pluck('id'));

            return $perfil->nombre;
        });

        // Entra al panel (is_admin) y lo que puede lo dice su perfil.
        $this->actingAs($this->usuario(true, $sinPedidos))->get($this->urlTenant('admin/avisos'))->assertOk()->assertExactJson([]);
    }
}
