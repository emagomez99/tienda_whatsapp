<?php

namespace App\Listeners;

use App\Http\Controllers\SeoController;
use App\Models\Configuracion;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\DeletingTenant;

/**
 * Al eliminar una tienda, lo que no vive en su base y el DROP SCHEMA no se lleva.
 * Corre antes de borrarla, mientras su base todavía está.
 */
class LimpiarRestosDeLaTienda
{
    public function handle(DeletingTenant $event): void
    {
        $tienda = $event->tenant;

        // Lo que subió: fotos de productos, logo y favicon (disco público), y las
        // planillas de Excel que importó, con los datos de sus productos (disco local).
        Storage::disk('public')->deleteDirectory($tienda->id);
        Storage::disk('local')->deleteDirectory('importaciones/' . $tienda->id);

        $this->olvidarSuCache($tienda);
    }

    /**
     * Sus ajustes y sitemaps guardados en caché (una hora): si se crea otra tienda con
     * el mismo identificador, no tiene que heredar el logo, los colores ni los productos
     * de esta. Sin base (una tienda que no llegó a armarse) no hay nada que olvidar.
     */
    private function olvidarSuCache($tienda): void
    {
        $base = $tienda->database();
        if (!$base->manager()->databaseExists($base->getName())) {
            return;
        }

        $anterior = tenant();
        tenancy()->initialize($tienda);
        try {
            Configuracion::olvidarTodo();
            SeoController::olvidarCache();
        } finally {
            $anterior ? tenancy()->initialize($anterior) : tenancy()->end();
        }
    }
}
