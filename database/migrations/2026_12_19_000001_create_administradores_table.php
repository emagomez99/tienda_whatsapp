<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los administradores de la plataforma: entran al panel que maneja todas las
 * tiendas (App\Models\Administrador). Van en la base central, aparte de los
 * usuarios de cada tienda. Se crean con `php artisan plataforma:admin`.
 */
class CreateAdministradoresTable extends Migration
{
    public function up()
    {
        Schema::create('administradores', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamp('ultimo_ingreso_at')->nullable();
            $table->string('ultimo_ingreso_ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('administradores');
    }
}
