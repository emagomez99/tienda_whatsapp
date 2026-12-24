<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CarritoController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\TiendaController;
use App\Http\Controllers\Admin\ConfiguracionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\CategoriaController;
use App\Http\Controllers\Admin\EtiquetaController;
use App\Http\Controllers\Admin\EtiquetaValorController;
use App\Http\Controllers\Admin\MedioDePagoController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\MonedaController;
use App\Http\Controllers\Admin\AvisosController;
use App\Http\Controllers\Admin\PedidoController;
use App\Http\Controllers\Admin\PedidoEstadoController;
use App\Http\Controllers\Admin\ImportacionController;
use App\Http\Controllers\Admin\ProductoController;
use App\Http\Controllers\Admin\ProveedorController;
use App\Http\Controllers\Admin\PerfilController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

// Todas las rutas de la tienda viven aquí.
// InitializeTenancyByDomain ya se aplica en RouteServiceProvider.
// PreventAccessFromCentralDomains impide que dominios centrales accedan a rutas de tenant.
Route::middleware([PreventAccessFromCentralDomains::class])->group(function () {

    // Rutas públicas de la tienda
    Route::get('/', [TiendaController::class, 'index'])->name('tienda.index');
    Route::get('/catalogo/{slug}', [TiendaController::class, 'catalogo'])->name('tienda.catalogo');
    Route::get('/categoria/{slug}', [TiendaController::class, 'categoria'])->name('tienda.categoria');
    // El id va en su propio segmento (no pegado al slug con guión) para que no haya
    // ambigüedad cuando el slug termina en número -- ej. /producto/jcb-991-00131/17080.
    // Ver Producto::url() y TiendaController::show().
    Route::get('/producto/{slug}/{producto}', [TiendaController::class, 'show'])
        ->name('tienda.show')
        ->where('producto', '[0-9]+')
        ->middleware('throttle:producto');

    // Forma corta /producto/{id}: redirige a la canónica. Sólo matchea dígitos, así
    // que NO es ambigua -- /producto/jcb-991-00131 (un slug suelto) cae en 404, que
    // es justamente lo que buscamos.
    Route::get('/producto/{producto}', [TiendaController::class, 'showPorId'])
        ->name('tienda.show.id')
        ->where('producto', '[0-9]+')
        ->middleware('throttle:producto');

    // TODO(public_id): retrocompatibilidad temporal con las URLs viejas
    // /producto/{uuid}, de cuando public_id era la route key. Se elimina junto con
    // la columna -- `grep -rn "TODO(public_id)"` lista todo lo que hay que tocar.
    Route::get('/producto/{public_id}', [TiendaController::class, 'showPorPublicId'])
        ->name('tienda.show.legacy')
        ->where('public_id', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}')
        ->middleware('throttle:producto');
    Route::get('/filtros/valores', [TiendaController::class, 'filtrosValores'])->name('tienda.filtros.valores');
    Route::get('/productos/ajax', [TiendaController::class, 'productosAjax'])->name('tienda.productos.ajax');
    Route::get('/sitemap.xml', [SeoController::class, 'sitemapIndex'])->name('tienda.sitemap');
    Route::get('/sitemap-paginas.xml', [SeoController::class, 'sitemapPaginas'])->name('tienda.sitemap.paginas');
    Route::get('/sitemap-productos-{pagina}.xml', [SeoController::class, 'sitemapProductos'])
        ->where('pagina', '[0-9]+')
        ->name('tienda.sitemap.productos');
    Route::get('/robots.txt', [SeoController::class, 'robots'])->name('tienda.robots');

    // Rutas del carrito
    Route::prefix('carrito')->name('carrito.')->group(function () {
        Route::get('/', [CarritoController::class, 'index'])->name('index');
        Route::get('/cantidad', [CarritoController::class, 'cantidad'])->name('cantidad');
        Route::post('/agregar/{producto}', [CarritoController::class, 'agregar'])->name('agregar');
        Route::put('/actualizar/{producto}', [CarritoController::class, 'actualizar'])->name('actualizar');
        Route::delete('/eliminar/{producto}', [CarritoController::class, 'eliminar'])->name('eliminar');
        Route::delete('/vaciar', [CarritoController::class, 'vaciar'])->name('vaciar');
        Route::get('/checkout', [CarritoController::class, 'checkout'])->name('checkout');
        Route::post('/enviar', [CarritoController::class, 'enviarPedido'])->middleware('throttle:pedido')->name('enviar');
        Route::get('/stock/{producto}', [CarritoController::class, 'stockProducto'])->name('stock');
    });

    // Rutas de autenticación
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:ingreso');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Rutas de administración (protegidas)
    Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/avisos', AvisosController::class)->name('avisos');

        // Ayuda: todos pueden entrar; cada uno ve los temas de lo que puede usar.
        Route::get('/ayuda', [\App\Http\Controllers\Admin\AyudaController::class, 'index'])->name('ayuda.index');
        Route::get('/ayuda/{tema}', [\App\Http\Controllers\Admin\AyudaController::class, 'show'])->name('ayuda.show')->where('tema', '[a-z-]+');

        Route::get('/productos/buscar', [ProductoController::class, 'buscarParaPedido'])->name('productos.buscar');
        Route::get('/productos/preview-slug', [ProductoController::class, 'previewSlug'])->name('productos.preview-slug')->middleware('permiso:productos.ver');
        Route::get('/especificaciones/claves', [ProductoController::class, 'buscarEspecificacionClaves'])->name('especificaciones.claves')->middleware('permiso:productos.ver');
        Route::get('/especificaciones/valores', [ProductoController::class, 'buscarEspecificacionValores'])->name('especificaciones.valores')->middleware('permiso:productos.ver');
        Route::get('/productos/{producto}/historial', [ProductoController::class, 'historial'])->name('productos.historial');
        Route::post('/productos/{producto}/ajustar-stock', [ProductoController::class, 'ajustarStock'])->name('productos.ajustar-stock');

        Route::post('/productos/categorias', [ProductoController::class, 'categoriasEnMasa'])->name('productos.categorias-en-masa');
        // Productos con Excel (ver ImportacionController). Antes del resource de productos.
        Route::get('/productos/importar', [ImportacionController::class, 'index'])->name('importaciones.index');
        Route::post('/productos/importar', [ImportacionController::class, 'store'])->name('importaciones.store');
        Route::get('/productos/plantilla', [ImportacionController::class, 'plantilla'])->name('importaciones.plantilla');
        Route::get('/productos/exportar', [ImportacionController::class, 'exportar'])->name('importaciones.exportar');
        Route::get('/productos/exportar/avance', [ImportacionController::class, 'avanceDeExportacion'])->name('importaciones.exportar.avance');
        Route::get('/importaciones/{importacion}', [ImportacionController::class, 'show'])->name('importaciones.show');
        Route::get('/importaciones/{importacion}/errores', [ImportacionController::class, 'errores'])->name('importaciones.errores');
        Route::post('/importaciones/{importacion}/aplicar', [ImportacionController::class, 'aplicar'])->name('importaciones.aplicar');
        Route::post('/importaciones/{importacion}/cancelar', [ImportacionController::class, 'cancelar'])->name('importaciones.cancelar');
        // Sin "show": ningún controlador del panel lo tiene y nadie enlaza a esas
        // direcciones; escritas a mano daban error 500 en vez de "no encontrado".
        Route::resource('productos', ProductoController::class)->except(['show']);
        // "Todos los productos" ya no es una pantalla: se configura en cada característica.
        // La dirección vieja (favoritos, enlaces) lleva a Características en vez de dar error.
        // Antes del resource: si no, categorias/{categoria} se queda con "todos".
        Route::redirect('/categorias/todos', '/admin/etiquetas')->name('categorias.todos');
        Route::post('/categorias/reordenar', [CategoriaController::class, 'reordenar'])->name('categorias.reordenar');
        Route::post('/categorias/rapida', [CategoriaController::class, 'crearRapida'])->name('categorias.rapida');
        Route::get('/categorias/{categoria}/productos-para-destacar', [CategoriaController::class, 'productosParaDestacar'])->name('categorias.productos-para-destacar');
        Route::post('/categorias/{categoria}/mover', [CategoriaController::class, 'mover'])->name('categorias.mover');
        Route::patch('/categorias/{categoria}/visibilidad', [CategoriaController::class, 'cambiarVisibilidad'])->name('categorias.visibilidad');
        Route::resource('categorias', CategoriaController::class)->except(['show'])->parameters(['categorias' => 'categoria']);
        Route::resource('proveedores', ProveedorController::class)->except(['show'])->parameters(['proveedores' => 'proveedor']);
        Route::resource('usuarios', UserController::class)->except(['show']);
        Route::resource('perfiles', PerfilController::class)->except(['show'])->parameters(['perfiles' => 'perfil']);
        Route::resource('etiquetas', EtiquetaController::class);
        Route::get('/etiquetas/{etiqueta}/valores', [EtiquetaController::class, 'buscarValores'])->name('etiquetas.valores');
        Route::get('/etiquetas/{etiqueta}/valores/estado', [EtiquetaController::class, 'estadoValor'])->name('etiquetas.valores.estado');
        Route::patch('/etiquetas/{etiqueta}/visibilidad', [EtiquetaController::class, 'cambiarVisibilidad'])->name('etiquetas.visibilidad');
        Route::patch('/etiqueta-valores/{valor}/visibilidad', [EtiquetaValorController::class, 'cambiarVisibilidad'])->name('etiqueta-valores.visibilidad');
        Route::put('/etiqueta-valores/{valor}', [EtiquetaValorController::class, 'update'])->name('etiqueta-valores.update');
        Route::post('/etiqueta-valores/{valor}/fusionar', [EtiquetaValorController::class, 'fusionar'])->name('etiqueta-valores.fusionar');
        Route::delete('/etiqueta-valores/{valor}', [EtiquetaValorController::class, 'destroy'])->name('etiqueta-valores.destroy');
        Route::resource('monedas', MonedaController::class)->except(['show']);

        Route::get('/medios-de-pago', [MedioDePagoController::class, 'index'])->name('medios-pago.index');
        Route::put('/medios-de-pago', [MedioDePagoController::class, 'update'])->name('medios-pago.update');
        Route::post('/medios-de-pago', [MedioDePagoController::class, 'store'])->name('medios-pago.store');
        Route::patch('/medios-de-pago/{medio}/mover', [MedioDePagoController::class, 'mover'])->name('medios-pago.mover');
        Route::delete('/medios-de-pago/{medio}', [MedioDePagoController::class, 'destroy'])->name('medios-pago.destroy');

        Route::get('/configuraciones', [ConfiguracionController::class, 'index'])->name('configuraciones.index');
        Route::put('/configuraciones', [ConfiguracionController::class, 'update'])->name('configuraciones.update');
        Route::post('/configuraciones/vista-previa-whatsapp', [ConfiguracionController::class, 'vistaPreviaWhatsapp'])->name('configuraciones.vista-previa-whatsapp');

        Route::get('/pedidos', [PedidoController::class, 'index'])->name('pedidos.index');
        Route::get('/pedidos/create', [PedidoController::class, 'create'])->name('pedidos.create');
        Route::get('/pedidos/buscar-cliente', [PedidoController::class, 'buscarCliente'])->name('pedidos.buscar-cliente');
        Route::get('/pedidos/sugerir-clientes', [PedidoController::class, 'sugerirClientes'])->name('pedidos.sugerir-clientes');
        Route::post('/pedidos', [PedidoController::class, 'store'])->name('pedidos.store');
        Route::get('/pedidos/{pedido}', [PedidoController::class, 'show'])->name('pedidos.show');
        Route::post('/pedidos/{pedido}/confirmar', [PedidoController::class, 'confirmar'])->name('pedidos.confirmar');
        Route::post('/pedidos/{pedido}/cancelar', [PedidoController::class, 'cancelar'])->name('pedidos.cancelar');
        Route::put('/pedidos/{pedido}/productos/{item}', [PedidoController::class, 'updateProducto'])->name('pedidos.productos.update');
        Route::delete('/pedidos/{pedido}/productos/{item}', [PedidoController::class, 'destroyProducto'])->name('pedidos.productos.destroy');
        Route::post('/pedidos/{pedido}/productos', [PedidoController::class, 'addProducto'])->name('pedidos.productos.add');
        Route::post('/pedidos/{pedido}/productos/{item}/tomar-stock', [PedidoController::class, 'tomarDelStock'])->name('pedidos.productos.tomar-stock');
        Route::patch('/pedidos/{pedido}/estado', [PedidoController::class, 'cambiarEstado'])->name('pedidos.estado');
        Route::patch('/pedidos/{pedido}/pagado', [PedidoController::class, 'pagado'])->name('pedidos.pagado');

        Route::get('/estados-de-pedidos', [PedidoEstadoController::class, 'index'])->name('estados-pedido.index');
        Route::put('/estados-de-pedidos', [PedidoEstadoController::class, 'update'])->name('estados-pedido.update');
        Route::post('/estados-de-pedidos', [PedidoEstadoController::class, 'store'])->name('estados-pedido.store');
        Route::patch('/estados-de-pedidos/{estado}/mover', [PedidoEstadoController::class, 'mover'])->name('estados-pedido.mover');
        Route::delete('/estados-de-pedidos/{estado}', [PedidoEstadoController::class, 'destroy'])->name('estados-pedido.destroy');

        // Antes del resource: si no, menus/{menu} se queda con "contar-productos".
        Route::get('/menus/contar-productos', [MenuController::class, 'contarProductos'])->name('menus.contar-productos');
        Route::patch('/menus/origen', [MenuController::class, 'cambiarOrigen'])->name('menus.origen');
        Route::resource('menus', MenuController::class)->except(['show']);

        // Estas pantallas no tienen "ver": abrir /admin/categorias/12 (un enlace a mano,
        // un favorito) daba un error 405. Va a editar, que es lo que se busca.
        foreach (['productos', 'categorias', 'proveedores', 'usuarios', 'perfiles', 'monedas', 'menus'] as $seccion) {
            // Sólo GET y con nombre propio: `route:cache` no acepta dos rutas con el mismo nombre.
            Route::get('/' . $seccion . '/{id}', '\Illuminate\Routing\RedirectController')
                ->defaults('destination', '/admin/' . $seccion . '/{id}/edit')->defaults('status', 302)
                ->where('id', '[0-9]+')->name($seccion . '.ver');
        }
        Route::post('/menus/reordenar', [MenuController::class, 'reordenar'])->name('menus.reordenar');
        Route::post('/menus/{menu}/mover', [MenuController::class, 'mover'])->name('menus.mover');
        Route::get('/menus/etiqueta/{etiqueta}/valores', [MenuController::class, 'valoresEtiqueta'])->name('menus.etiqueta.valores');
    });
});
