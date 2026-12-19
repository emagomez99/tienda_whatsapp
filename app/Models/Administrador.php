<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Quien administra la plataforma: entra al panel de todas las tiendas (guard
 * "plataforma"). No es un usuario de ninguna tienda: vive en la base central, y
 * CentralConnection lo mantiene ahí aunque haya una tienda inicializada.
 */
class Administrador extends Authenticatable
{
    use CentralConnection;

    protected $table = 'administradores';

    protected $fillable = ['nombre', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['ultimo_ingreso_at' => 'datetime'];

    /** El correo, sin mayúsculas ni espacios: así se lo encuentra como sea que lo escriban. */
    public function setEmailAttribute($valor): void
    {
        $this->attributes['email'] = mb_strtolower(trim((string) $valor), 'UTF-8');
    }
}
