<?php

namespace Database\Seeders;

use App\Models\Configuracion;
use App\Models\Etiqueta;
use App\Models\Moneda;
use App\Models\Perfil;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TenantDatabaseSeeder extends Seeder
{
    public function run()
    {
        // Crear permisos y perfiles base
        $this->call(PermisoSeeder::class);

        $perfilSuperadmin = Perfil::where('nombre', 'Superadministrador')->first();

        // Usuario administrador del tenant
        User::create([
            'name'      => 'Administrador',
            'email'     => 'tredevs@gmail.com',
            'password'  => Hash::make('Pepe@1234'),
            'is_admin'  => true,
            'activo'    => true,
            'perfil_id' => $perfilSuperadmin ? $perfilSuperadmin->id : null,
        ]);

        // Configuraciones base: completan lo que falte, sin pisar lo que ya se eligió
        // (el modo de las fotos se elige al crear la tienda desde la consola).
        $this->porDefecto('mostrar_precios', 'true', 'Mostrar precios en la tienda');
        $this->porDefecto('mostrar_productos_sin_stock', 'true', 'Mostrar productos sin stock');
        $this->porDefecto('whatsapp_admin', '', 'Número de WhatsApp del administrador');
        $this->porDefecto('nombre_tienda', 'Mi Tienda', 'Nombre de la tienda');
        $this->porDefecto('mostrar_nombre_tienda', 'true', 'Mostrar nombre en el header');
        $this->porDefecto('color_primario', '#0d6efd', 'Color principal de la tienda');
        $this->porDefecto('posicion_menu', 'superior', 'Posición del menú de navegación');
        $this->porDefecto('modo_imagen_producto', 'solo_url', 'Modo de carga de imágenes de productos');

        // Marca: la tiene casi cualquier producto (una gaseosa, unos fideos, un
        // detergente). Arranca pedida en todos los productos, como opcional: la tienda
        // la puede volver obligatoria o borrarla desde Categorías › Todos los productos.
        Etiqueta::firstOrCreate(['nombre' => 'Marca'], [
            'visible_usuarios'   => true,
            'global'             => true,
            'obligatoria_global' => false,
        ]);

        // Monedas. El peso es la base: su cotización es 1 y las demás se miden contra
        // ella. Las otras arrancan también en 1 porque no hay ninguna cotización que
        // inventar que sea menos falsa que otra -- las carga el administrador desde
        // el ABM de monedas, y hasta entonces no interviene en ningún precio.
        Moneda::create([
            'nombre'     => 'Peso Argentino',
            'codigo'     => 'ARS',
            'simbolo'    => '$',
            'activa'     => true,
            'es_base'    => true,
            'es_default' => true,
        ]);
        Moneda::create([
            'nombre'  => 'Dólar Estadounidense',
            'codigo'  => 'USD',
            'simbolo' => 'U$S',
            'activa'  => true,
        ]);
        Moneda::create([
            'nombre'  => 'Euro',
            'codigo'  => 'EUR',
            'simbolo' => '€',
            'activa'  => true,
        ]);
    }

    private function porDefecto($clave, $valor, $descripcion)
    {
        if (!Configuracion::where('clave', $clave)->exists()) {
            Configuracion::establecer($clave, $valor, $descripcion);
        }
    }
}
