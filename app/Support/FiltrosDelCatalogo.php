<?php

namespace App\Support;

use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\Menu;
use App\Models\Producto;
use App\Services\CaracteristicasPorCategoria;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los filtros por característica que ofrece una página del catálogo (Forma, Año,
 * Marca…), vengan de un menú armado a mano o de una categoría.
 *
 *  - Menú: los que eligió quien lo armó, y si son obligatorios (filtros_requeridos).
 *  - Categoría: los que pide la categoría (con los heredados y los globales), en su
 *    orden, siempre opcionales y sólo los que sirven para algo: con algún valor
 *    entre sus productos y que dejen alguno afuera. En "Paletas › Nox" no se ofrece
 *    Marca (todas son Nox), y Año sí aunque sólo algunas lo tengan cargado.
 *
 * Las vistas (barra-refinar, components/filtros-cascada) y su script trabajan con
 * esto y no con el menú: los pedidos por AJAX llevan contexto() (menu_id o categoria_id).
 *
 * Las opciones de cada filtro (opciones()) salen de la misma consulta que
 * /filtros/valores (valoresEntre()): la página llega con los selects completos y el
 * script sólo las vuelve a pedir cuando el cliente cambia un filtro.
 */
class FiltrosDelCatalogo
{
    /** @var Collection<Etiqueta> en el orden en que se muestran */
    private $etiquetas;

    /** @var bool sin elegirlos todos no se ve ningún producto */
    private $requeridos;

    /** @var array<string, bool> etiqueta_id => si ofrece "Todos" (ver Menu::filtros_config) */
    private $config;

    /** @var array<string, int> lo que identifica la página en los pedidos por AJAX */
    private $contexto;

    /** @var array<string, int> lo que la dirección tiene que conservar al filtrar */
    private $enLaDireccion;

    /** @var Menu|Categoria|null de dónde salen los productos de la página */
    private $origen;

    private function __construct(Collection $etiquetas, bool $requeridos, array $config, array $contexto, array $enLaDireccion, $origen = null)
    {
        $this->etiquetas     = $etiquetas;
        $this->requeridos    = $requeridos;
        $this->config        = $config;
        $this->contexto      = $contexto;
        $this->enLaDireccion = $enLaDireccion;
        $this->origen        = $origen;
    }

    /** La portada o una búsqueda: sin filtros por característica. */
    public static function ninguno(): self
    {
        return new self(collect(), false, [], [], []);
    }

    /**
     * Los productos entre los que se filtra: los visibles de la categoría, o los
     * disponibles del menú.
     *
     * @param Menu|Categoria $origen
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public static function productosDe($origen)
    {
        return $origen instanceof Categoria
            ? Producto::query()->visiblesEnTienda()->enCategoria($origen)
            : Producto::where('disponible', true)->delMenu($origen);
    }

    /**
     * Los valores que se ofrecen para una característica entre esos productos, con
     * los otros filtros ya aplicados: los visibles que tiene alguno, por orden alfabético.
     *
     * Los productos van como subconsulta y no como lista de ids: en "Kits por Modelo"
     * de oleomc son 30.900, que traídos a PHP y devueltos como parámetros tardaban un segundo.
     *
     * @param \Illuminate\Database\Eloquent\Builder $productos
     * @param array<int|string, string> $filtros etiqueta_id => valor
     * @return string[]
     */
    public static function valoresEntre($productos, int $etiquetaId, array $filtros): array
    {
        $productos = clone $productos;
        foreach ($filtros as $filtroEtiquetaId => $filtroValor) {
            if ($filtroValor && (int) $filtroEtiquetaId !== $etiquetaId) {
                $productos->conEtiqueta($filtroEtiquetaId, $filtroValor);
            }
        }
        $ids = $productos->select('productos.id');

        return DB::table('etiqueta_valores')
            ->where('etiqueta_id', $etiquetaId)
            ->where('visible', true)
            ->whereIn('id', function ($q) use ($ids, $etiquetaId) {
                $q->select('etiqueta_valor_id')
                  ->from('producto_etiqueta')
                  ->where('etiqueta_id', $etiquetaId)
                  ->whereIn('producto_id', $ids);
            })
            ->orderBy('valor')
            ->pluck('valor')
            ->all();
    }

