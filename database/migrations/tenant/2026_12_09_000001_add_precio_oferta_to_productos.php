<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Precio con descuento (oferta): opcional. Si está cargado y es menor que el precio
 * de venta, la tienda cobra éste y muestra el otro tachado. Vacío, todo sigue como
 * antes: `precio` no cambia de significado (sigue siendo el precio de lista, el que
 * recalcula el margen), así que nada de lo que ya lo lee se rompe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->decimal('precio_oferta', 14, 2)->nullable()->after('precio');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn('precio_oferta');
        });
    }
};
