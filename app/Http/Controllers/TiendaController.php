<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Configuracion;
use App\Models\Etiqueta;
use App\Models\MedioDePago;
use App\Models\Menu;
use App\Models\Producto;
use App\Support\BusquedaDeTexto;
use App\Support\FiltrosDelCatalogo;
use App\Support\OrdenDeProductos;
use App\Support\RefinadoDelCatalogo;
use App\Support\SelectorDeVariantes;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TiendaController extends Controller
{
    public function index(Request $request)
    {
        $etiquetaId  = $this->idDeLaConsulta($request, 'etiqueta');
        $proveedorId = $this->idDeLaConsulta($request, 'proveedor');
        $menuId      = $this->idDeLaConsulta($request, 'menu');

        // Redirigir URLs legacy al slug si el menú ya tiene uno
        if ($menuId !== null) {
            $menuLegacy = Menu::find($menuId);
            if ($menuLegacy && !$menuLegacy->activo) {
                abort(404);
            }
            if ($menuLegacy && $menuLegacy->slug) {
                $queryParams = $request->except(['menu', 'etiqueta', 'etiqueta_valor', 'proveedor', 'especificacion']);
                $slugUrl = route('tienda.catalogo', $menuLegacy->slug);
                if (!empty($queryParams)) {
                    $slugUrl .= '?' . http_build_query($queryParams);
                }
                return redirect($slugUrl, 301);
            }
        }

        $query = Producto::paraLaGrilla()
            ->visiblesEnTienda();

        // Filtro por búsqueda
        if ($request->filled('buscar')) {
            $this->aplicarFiltroBusqueda($query, $request->buscar);
        }

        // Filtros directos desde URL (modo legacy / sin slug)
        if ($etiquetaId !== null) {
            $query->conEtiqueta($etiquetaId, $request->etiqueta_valor);
        }

        if ($proveedorId !== null) {
            $query->where('proveedor_id', $proveedorId);
        }

        $this->aplicarEspecificacion($request, $query);

        // Menú (solo para filtro_stock y contexto de filtros en cascada)
        $menuActual = null;
        if ($menuId !== null) {
            $menuActual = Menu::find($menuId);
            if (!$menuActual) {
                abort(404);
            }
        }

        $query->segunDisponibilidadDelMenu($menuActual);

        $filtrosDelCatalogo = FiltrosDelCatalogo::deMenu($menuActual);
        [$filtrosAplicados, $filtrosIncompletos] = $this->aplicarFiltrosCascada($request, $query, $filtrosDelCatalogo);

        $productos = $this->paginar($request, $query, $filtrosIncompletos, OrdenDeProductos::porNombre());

        $etiquetas    = Etiqueta::where('visible_usuarios', true)->orderBy('nombre')->get();
        $mostrarPrecios = Configuracion::mostrarPrecios();

        return view('tienda.index', compact('productos', 'etiquetas', 'mostrarPrecios', 'menuActual', 'filtrosDelCatalogo', 'filtrosAplicados', 'filtrosIncompletos'));
    }

    public function catalogo(string $slug, Request $request)
    {
        $menuActual = Menu::where('slug', $slug)->where('activo', true)->firstOrFail();

        $query = Producto::paraLaGrilla()
            ->visiblesEnTienda();

        $query->delMenu($menuActual);

        if ($request->filled('buscar')) {
            $this->aplicarFiltroBusqueda($query, $request->buscar);
        }

        $filtrosDelCatalogo = FiltrosDelCatalogo::deMenu($menuActual);
        [$filtrosAplicados, $filtrosIncompletos] = $this->aplicarFiltrosCascada($request, $query, $filtrosDelCatalogo);

        $productos = $this->paginar($request, $query, $filtrosIncompletos, OrdenDeProductos::deMenu($menuActual));

        $etiquetas    = Etiqueta::where('visible_usuarios', true)->orderBy('nombre')->get();
        $mostrarPrecios = Configuracion::mostrarPrecios();

        return view('tienda.index', compact('productos', 'etiquetas', 'mostrarPrecios', 'menuActual', 'filtrosDelCatalogo', 'filtrosAplicados', 'filtrosIncompletos'));
    }

    /**
     * La página de una categoría: sus productos y los de sus subcategorías. Una
     * categoría oculta (o dentro de una oculta) no existe para el cliente: 404.
     *
     * Ofrece filtrar por las características que pide la categoría (Forma, Año…),
     * sin configurar nada (ver FiltrosDelCatalogo::deCategoria).
     */
    public function categoria(string $slug, Request $request)
    {
        $categoriaActual = Categoria::where('slug', $slug)->firstOrFail();
        if (!$categoriaActual->esVisibleEnTienda()) {
            abort(404);
        }

        $query = Producto::paraLaGrilla()
            ->visiblesEnTienda()
            ->enCategoria($categoriaActual);

        if ($request->filled('buscar')) {
            $this->aplicarFiltroBusqueda($query, $request->buscar);
        }

        $filtrosDelCatalogo = FiltrosDelCatalogo::deCategoria($categoriaActual);
        [$filtrosAplicados] = $this->aplicarFiltrosCascada($request, $query, $filtrosDelCatalogo);

        $productos = $this->paginar($request, $query, false, OrdenDeProductos::deCategoria($categoriaActual));

        // Los accesos a las de adentro: visibles (la madre ya lo es, alcanza con su
        // propia marca) y con productos, como en el menú: no se ofrece un estante vacío.
        $conProductos = Categoria::idsConProductos();
        $subcategorias = $categoriaActual->children->filter(function (Categoria $c) use ($conProductos) {
            return $c->marcadaVisible() && isset($conProductos[$c->id]);
        })->values();

        $menuActual = null;
        $filtrosIncompletos = false;
        $etiquetas = Etiqueta::where('visible_usuarios', true)->orderBy('nombre')->get();
        $mostrarPrecios = Configuracion::mostrarPrecios();

        return view('tienda.index', compact(
            'productos', 'etiquetas', 'mostrarPrecios', 'menuActual', 'filtrosDelCatalogo', 'filtrosAplicados', 'filtrosIncompletos',
            'categoriaActual', 'subcategorias'
        ));
    }

    /**
     * Los valores que ofrece un filtro (AJAX), entre los productos de un menú o de
     * una categoría y con los filtros anteriores ya elegidos.
     */
    public function filtrosValores(Request $request)
    {
        $request->validate([
            'menu_id'      => 'required_without:categoria_id|nullable|integer|exists:menus,id',
            'categoria_id' => 'required_without:menu_id|nullable|integer',
            'etiqueta_id'  => 'required|integer|exists:etiquetas,id,visible_usuarios,1',
            'filtros'      => 'nullable|array',
        ]);

        if ($request->filled('categoria_id')) {
            $origen = Categoria::find((int) $request->categoria_id);
            if (!$origen || !$origen->esVisibleEnTienda()) {
                abort(404);
            }
        } else {
            $origen = Menu::findOrFail($request->menu_id);
        }

        // La misma consulta con la que la página trae las opciones ya cargadas.
        return response()->json(FiltrosDelCatalogo::valoresEntre(
            FiltrosDelCatalogo::productosDe($origen), (int) $request->etiqueta_id, $this->filtrosDeLaConsulta($request)
        ));
    }

    /**
     * Obtener productos filtrados via AJAX (para filtros en cascada)
     */
    public function productosAjax(Request $request)
    {
        $query = Producto::paraLaGrilla()
            ->visiblesEnTienda();

        $menuActual = null;
        $orden = OrdenDeProductos::porNombre();
        $menuId = $this->idDeLaConsulta($request, 'menu_id');
        if ($menuId !== null) {
            $menuActual = Menu::find($menuId);
            if ($menuActual) {
                $query->delMenu($menuActual);
                $orden = OrdenDeProductos::deMenu($menuActual);
            }
        }

        if ($request->filled('categoria_id')) {
            $categoria = Categoria::find((int) $request->categoria_id);
            if (!$categoria || !$categoria->esVisibleEnTienda()) {
                abort(404);
            }
            $query->enCategoria($categoria);
            $orden = OrdenDeProductos::deCategoria($categoria);
        }

        $proveedorId = $this->idDeLaConsulta($request, 'proveedor');
        if ($proveedorId !== null) {
            $query->where('proveedor_id', $proveedorId);
        }

        $etiquetaId = $this->idDeLaConsulta($request, 'etiqueta');
        if ($etiquetaId !== null) {
            $query->conEtiqueta($etiquetaId, $request->etiqueta_valor);
        }

        $this->aplicarEspecificacion($request, $query);

        foreach ($this->filtrosDeLaConsulta($request) as $filtroId => $valor) {
            $query->conEtiqueta($filtroId, $valor);
        }

        if ($request->filled('buscar')) {
            $this->aplicarFiltroBusqueda($query, $request->buscar);
        }

        $refinado = RefinadoDelCatalogo::desde($request);
        $refinado->aplicar($query);
        $productos = $refinado->orden($orden)->aplicar($query)->paginate(12);
        Producto::cargarParaLaGrilla($productos->getCollection());
        $mostrarPrecios = Configuracion::mostrarPrecios();
        $menuEnSidebar  = Configuracion::menuEnSidebar();

        $html = view('tienda.partials.productos-grid', compact('productos', 'mostrarPrecios', 'menuEnSidebar'))->render();

        return response()->json([
            'html'     => $html,
            'total'    => $productos->total(),
            'hasPages' => $productos->hasPages(),
        ]);
    }

    /**
     * Forma corta /producto/{id}: siempre 301 a la canónica con slug.
     */
    public function showPorId(Producto $producto)
    {
        return $this->redirigirACanonica($producto);
    }

    /**
     * TODO(public_id): URLs viejas /producto/{uuid}, de cuando public_id era la
     * route key. Se elimina junto con la columna public_id.
     *
     * No usa route-model binding porque el binding resuelve por id, no por uuid.
     */
    public function showPorPublicId($publicId)
    {
        $producto = Producto::where('public_id', $publicId)->firstOrFail();

        return $this->redirigirACanonica($producto);
    }

    private function redirigirACanonica(Producto $producto)
    {
        $url = $producto->url();

        // Preservar la query string o se pierde la atribución de campañas (utm_*).
        if ($qs = request()->getQueryString()) {
            $url .= '?' . $qs;
        }

        return redirect($url, 301);
    }

    public function show($slug, Producto $producto)
    {
        // La URL resuelve por el id, así que el slug del primer segmento puede venir
        // viejo o directamente inventado. Si no es el canónico, 301 -- mismo criterio
        // que el redirect de menús legacy en index().
        if ($slug !== $producto->slugUrl()) {
            return $this->redirigirACanonica($producto);
        }

        // "Mostrar en tienda" apagado: no existe para el público, aunque tenga el
        // enlace. Quien lo edita en el panel sí lo ve, para revisarlo antes de mostrarlo.
        if (!$producto->disponible && !optional(auth()->user())->puede('productos.ver')) {
            abort(404);
        }

        $producto->load(['proveedor', 'etiquetasPublicas', 'especificaciones', 'moneda', 'imagenes']);
        $mostrarPrecios = Configuracion::mostrarPrecios();

        // Inicio › Bebidas › Gaseosas › el producto: en qué estante está.
        $estante = $producto->estanteParaMigas();
        $migas = $estante ? array_reverse($estante->linaje()) : [];

        // Con variantes, el cliente elige una (Talle M) antes de agregarlo.
        $selector = SelectorDeVariantes::para($producto);

        // "Medios de pago": cuánto sale con cada medio que acepta la tienda.
        $segunComoPague = $mostrarPrecios ? $producto->preciosSegunMedioDePago(MedioDePago::activos()->get()) : [];

        return view('tienda.show', compact('producto', 'mostrarPrecios', 'migas', 'selector', 'segunComoPague'));
    }

    // ─── Helpers privados ────────────────────────────────────────────────────

    /**
     * Un id que viene en la dirección, o null si no vino. Con letras ("undefined") o
     * un número que no entra en la columna es una página que no existe: 404, en vez
     * del error que daba la base.
     */
    private function idDeLaConsulta(Request $request, string $nombre): ?int
    {
        if (!$request->filled($nombre)) {
            return null;
        }

        $valor = $request->input($nombre);
        if (!is_scalar($valor) || !preg_match('/^[0-9]{1,18}$/D', (string) $valor)) {
            abort(404);
        }

        return (int) $valor;
    }

    /**
     * Los filtros elegidos (filtros[12]=Redonda). Lo que no tiene esa forma se ignora.
     *
     * @return array<int, string> etiqueta_id => valor
     */
    private function filtrosDeLaConsulta(Request $request): array
    {
        $filtros = $request->input('filtros');
        if (!is_array($filtros)) {
            return [];
        }

        return array_filter($filtros, function ($valor, $etiquetaId) {
            return $valor && is_scalar($valor) && preg_match('/^[0-9]{1,18}$/D', (string) $etiquetaId);
        }, ARRAY_FILTER_USE_BOTH);
    }

    /** Lo que dice alguna especificación. Un texto mal codificado se ignora: la base no lo acepta. */
    private function aplicarEspecificacion(Request $request, $query)
    {
        $texto = $request->input('especificacion');
        if (!$request->filled('especificacion') || !mb_check_encoding($texto, 'UTF-8')) {
            return;
        }

        $query->whereHas('especificaciones', function ($q) use ($texto) {
            $q->where('valor', 'ilike', "%{$texto}%");
        });
    }

    /**
     * Cada palabra tiene que estar en el nombre, el código o un dato visible del
     * producto, sin importar tildes ni orden (ver BusquedaDeTexto).
     */
    private function aplicarFiltroBusqueda($query, string $buscar)
    {
        foreach (BusquedaDeTexto::palabras($buscar) as $palabra) {
            $patron = BusquedaDeTexto::patron($palabra);
            $query->where(function ($q) use ($patron) {
                BusquedaDeTexto::contiene($q, 'descripcion', $patron);
                BusquedaDeTexto::contiene($q, 'id_proveedor', $patron);
                // Sólo lo que el cliente ve: buscar por un dato interno (un valor o una
                // característica ocultos) no tiene que traer productos que no lo muestran.
                //
                // El texto se busca en la lista de valores (etiqueta_valores, ~2.400 en
                // oleomc) y no fila por fila en producto_etiqueta (~93.000): es el mismo
                // texto (ProductoEtiqueta lo copia al guardarse) y cada búsqueda de la
                // tienda pasa de ~180 ms a ~60 ms.
                $q->orWhereIn('productos.id', function ($conValor) use ($patron) {
                    $conValor->select('producto_etiqueta.producto_id')->from('producto_etiqueta')
                        ->whereIn('producto_etiqueta.etiqueta_valor_id', function ($valores) use ($patron) {
                            $valores->select('etiqueta_valores.id')->from('etiqueta_valores')
                                ->join('etiquetas', 'etiquetas.id', '=', 'etiqueta_valores.etiqueta_id')
                                ->where('etiquetas.visible_usuarios', true)
                                ->where('etiqueta_valores.visible', true);
                            BusquedaDeTexto::contiene($valores, 'etiqueta_valores.valor', $patron, 'and');
                        });
                });
            });
        }
    }

    private function aplicarFiltrosCascada(Request $request, $query, FiltrosDelCatalogo $filtros): array
    {
        $filtrosAplicados = [];
        foreach ($request->all() as $key => $value) {
            if (preg_match('/^f(\d+)$/', $key, $matches) && $value && is_scalar($value)) {
                $etiquetaId = (int) $matches[1];
                $filtrosAplicados[$etiquetaId] = $value;
                $query->conEtiqueta($etiquetaId, $value);
            }
        }

        $filtrosIncompletos = false;
        // Sólo cuentan los filtros que el cliente ve (Menu::getEtiquetasFiltro).
        if ($filtros->requeridos()) {
            foreach ($filtros->etiquetas()->pluck('id') as $etiquetaId) {
                if (empty($filtrosAplicados[$etiquetaId])) {
                    $filtrosIncompletos = true;
                    break;
                }
            }
        }

        return [$filtrosAplicados, $filtrosIncompletos];
    }

    private function paginar(Request $request, $query, bool $filtrosIncompletos, OrdenDeProductos $orden)
    {
        // Lo que eligió el cliente: rango de precio, "solo con stock" y "Ordenar por".
        $refinado = RefinadoDelCatalogo::desde($request);
        $refinado->aplicar($query);
        $orden = $refinado->orden($orden);

        if ($filtrosIncompletos) {
            return new LengthAwarePaginator([], 0, 12, 1, [
                'path'  => $request->url(),
                'query' => $request->query(),
            ]);
        }

        $productos = $orden->aplicar($query)->paginate(12);

        if ($productos->currentPage() > max($productos->lastPage(), 1)) {
            abort(404);
        }

        // Lo que la tarjeta necesita de toda la página de una vez: el "Desde $…" y el
        // mejor precio según cómo pague ("$593.100 con Transferencia").
        Producto::cargarParaLaGrilla($productos->getCollection());

        return $productos;
    }
}
