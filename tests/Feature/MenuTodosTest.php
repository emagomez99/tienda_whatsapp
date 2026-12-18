<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Menu;
use App\Models\Moneda;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\MenuDeLaTienda;
use Illuminate\Support\Facades\Cache;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * El menú "Todos los productos": el catálogo completo, también lo que no tiene
 * categoría. En el armado a mano es un tipo de menú; en el automático, una opción
 * que se prende al principio.
 */
class MenuTodosTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testmenutodos';
    const TENANT_DOMAIN = 'testmenutodos.test';

    /** @var array */
    protected $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            $proveedor = Proveedor::create(['nombre' => 'Proveedor'])->id;
            $moneda = Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true])->id;
            $ropa = Categoria::resolverCamino('Ropa', true);

            $crear = function ($descripcion, $stock, Categoria $categoria = null) use ($proveedor, $moneda) {
                $p = Producto::create([
                    'proveedor_id' => $proveedor, 'descripcion' => $descripcion, 'precio' => 1, 'moneda_id' => $moneda,
                    'disponible' => true, 'stock' => $stock,
                ]);
                if ($categoria) {
                    $p->categorias()->attach($categoria->id);
                }
            };
            $crear('Remera Nike', 3, $ropa);
            $crear('Buzo agotado', 0, $ropa);
            $crear('Pelota sin categoria', 5);

            $this->ids['ropa'] = $ropa->id;
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    private function comoAdmin()
    {
        $admin = $this->enTenant(function () {
            return User::firstOrCreate(
                ['email' => 'admin@' . self::TENANT_DOMAIN],
                ['name' => 'Admin', 'password' => bcrypt('secreto'), 'is_admin' => true, 'activo' => true]
            );
        });

        return $this->actingAs($admin);
    }

    private function nombresEn(string $ruta): array
    {
        return $this->get($this->urlTenant($ruta))->assertOk()->viewData('productos')->pluck('descripcion')->sort()->values()->all();
    }

    /** @test */
    public function armado_a_mano_muestra_todo_el_catalogo_y_sus_submenus_lo_achican()
    {
        // Lo que viniera de otro tipo (un id, un valor) no queda guardado.
        $this->comoAdmin()->post($this->urlTenant('admin/menus'), [
            'nombre' => 'Todos', 'tipo_enlace' => 'todos', 'enlace_id' => 999, 'enlace_valor' => 'x',
            'activo' => 1, 'orden' => 0, 'filtro_stock' => 'todos',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $menu = $this->enTenant(function () { return Menu::where('nombre', 'Todos')->firstOrFail(); });
        $this->assertSame([Menu::TIPO_TODOS, null, null], [$menu->tipo_enlace, $menu->enlace_id, $menu->enlace_valor]);

        // También lo que no tiene categoría.
        $this->assertSame(['Buzo agotado', 'Pelota sin categoria', 'Remera Nike'], $this->nombresEn('catalogo/' . $menu->slug));

        // Así es una copia del inicio: el original para Google es el inicio, y no va al sitemap.
        $canonical = '<link rel="canonical" href="' . rtrim($this->urlTenant(''), '/');
        $this->get($this->urlTenant('catalogo/' . $menu->slug))->assertSee($canonical, false);
        $this->get($this->urlTenant('sitemap-paginas.xml'))->assertDontSee('catalogo/' . $menu->slug);

        // La disponibilidad se respeta, como en cualquier menú. Y ya es otra lista: página propia.
        $this->enTenant(function () use ($menu) { $menu->update(['filtro_stock' => 'con_stock']); });
        $this->assertSame(['Pelota sin categoria', 'Remera Nike'], $this->nombresEn('catalogo/' . $menu->slug));
        $this->get($this->urlTenant('catalogo/' . $menu->slug))->assertSee('<link rel="canonical" href="' . $this->urlTenant('catalogo/' . $menu->slug), false);
        Cache::flush();   // el sitemap se guarda una hora (en los tests la caché es "array")
        $this->get($this->urlTenant('sitemap-paginas.xml'))->assertSee('catalogo/' . $menu->slug);

        // Un submenú de categoría dentro de "Todos" muestra sólo esa categoría.
        $sub = $this->enTenant(function () use ($menu) {
            return Menu::create(['nombre' => 'Ropa', 'parent_id' => $menu->id, 'tipo_enlace' => 'categoria',
                'enlace_id' => $this->ids['ropa'], 'activo' => true, 'orden' => 0, 'filtro_stock' => 'todos']);
        });
        $this->assertSame(['Buzo agotado', 'Remera Nike'], $this->nombresEn('catalogo/' . $sub->slug));

        // En el panel: la opción del formulario y el rótulo de la lista.
        $this->get($this->urlTenant('admin/menus/create'))->assertOk()->assertSee('value="todos"', false)->assertSee('Todos los productos');
        $this->enTenant(function () { MenuDeLaTienda::elegirOrigen(MenuDeLaTienda::ORIGEN_PROPIO); });
        $this->get($this->urlTenant('admin/menus'))->assertOk()->assertSee('Todos los productos');
    }

    /** @test */
    public function en_el_automatico_se_prende_una_opcion_al_principio()
    {
        $this->enTenant(function () { MenuDeLaTienda::elegirOrigen(MenuDeLaTienda::ORIGEN_CATEGORIAS); });

        // Apagada de entrada: ninguna tienda cambia sola.
        $this->assertNull($this->enTenant(function () { return MenuDeLaTienda::opcionTodos(); }));

        $this->comoAdmin()->patch($this->urlTenant('admin/menus/todos'), ['mostrar' => 1, 'nombre' => 'Catálogo'])
            ->assertRedirect()->assertSessionHas('success');
        $opciones = $this->enTenant(function () {
            return MenuDeLaTienda::opciones()->map(function ($o) { return [$o->nombre(), $o->url()]; })->all();
        });
        $this->assertSame(['Catálogo', rtrim($this->urlTenant(''), '/')], [$opciones[0][0], rtrim($opciones[0][1], '/')]);
        $this->assertSame('Ropa', $opciones[1][0]);
        $this->get($this->urlTenant('admin/menus'))->assertSee('id="mostrar-todos" name="mostrar" value="1" checked', false);

        // Sin nombre, «Todos». Y se apaga.
        $this->patch($this->urlTenant('admin/menus/todos'), ['mostrar' => 1, 'nombre' => ' ']);
        $this->assertSame('Todos', $this->enTenant(function () { return MenuDeLaTienda::opcionTodos(); }));
        $this->patch($this->urlTenant('admin/menus/todos'), ['nombre' => 'Todos']);
        $this->assertNull($this->enTenant(function () { return MenuDeLaTienda::opcionTodos(); }));
    }
}
