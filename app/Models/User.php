<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
        'activo',
        'perfil_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_admin'          => 'boolean',
        'activo'            => 'boolean',
    ];

    public function perfil()
    {
        return $this->belongsTo(Perfil::class);
    }

    public function isAdmin()
    {
        return $this->is_admin;
    }

    public function esSuperAdmin()
    {
        $this->loadMissing('perfil');
        return $this->perfil && $this->perfil->es_superadmin;
    }

    // Verifica si el usuario tiene un permiso específico.
    // Si es admin sin perfil asignado, tiene acceso total (compatibilidad hacia atrás).
    /**
     * Si puede entrar al panel: el usuario activo y, si tiene perfil, el perfil
     * activo. Desactivar un perfil deja afuera a todos sus usuarios de una vez (antes
     * el interruptor "Perfil activo" no tenía efecto).
     */
    public function puedeEntrar(): bool
    {
        if (!$this->activo) {
            return false;
        }

        return !$this->perfil_id || ($this->perfil && $this->perfil->activo);
    }

    public function puede($permiso)
    {
        if ($this->is_admin && !$this->perfil_id) {
            return true;
        }

        if (!$this->perfil_id) {
            return false;
        }

        $this->loadMissing('perfil.permisos');

        return $this->perfil->tiene($permiso);
    }

    /** Puede hacer todo: perfil de superadministrador, o administrador sin perfil. */
    public function puedeTodo(): bool
    {
        return $this->esSuperAdmin() || ($this->is_admin && !$this->perfil_id);
    }

    /**
     * Si tiene todo lo que da ese perfil. Nadie reparte ni modifica un perfil que
     * puede más que él: si no, con el permiso de editar usuarios o perfiles
     * alcanzaba para darse los demás.
     */
    public function abarcaPerfil(Perfil $perfil): bool
    {
        if ($this->puedeTodo()) {
            return true;
        }
        if ($perfil->es_superadmin) {
            return false;
        }

        return $perfil->permisos->every(function (Permiso $permiso) {
            return $this->puede($permiso->nombre);
        });
    }

    /**
     * Si puede editar o eliminar a ese usuario: el propio, o uno que no puede más que
     * él (cambiarle la contraseña a otro es poder entrar como ese otro).
     */
    public function abarcaA(User $otro): bool
    {
        if ($this->id === $otro->id || $this->puedeTodo()) {
            return true;
        }
        if ($otro->puedeTodo()) {
            return false;
        }

        return !$otro->perfil || $this->abarcaPerfil($otro->perfil);
    }
}
