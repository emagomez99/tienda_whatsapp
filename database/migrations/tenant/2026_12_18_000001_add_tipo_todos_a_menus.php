<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menús de tipo "Todos los productos": el catálogo completo, sin filtro (ver
 * Menu::TIPO_TODOS). La columna es un enum de Laravel: en PostgreSQL, un CHECK con la
 * lista de valores, como en 2026_10_08_000003 (categoría).
 */
return new class extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE menus DROP CONSTRAINT IF EXISTS menus_tipo_enlace_check');
        DB::statement("ALTER TABLE menus ADD CONSTRAINT menus_tipo_enlace_check CHECK (tipo_enlace IN ('ninguno', 'proveedor', 'etiqueta', 'especificacion', 'categoria', 'todos'))");
    }

    public function down()
    {
        // Sin el tipo, un menú "todos" pasa a sólo agrupar (no muestra productos).
        DB::table('menus')->where('tipo_enlace', 'todos')->update(['tipo_enlace' => 'ninguno', 'enlace_id' => null, 'enlace_valor' => null]);
        DB::statement('ALTER TABLE menus DROP CONSTRAINT IF EXISTS menus_tipo_enlace_check');
        DB::statement("ALTER TABLE menus ADD CONSTRAINT menus_tipo_enlace_check CHECK (tipo_enlace IN ('ninguno', 'proveedor', 'etiqueta', 'especificacion', 'categoria'))");
    }
};
