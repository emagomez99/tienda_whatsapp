<?php

namespace App\Mail;

use App\Models\Administrador;

/** El código para terminar de entrar a la consola, después de la contraseña. */
class CorreoConCodigoParaIngresar extends CorreoConCodigo
{
    /** @var string desde dónde se escribió la contraseña */
    public $ip;

    public function __construct(Administrador $admin, string $codigo, int $minutos, string $ip)
    {
        parent::__construct($admin, $codigo, $minutos);
        $this->ip = $ip;
    }

    protected function asunto(): string
    {
        return 'Código para entrar a la consola de ' . $this->plataforma();
    }

    protected function pedido(): string
    {
        return 'Pediste entrar a la consola de ' . $this->plataforma() . ' desde la conexión ' . $this->ip . '.';
    }

    protected function siNoFuisteVos(): string
    {
        return 'Alguien sabe tu contraseña de la consola. No le pases este código a nadie y cambiá tu contraseña cuanto antes.';
    }
}
