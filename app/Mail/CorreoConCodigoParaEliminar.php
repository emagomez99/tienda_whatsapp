<?php

namespace App\Mail;

use App\Models\Administrador;
use App\Models\Tenant;

/** El código para confirmar que se elimina una tienda. */
class CorreoConCodigoParaEliminar extends CorreoConCodigo
{
    /** @var Tenant */
    public $tienda;

    public function __construct(Administrador $admin, Tenant $tienda, string $codigo, int $minutos)
    {
        parent::__construct($admin, $codigo, $minutos);
        $this->tienda = $tienda;
    }

    protected function asunto(): string
    {
        return 'Código para eliminar la tienda ' . $this->tienda->nombre;
    }

    protected function pedido(): string
    {
        return 'Pediste eliminar la tienda ' . $this->tienda->nombre . ' (' . $this->tienda->id . ') desde la consola de ' . $this->plataforma() . '.';
    }

    protected function detalle(): string
    {
        return 'Eliminar la tienda borra toda su base (productos, pedidos, usuarios, fotos) y no se puede deshacer.';
    }

    protected function siNoFuisteVos(): string
    {
        return 'Alguien entró a la consola con tu usuario. No le pases este código a nadie y cambiá tu contraseña.';
    }
}
