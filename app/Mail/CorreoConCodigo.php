<?php

namespace App\Mail;

use App\Models\Administrador;
use Illuminate\Mail\Mailable;

/**
 * Un código de la consola (ver App\Services\CodigoPorCorreo): el mismo correo para
 * cada uso, con lo que cambia (asunto, qué se pidió, qué hacer si no fue él).
 */
abstract class CorreoConCodigo extends Mailable
{
    /** @var Administrador */
    public $admin;

    /** @var string */
    public $codigo;

    /** @var int */
    public $minutos;

    public function __construct(Administrador $admin, string $codigo, int $minutos)
    {
        $this->admin   = $admin;
        $this->codigo  = $codigo;
        $this->minutos = $minutos;
    }

    abstract protected function asunto(): string;

    /** Qué se pidió: "Pediste entrar a la consola de TiendaWA…". */
    abstract protected function pedido(): string;

    /** Qué conviene saber además del vencimiento (puede no haber nada). */
    protected function detalle(): string
    {
        return '';
    }

    /** Qué hacer si no lo pidió él. */
    abstract protected function siNoFuisteVos(): string;

    public function build()
    {
        $datos = [
            'nombre'        => $this->admin->nombre,
            'pedido'        => $this->pedido(),
            'detalle'       => $this->detalle(),
            'siNoFuisteVos' => $this->siNoFuisteVos(),
        ];

        return $this->subject($this->asunto())
            ->view('emails.codigo', $datos)
            ->text('emails.codigo-texto', $datos);
    }

    protected function plataforma(): string
    {
        return (string) config('plataforma.nombre');
    }
}
