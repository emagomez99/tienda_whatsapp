<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Logos de cada medio de pago (Visa, Mastercard, Mercado Pago…): el cliente los
 * reconoce de un vistazo. Una lista, porque "Tarjeta de crédito" acepta varias
 * marcas. Vacía, se sigue mostrando el dibujo (`icono`). Ver MedioDePago::LOGOS.
 *
 * Los que vienen de fábrica arrancan con los logos de siempre; sólo si nadie les
 * puso logos todavía.
 */
return new class extends Migration
{
    private $deFabrica = [
        'Mercado Pago'       => ['mercadopago'],
        'Tarjeta de débito'  => ['visa', 'mastercard', 'maestro'],
        'Tarjeta de crédito' => ['visa', 'mastercard', 'amex'],
    ];

    public function up(): void
    {
        Schema::table('medios_pago', function (Blueprint $table) {
            $table->json('logos')->nullable()->after('icono');
        });

        foreach ($this->deFabrica as $nombre => $logos) {
            DB::table('medios_pago')->where('nombre', $nombre)->whereNull('logos')
                ->update(['logos' => json_encode($logos)]);
        }
    }

    public function down(): void
    {
        Schema::table('medios_pago', function (Blueprint $table) {
            $table->dropColumn('logos');
        });
    }
};
