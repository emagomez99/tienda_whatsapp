<?php

namespace App\Support;

/**
 * El JSON que las vistas escriben dentro de un <script> (directiva @json).
 *
 * La @json de Laravel 8 parte su argumento por las comas para separar "valor,
 * opciones, profundidad". Si el valor tiene comas propias, como en
 *
 *     @json($etiquetas->map(function ($e) { return ['id' => $e->id, 'nombre' => $e->nombre]; }))
 *
 * toma un pedazo de la expresión como "opciones" y el JSON sale SIN escapar < y >:
 * una característica llamada "</script><script>…" cerraba el bloque y se ejecutaba
 * en el navegador de quien abriera la pantalla. AppServiceProvider reemplaza la
 * directiva por ésta, que recibe la expresión entera (PHP la separa bien) y siempre
 * escapa < > & ' ", aunque quien la use pase otras opciones.
 */
final class JsonSeguro
{
    const ESCAPES = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;

    /**
     * @param mixed $valor
     */
    public static function codificar($valor, int $opciones = 0, int $profundidad = 512): string
    {
        $json = json_encode($valor, $opciones | self::ESCAPES, $profundidad);

        // Un dato que no se puede escribir (texto mal codificado) no tiene que dejar
        // un "var x = ;" que rompa todo el script de la pantalla.
        return $json === false ? 'null' : $json;
    }
}
