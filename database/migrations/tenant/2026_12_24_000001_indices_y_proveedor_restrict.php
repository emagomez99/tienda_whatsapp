<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Índices que faltaban (auditoría de la base, medidos en oleomc con 30.917 productos)
 * y una red para no perder productos.
 *
 * - producto_imagenes (producto_id, orden, id): las fotos se leen por producto en cada
 *   grilla y en cada ficha, y la tabla sólo tenía la clave primaria.
 * - productos (lower(trim(descripcion))): Producto::tieneDescripcionRepetida corre en
 *   cada ficha sin título para Google y recorría la tabla entera (~50 ms).
 * - productos (proveedor_id), productos (moneda_id): el filtro y el conteo por
 *   proveedor, y Moneda::usos.
 * - producto_etiqueta (etiqueta_id, producto_id): cuántos productos usa cada
 *   característica. El unique empieza por producto_id y no sirve para eso.
 *
 * productos.proveedor_id pasa de CASCADE a RESTRICT: borrar un proveedor se llevaba
 * todos sus productos (30.902 en oleomc). ProveedorController::destroy avisa antes con
 * un mensaje; esto es la red por si algo lo borra por otro lado.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Si otra consulta tiene la tabla tomada, falla enseguida en vez de dejar
        // esperando a toda la tienda. LOCAL: vale sólo para esta migración.
        DB::statement("SET LOCAL lock_timeout = '5s'");

        DB::statement('CREATE INDEX IF NOT EXISTS producto_imagenes_producto_id_orden_index ON producto_imagenes (producto_id, orden, id)');
        DB::statement('CREATE INDEX IF NOT EXISTS productos_descripcion_normalizada_index ON productos (lower(trim(descripcion)))');
        DB::statement('CREATE INDEX IF NOT EXISTS productos_proveedor_id_index ON productos (proveedor_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS productos_moneda_id_index ON productos (moneda_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS producto_etiqueta_etiqueta_id_producto_id_index ON producto_etiqueta (etiqueta_id, producto_id)');

        $this->proveedorAlBorrar('RESTRICT');

        // Un índice sobre una expresión no tiene estadísticas hasta el próximo ANALYZE.
        DB::statement('ANALYZE productos');
    }

    public function down(): void
    {
        DB::statement("SET LOCAL lock_timeout = '5s'");

        $this->proveedorAlBorrar('CASCADE');

        DB::statement('DROP INDEX IF EXISTS producto_etiqueta_etiqueta_id_producto_id_index');
        DB::statement('DROP INDEX IF EXISTS productos_moneda_id_index');
        DB::statement('DROP INDEX IF EXISTS productos_proveedor_id_index');
        DB::statement('DROP INDEX IF EXISTS productos_descripcion_normalizada_index');
        DB::statement('DROP INDEX IF EXISTS producto_imagenes_producto_id_orden_index');
    }

    private function proveedorAlBorrar(string $accion): void
    {
        DB::statement('ALTER TABLE productos DROP CONSTRAINT IF EXISTS productos_proveedor_id_foreign');
        DB::statement("ALTER TABLE productos ADD CONSTRAINT productos_proveedor_id_foreign
                       FOREIGN KEY (proveedor_id) REFERENCES proveedores (id) ON DELETE {$accion}");
    }
};
