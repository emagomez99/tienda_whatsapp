<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medios de pago: cómo puede pagar el cliente (Efectivo, Transferencia, Mercado
 * Pago…), cada uno con un descuento o recargo opcional. Ver App\Models\MedioDePago.
 *
 * - medios_pago: la lista, con el ajuste general de cada uno.
 * - producto_medio_pago: el ajuste de un producto en particular, que manda sobre el
 *   general ("este producto no tiene descuento en efectivo").
 * - pedidos guarda qué medio eligió el cliente y la regla que regía en ese momento:
 *   si después se cambia el descuento, el pedido viejo no se recalcula distinto.
 * - pedido_productos.ajuste_unitario y pedido_totales.ajuste: cuánto se descontó o
 *   recargó. Con 0 por defecto, los pedidos viejos quedan exactamente igual.
 *
 * Los medios se crean apagados: hasta que la tienda no prenda alguno, el checkout es
 * el de siempre (sin elegir cómo pagar).
 */
return new class extends Migration
{
    private $permisos = [
        'medios_pago.ver'       => 'Ver medios de pago',
        'medios_pago.gestionar' => 'Crear, editar y eliminar medios de pago, con sus descuentos y recargos',
    ];

    public function up(): void
    {
        Schema::create('medios_pago', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60);
            $table->string('icono', 40)->default('bi-wallet2');
            $table->text('detalle')->nullable();
            $table->boolean('activo')->default(false);
            $table->string('ajuste', 10)->default('ninguno');
            $table->string('modo', 10)->default('porcentaje');
            $table->decimal('valor', 14, 2)->default(0);
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();

            $table->index(['activo', 'orden']);
        });

        Schema::create('producto_medio_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('medio_pago_id')->constrained('medios_pago')->cascadeOnDelete();
            $table->string('ajuste', 10)->default('ninguno');
            $table->string('modo', 10)->default('porcentaje');
            $table->decimal('valor', 14, 2)->default(0);
            $table->timestamps();

            $table->unique(['producto_id', 'medio_pago_id']);
            $table->index('medio_pago_id');
        });

        Schema::table('pedidos', function (Blueprint $table) {
            $table->foreignId('medio_pago_id')->nullable()->constrained('medios_pago')->nullOnDelete();
            $table->string('medio_pago_nombre', 60)->nullable();
            $table->json('medio_pago_regla')->nullable();
        });

        Schema::table('pedido_productos', function (Blueprint $table) {
            $table->decimal('ajuste_unitario', 14, 2)->default(0);
        });

        Schema::table('pedido_totales', function (Blueprint $table) {
            $table->decimal('ajuste', 14, 2)->default(0);
        });

        $ahora = now();
        $medios = [
            ['Efectivo', 'bi-cash-coin'],
            ['Transferencia bancaria', 'bi-bank'],
            ['Mercado Pago', 'bi-wallet2'],
            ['Tarjeta de débito', 'bi-credit-card-2-front'],
            ['Tarjeta de crédito', 'bi-credit-card'],
        ];
        foreach ($medios as $i => [$nombre, $icono]) {
            DB::table('medios_pago')->insert([
                'nombre' => $nombre, 'icono' => $icono, 'activo' => false,
                'ajuste' => 'ninguno', 'modo' => 'porcentaje', 'valor' => 0,
                'orden' => $i + 1, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }

        // Permisos, como en las demás migraciones de permisos: escritos acá, no leídos
        // del catálogo. Superadministrador y Administrador; el Operador no.
        $ids = [];
        foreach ($this->permisos as $nombre => $descripcion) {
            $ids[] = DB::table('permisos')->where('nombre', $nombre)->value('id')
                ?: DB::table('permisos')->insertGetId([
                    'nombre' => $nombre, 'descripcion' => $descripcion, 'grupo' => 'Medios de pago',
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
        }
        foreach (DB::table('perfiles')->whereIn('nombre', ['Superadministrador', 'Administrador'])->pluck('id') as $perfilId) {
            foreach ($ids as $permisoId) {
                DB::table('perfil_permiso')->updateOrInsert(['perfil_id' => $perfilId, 'permiso_id' => $permisoId], []);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permisos')->whereIn('nombre', array_keys($this->permisos))->pluck('id');
        DB::table('perfil_permiso')->whereIn('permiso_id', $ids)->delete();
        DB::table('permisos')->whereIn('id', $ids)->delete();

        Schema::table('pedido_totales', function (Blueprint $table) {
            $table->dropColumn('ajuste');
        });
        Schema::table('pedido_productos', function (Blueprint $table) {
            $table->dropColumn('ajuste_unitario');
        });
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('medio_pago_id');
            $table->dropColumn(['medio_pago_nombre', 'medio_pago_regla']);
        });
        Schema::dropIfExists('producto_medio_pago');
        Schema::dropIfExists('medios_pago');
    }
};
