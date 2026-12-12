<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un ícono por estado del pedido (⏳ Pendiente, ✔ Confirmado…): se reconoce de un
 * vistazo y el cartelito queda igual que los de pago, que también llevan ícono. Ver
 * PedidoEstado::ICONOS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedido_estados', function (Blueprint $table) {
            $table->string('icono', 40)->default('bi-flag');
        });

        // Los de base, por su etapa (aunque les hayan cambiado el nombre).
        $deBase = ['pendiente' => 'bi-hourglass-split', 'confirmado' => 'bi-check-circle', 'cancelado' => 'bi-x-circle'];
        foreach ($deBase as $etapa => $icono) {
            DB::table('pedido_estados')->where('base', true)->where('etapa', $etapa)->update(['icono' => $icono]);
        }
        // Entregado viene de fábrica: si sigue con su nombre, su ícono.
        DB::table('pedido_estados')->where('base', false)->where('nombre', 'Entregado')->update(['icono' => 'bi-check2-all']);
    }

    public function down(): void
    {
        Schema::table('pedido_estados', function (Blueprint $table) {
            $table->dropColumn('icono');
        });
    }
};