    /**
     * Las opciones de cada filtro de la página, como las pide el script: cada uno con
     * los que están antes ya aplicados (en cascada, por eso en su orden).
     *
     * @param array<int|string, string> $aplicados etiqueta_id => valor elegido (de la dirección)
     * @return array<int, string[]> etiqueta_id => valores
     */
    public function opciones(array $aplicados): array
    {
        if (!$this->hay() || !$this->origen) {
            return [];
        }

        $productos = static::productosDe($this->origen);
        $opciones = [];
        $anteriores = [];
        foreach ($this->etiquetas as $etiqueta) {
            $opciones[$etiqueta->id] = static::valoresEntre($productos, $etiqueta->id, $anteriores);
            if (!empty($aplicados[$etiqueta->id])) {
                $anteriores[$etiqueta->id] = $aplicados[$etiqueta->id];
            }
        }

        return $opciones;
    }

    public static function deMenu(?Menu $menu): self
    {
        if (!$menu || !$menu->tieneFiltros()) {
            return static::ninguno();
        }

        return new self(
            $menu->getEtiquetasFiltro(),
            (bool) $menu->filtros_requeridos,
            $menu->filtros_config ?? [],
            ['menu_id' => $menu->id],
            // Con slug el menú ya está en la dirección (/catalogo/{slug}); si no, va como ?menu=.
            $menu->slug ? [] : ['menu' => $menu->id],
            $menu
        );
    }

    public static function deCategoria(Categoria $categoria): self
    {
        $candidatas = array_values(array_filter(
            (new CaracteristicasPorCategoria())->deCategoria($categoria->id),
            function (Caracteristica $c) { return $c->visible(); }
        ));
        if (!$candidatas) {
            return static::ninguno();
        }

        $ids = array_map(function (Caracteristica $c) { return $c->etiquetaId(); }, $candidatas);
        $ofrecidas = static::queSirvenEntre(static::productosDe($categoria), $ids);
        if (!$ofrecidas) {
            return static::ninguno();
        }

        $etiquetas = Etiqueta::whereIn('id', $ofrecidas)->get()->sortBy(function (Etiqueta $e) use ($ids) {
            return array_search($e->id, $ids);
        })->values();

        return new self($etiquetas, false, [], ['categoria_id' => $categoria->id], [], $categoria);
    }

    /**
     * De esas características, las que sirven para filtrar esos productos: alguno
     * tiene un valor visible y elegir uno deja productos afuera (hay dos valores
     * distintos, o hay productos que no la tienen cargada).
     *
     * Una consulta para todas: en una categoría grande (30.000 productos en oleomc)
     * no se recorre una por una.
     *
     * @param \Illuminate\Database\Eloquent\Builder $productos
     * @param int[] $etiquetaIds
     * @return int[] en el mismo orden
     */
    private static function queSirvenEntre($productos, array $etiquetaIds): array
    {
        $total = (clone $productos)->count();
        if ($total === 0) {
            return [];
        }

        $usos = DB::table('producto_etiqueta as pe')
            ->join('etiqueta_valores as ev', 'ev.id', '=', 'pe.etiqueta_valor_id')
            ->where('ev.visible', true)
            ->whereIn('pe.etiqueta_id', $etiquetaIds)
            ->whereIn('pe.producto_id', (clone $productos)->select('productos.id'))
            ->groupBy('pe.etiqueta_id')
            ->selectRaw('pe.etiqueta_id, count(distinct pe.etiqueta_valor_id) as valores, count(distinct pe.producto_id) as productos')
            ->get()
            ->keyBy('etiqueta_id');

        return array_values(array_filter($etiquetaIds, function ($id) use ($usos, $total) {
            $uso = $usos->get($id);

            return $uso && ($uso->valores > 1 || $uso->productos < $total);
        }));
    }

    public function hay(): bool
    {
        return $this->etiquetas->isNotEmpty();
    }

    /** @return Collection<Etiqueta> */
    public function etiquetas(): Collection
    {
        return $this->etiquetas;
    }

    public function requeridos(): bool
    {
        return $this->requeridos;
    }

    /** Los opcionales van en el panel "Filtros"; los obligatorios, a la vista. */
    public function enPanel(): bool
    {
        return $this->hay() && !$this->requeridos;
    }

    /** @return array<string, bool> */
    public function config(): array
    {
        return $this->config;
    }

    /** @return array<string, int> ej. ['categoria_id' => 3] */
    public function contexto(): array
    {
        return $this->contexto;
    }

    /** @return array<string, int> ej. ['menu' => 5] en un menú viejo sin slug */
    public function enLaDireccion(): array
    {
        return $this->enLaDireccion;
    }
}
