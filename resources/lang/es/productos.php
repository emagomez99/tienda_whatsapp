<?php

/**
 * Textos de ayuda de los formularios de producto (alta y edición).
 *
 * Viven acá y no en las vistas porque los dos formularios tienen los mismos campos:
 * cuando el texto estaba escrito en cada blade, la ayuda existía sólo en edición y
 * faltaba justo en el alta, que es donde más se necesita.
 *
 * Se usan con el partial admin.productos.partials.ayuda:
 *     @include('admin.productos.partials.ayuda', ['texto' => __('productos.ayuda.precio')])
 */

return [

    'ayuda' => [

        'id_proveedor' => 'El código del producto: el que usa tu proveedor o uno tuyo. Se muestra en la tienda y sirve para buscarlo. El botón ↻ inventa uno con las letras para los códigos que tenga el proveedor.',

        'proveedor' => 'Quién te provee este producto. Sirve para el código automático y para filtrar el listado.',

        'moneda' => 'Moneda en la que se le cobra al cliente. Es la que se muestra en la tienda junto al precio.',

        'precio' => "Precio de venta al público. Podés fijarlo vos, dejar que salga del costo de compra más un margen o elegir «Consultar» para no publicarlo. Solo se muestra en la tienda si la configuración 'Mostrar precios' está activa.",

        'compra' => 'Cuánto te cuesta el producto y en qué moneda te lo cobra el proveedor. Es opcional: sirve para calcular el precio de venta por margen y para que el sistema lo actualice solo cuando cambia la cotización.',

        'venta' => 'Cuánto le cobrás al cliente. Con "Precio fijo" el valor lo ponés vos y no se mueve. Con "Por margen" lo calcula el sistema a partir del costo de compra, convertido a la moneda de venta.',

        'margen_ganancia' => 'Cuánto le sumás al costo, en porcentaje. Con un costo de 100 y un margen de 40, el precio de venta es 140. El sistema lo recalcula solo cada vez que actualizás la cotización de las monedas involucradas.',

        // El alta permite escribir el stock; la edición no (se ajusta con movimientos).
        'stock_inicial' => 'Cantidad con la que arranca el producto. Después no se edita directamente: se modifica con ajustes, para que cada entrada y salida quede registrada en el historial.',

        'stock_edicion' => "El stock no se edita directamente. Usá 'Ajustar' para registrar entradas o salidas con trazabilidad completa en el historial.",

        'disponible' => 'Si está desactivado, el producto no aparece en la tienda aunque tenga stock.',

        'por_encargue' => "Prendido, el cliente lo puede pedir aunque no te quede stock, y vos lo conseguís después (por encargue). En la tienda ve el aviso 'Sin stock. Podés encargarlo.'.",

        'seo' => 'Si dejás estos campos vacíos, se usa el nombre del producto como título y un resumen de la descripción detallada como meta description.',
        'galeria' => 'La primera imagen es la principal: la que se ve en el listado y en Google. Las demás aparecen en el carrusel de la ficha. Arrastrá para cambiar el orden, o usá ★ para pasar una al primer lugar. Se recomienda fondo blanco o transparente.',

        'categorias' => 'El estante donde va el producto: Gaseosas, Fideos, Detergentes. Puede estar en más de uno. Si elegís uno de adentro (Bebidas › Gaseosas), aparece también en el de afuera (Bebidas) sin marcarlo.',
        'etiquetas' => 'Lo que piden sus categorías para describir el producto (Marca, Sabor, Contenido…) y que la tienda usa en los filtros. Cuáles se piden se define en cada categoría; las marcadas con * son obligatorias. Al escribir el valor se sugieren los que ya existen, con cuántos productos los usan: elegir uno de esos evita duplicados como "Asus" y "Asuz".',
        'variantes' => 'Para un producto que viene en varias opciones, como un perfume en 50 ml y 100 ml. Tocá Agregar, escribí qué es (Tamaño) y sus opciones, y poné cuántas hay de cada una. El cliente elige la opción al comprar y se descuenta el stock de esa opción.',

        'especificaciones' => 'Datos sueltos que sólo tiene este producto y no hace falta filtrar: el nombre lo escribís vos. Se muestran en la ficha. Ej: Envase → Retornable, Edición → Navidad. Si es algo que tienen todos los de la categoría (Marca, Sabor), va en Características.',

    ],

    // Textos del bloque de precio (admin.productos.partials.card-precio).
    'precio' => [

        'compra_opcional' => 'Si no llevás el costo, dejalo vacío y cargá directamente el precio de venta.',

        'calculado_en_servidor' => 'Se recalcula al guardar y cada vez que cambie la cotización.',

        'faltan_datos' => 'Completá la moneda y el precio de compra, la moneda de venta y el margen para ver el precio.',

    ],

];
