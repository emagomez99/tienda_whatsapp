<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * productos.precio_consultar: la tienda dice "Consultar precio" sin perder el precio
 * cargado (ver Producto::precioCobrado). Con un valor fijo por defecto, Postgres no
 * reescribe la tabla: es instantáneo también con 30.000 productos.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Si otra consulta tiene la tabla tomada, falla enseguida en vez de frenar la tienda.
        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('ALTER TABLE productos ADD COLUMN IF NOT EXISTS precio_consultar boolean NOT NULL DEFAULT false');
    }

    public function down(): void
    {
        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('ALTER TABLE productos DROP COLUMN IF EXISTS precio_consultar');
    }
};
