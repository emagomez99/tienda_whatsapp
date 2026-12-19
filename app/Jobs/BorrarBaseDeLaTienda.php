<?php

namespace App\Jobs;

use Stancl\Tenancy\Jobs\DeleteDatabase;

/**
 * Borra la base (el esquema) de una tienda que se está eliminando, si la tiene.
 *
 * El de stancl hace DROP SCHEMA sin IF EXISTS: una tienda que no llegó a armar su
 * base (la consola la muestra como "Su base no está armada") se borraba igual de
 * la lista, pero la consola terminaba en un error.
 */
class BorrarBaseDeLaTienda extends DeleteDatabase
{
    public function handle()
    {
        $base = $this->tenant->database();

        if ($base->manager()->databaseExists($base->getName())) {
            parent::handle();
        }
    }
}
