<?php

namespace App\Support;

use Illuminate\Validation\Validator;

/**
 * El validador de siempre, con los mensajes empezando en mayúscula.
 *
 * Muchos mensajes de resources/lang/es/validation.php arrancan con el nombre del
 * campo (":attribute no puede tener más de :max letras."), y los campos se llaman
 * "el nombre", "el precio": salía "el nombre no puede…", en minúscula, al lado de
 * otros que sí empiezan bien ("Falta completar el nombre."). Se arregla acá, una
 * vez, y no mensaje por mensaje.
 */
class ValidadorDelPanel extends Validator
{
    public function makeReplacements($message, $attribute, $rule, $parameters)
    {
        $mensaje = parent::makeReplacements($message, $attribute, $rule, $parameters);

        return mb_strtoupper(mb_substr($mensaje, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($mensaje, 1, null, 'UTF-8');
    }
}
