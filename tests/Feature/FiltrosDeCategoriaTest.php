<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\Menu;
use App\Models\Moneda;
use App\Models\Producto;
use App\Models\Proveedor;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * La página de una categoría ofrece filtrar por las características que pide (con
 * las heredadas y las globales), sin configurar nada: sólo las que sirven, en su
 * orden, y en el panel "Filtros" igual que los de un menú.
 */
class FiltrosDeCategoriaTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testfiltroscategoria';
    const TENANT_DOMAIN = 'testfiltroscategoria.test';

    /** @var array */
    protected $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();

        $this->enTenant(function () {
            $proveedor = Proveedor::create(['nombre' => 'Proveedor'])->id;
            $moneda = Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true])->id;

            $marca  = Etiqueta::create(['nombre' => 'Marca', 'visible_usuarios' => true, 'global' => true]);
            $forma  = Etiqueta::create(['nombre' => 'Forma', 'visible_usuarios' => true]);
            $genero = Etiqueta::create(['nombre' => 'Género', 'visible_usuarios' => true, 'varios_valores' => true]);
            $anio   = Etiqueta::create(['nombre' => 'Año', 'visible_usuarios' => true]);
            $costo  = Etiqueta::create(['nombre' => 'Costo interno', 'visible_usuarios' => false]);

            $paletas = Categoria::resolverCamino('Paletas', true);
            $nox = Categoria::resolverCamino('Paletas > Nox', true);
            $bullpadel = Categoria::resolverCamino('Paletas > Bullpadel', true);
            // Pedidas en este orden (no el alfabético).
            $paletas->caracteristicas()->attach([
                $forma->id  => ['obligatoria' => false, 'orden' => 0],
                $genero->id => ['obligatoria' => false, 'orden' => 1],
                $anio->id   => ['obligatoria' => false, 'orden' => 2],
                $costo->id  => ['obligatoria' => false, 'orden' => 3],
            ]);

            $crear = function ($nombre, Categoria $categoria, array $datos) use ($proveedor, $moneda) {
                $p = Producto::create([
                    'proveedor_id' => $proveedor, 'descripcion' => $nombre, 'precio' => 1, 'moneda_id' => $moneda,
                    'disponible' => true, 'stock' => 1,
                ]);
                $p->categorias()->attach($categoria->id);
                foreach ($datos as $etiquetaId => $valores) {
                    foreach ((array) $valores as $valor) {
                        $p->etiquetas()->attach($etiquetaId, ['valor' => $valor]);
                    }
                }
            };

            // Año: sólo una tiene, pero igual sirve (deja a las otras afuera).
            $crear('Nox AT10', $nox, [$marca->id => 'Nox', $forma->id => 'Diamante (Potencia)', $genero->id => ['Hombre', 'Mujer'], $anio->id => '2026', $costo->id => '100']);
            $crear('Nox Ventus', $nox, [$marca->id => 'Nox', $forma->id => 'Redonda (Control)', $genero->id => 'Mujer', $costo->id => '200']);
            $crear('Bullpadel Hack', $bullpadel, [$marca->id => 'Bullpadel', $forma->id => 'Diamante (Potencia)', $genero->id => 'Hombre']);

            $this->ids = [
                'marca' => $marca->id, 'forma' => $forma->id, 'genero' => $genero->id, 'anio' => $anio->id, 'costo' => $costo->id,
                'paletas' => $paletas->id, 'nox' => $nox->id,
            ];
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    /** Los productos de la página de una categoría con esos filtros en la dirección (f{id}=valor). */
    private function nombresDe(string $slug, string $caracteristica, string $valor): array
    {
        $url = 'categoria/' . $slug . '?' . http_build_query(['f' . $this->ids[$caracteristica] => $valor]);

        return $this->get($this->urlTenant($url))->assertOk()->viewData('productos')->pluck('descripcion')->sort()->values()->all();
    }

    /** @test */
    public function ofrece_las_que_sirven_en_su_orden_y_sin_las_ocultas()
    {
        $pagina = $this->get($this->urlTenant('categoria/paletas'))->assertOk();

        // Marca primero (global), después las de Paletas en su orden; nunca la oculta.
        $this->assertSame(['Marca', 'Forma', 'Género', 'Año'], $pagina->viewData('filtrosDelCatalogo')->etiquetas()->pluck('nombre')->all());
        $pagina->assertSee('id="filtro_' . $this->ids['forma'] . '"', false)
            ->assertDontSee('id="filtro_' . $this->ids['costo'] . '"', false)
            ->assertSee('"categoria_id":' . $this->ids['paletas'], false);

        // En Nox todas son Nox: filtrar por Marca no deja nada afuera.
        $this->assertSame(['Forma', 'Género', 'Año'], $this->get($this->urlTenant('categoria/nox'))
            ->viewData('filtrosDelCatalogo')->etiquetas()->pluck('nombre')->all());
    }

    /** @test */
    public function filtra_por_la_direccion_y_por_ajax()
    {
        $this->assertSame(['Bullpadel Hack', 'Nox AT10'], $this->nombresDe('paletas', 'forma', 'Diamante (Potencia)'));
        // Con varios valores: «Hombre; Mujer» sale al filtrar por cualquiera de los dos.
        $this->assertSame(['Nox AT10', 'Nox Ventus'], $this->nombresDe('paletas', 'genero', 'mujer'));
        $this->assertSame(['Nox AT10'], $this->nombresDe('nox', 'genero', 'Hombre'));

        $consulta = http_build_query(['categoria_id' => $this->ids['nox'], 'filtros' => [$this->ids['forma'] => 'Redonda (Control)']]);
        $this->getJson($this->urlTenant('productos/ajax?' . $consulta))
            ->assertOk()
            ->assertJson(['total' => 1]);
    }

    /** @test */
    public function los_valores_salen_de_sus_productos_y_de_los_filtros_anteriores()
    {
        $valores = function ($categoriaId, $etiquetaId, array $filtros = []) {
            $consulta = http_build_query(['categoria_id' => $categoriaId, 'etiqueta_id' => $etiquetaId, 'filtros' => $filtros]);

            return $this->getJson($this->urlTenant('filtros/valores?' . $consulta))->assertOk()->json();
        };

        $this->assertSame(['Bullpadel', 'Nox'], $valores($this->ids['paletas'], $this->ids['marca']));
        $this->assertSame(['Diamante (Potencia)', 'Redonda (Control)'], $valores($this->ids['nox'], $this->ids['forma']));
        $this->assertSame(['Hombre', 'Mujer'], $valores($this->ids['paletas'], $this->ids['genero'], [$this->ids['marca'] => 'Nox']));
        $this->assertSame(['Mujer'], $valores($this->ids['paletas'], $this->ids['genero'], [$this->ids['forma'] => 'Redonda (Control)']));
    }

    /**
     * Con un filtro en la dirección, los selects llegan completos y con el elegido
     * marcado: el script no los vuelve a pedir al abrirlos (antes mostraban sólo el
     * elegido y se redibujaban con el resto).
     *
     * @test
     */
    public function la_pagina_trae_los_selects_completos_con_el_elegido()
    {
        $url = 'categoria/paletas?' . http_build_query(['f' . $this->ids['forma'] => 'Redonda (Control)', 'f' . $this->ids['genero'] => 'mujer']);
        $pagina = $this->get($this->urlTenant($url))->assertOk();
        $opciones = $pagina->viewData('filtrosDelCatalogo')->opciones($pagina->viewData('filtrosAplicados'));

        // Cada uno con los que están antes ya aplicados: Marca (antes de Forma) ofrece
        // todas; Forma, las suyas; Género, las de las redondas; Año, ninguna.
        $this->assertSame([
            $this->ids['marca']  => ['Bullpadel', 'Nox'],
            $this->ids['forma']  => ['Diamante (Potencia)', 'Redonda (Control)'],
            $this->ids['genero'] => ['Mujer'],
            $this->ids['anio']   => [],
        ], $opciones);

        // Lo mismo que daría /filtros/valores con esos filtros anteriores.
        $consulta = http_build_query(['categoria_id' => $this->ids['paletas'], 'etiqueta_id' => $this->ids['genero'], 'filtros' => [$this->ids['forma'] => 'Redonda (Control)']]);
        $this->assertSame(['Mujer'], $this->getJson($this->urlTenant('filtros/valores?' . $consulta))->json());

        // En el HTML: todas las opciones, el elegido marcado (aunque llegó en minúsculas)
        // y marcadas como cargadas para que el script no las pida de nuevo.
        $pagina->assertSee('<option value="Redonda (Control)" selected>', false)
            ->assertSee('>Diamante (Potencia)</option>', false)
            ->assertSee('<option value="Mujer" selected>', false)
            ->assertSee('data-cargado="completo"', false);
    }

    /** @test */
    public function una_categoria_oculta_no_ofrece_valores()
    {
        $this->enTenant(function () {
            Categoria::find($this->ids['paletas'])->update(['visible' => false]);
        });

        $this->getJson($this->urlTenant('filtros/valores?categoria_id=' . $this->ids['nox'] . '&etiqueta_id=' . $this->ids['forma']))->assertNotFound();
        $this->getJson($this->urlTenant('filtros/valores?etiqueta_id=' . $this->ids['forma']))->assertStatus(422);
    }

    /** @test */
    public function sin_caracteristicas_que_sirvan_no_hay_filtros()
    {
        $this->enTenant(function () {
            $accesorios = Categoria::resolverCamino('Accesorios', true);
            $p = Producto::create([
                'proveedor_id' => Proveedor::first()->id, 'descripcion' => 'Overgrip', 'precio' => 1,
                'moneda_id' => Moneda::first()->id, 'disponible' => true, 'stock' => 1,
            ]);
            $p->categorias()->attach($accesorios->id);
        });

        $pagina = $this->get($this->urlTenant('categoria/accesorios'))->assertOk();
        $this->assertFalse($pagina->viewData('filtrosDelCatalogo')->hay());
        $pagina->assertDontSee('id="filtro_', false);
    }

    /** @test */
    public function un_menu_sigue_ofreciendo_los_suyos()
    {
        $this->enTenant(function () {
            Menu::create([
                'nombre' => 'Todas las paletas', 'slug' => 'todas', 'tipo_enlace' => 'categoria', 'enlace_id' => $this->ids['paletas'],
                'activo' => true, 'filtros_etiquetas' => [(string) $this->ids['anio']],
            ]);
        });

        $pagina = $this->get($this->urlTenant('catalogo/todas'))->assertOk();
        $this->assertSame(['Año'], $pagina->viewData('filtrosDelCatalogo')->etiquetas()->pluck('nombre')->all());
        $pagina->assertSee('"menu_id":', false);
    }
}
