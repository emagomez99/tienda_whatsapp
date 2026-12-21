<?php

namespace App\Mail;

use App\Models\Administrador;
use App\Models\Tenant;
use Illuminate\Mail\Mailable;

/** El código para confirmar que se elimina una tienda (ver CodigoParaEliminarTienda). */
class CorreoConCodigoParaEliminar extends Mailable
{
    /** @var Administrador */
    public $admin;

    /** @var Tenant */
    public $tienda;

    /** @var string */
    public $codigo;

    /** @var int */
    public $minutos;

    public function __construct(Administrador $admin, Tenant $tienda, string $codigo, int $minutos)
    {
        $this->admin   = $admin;
        $this->tienda  = $tienda;
        $this->codigo  = $codigo;
        $this->minutos = $minutos;
    }

    public function build()
    {
        return $this->subject('Código para eliminar la tienda ' . $this->tienda->nombre)
            ->view('emails.codigo-eliminar-tienda')
            ->text('emails.codigo-eliminar-tienda-texto');
    }
}
