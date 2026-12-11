<?php

namespace Tests\Unit;

use App\Support\JsonSeguro;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * @json dentro de un <script>: siempre escapado, tenga o no comas la expresión.
 * Ver App\Support\JsonSeguro (por qué la directiva de Laravel 8 no alcanza).
 */
class JsonSeguroTest extends TestCase
{
    const MALICIOSO = '</script><script>alert(1)</script>';

    /** @test */
    public function escapa_lo_que_podria_cerrar_el_script_o_un_atributo()
    {
        $json = JsonSeguro::codificar(['nombre' => self::MALICIOSO . ' & "comillas" \'simples\'']);

        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('>', $json);
        $this->assertStringNotContainsString('&', $json);
        $this->assertStringNotContainsString("'", $json);
        // Y sigue siendo el mismo dato.
        $this->assertSame(self::MALICIOSO . ' & "comillas" \'simples\'', json_decode($json, true)['nombre']);
    }

    /** @test */
    public function otras_opciones_se_suman_pero_no_quitan_el_escape()
    {
        $json = JsonSeguro::codificar(['a' => '<b>'], JSON_PRETTY_PRINT);

        $this->assertStringContainsString("\n", $json);
        $this->assertStringNotContainsString('<b>', $json);
    }

    /** @test */
    public function un_dato_que_no_se_puede_escribir_no_rompe_el_script()
    {
        $this->assertSame('null', JsonSeguro::codificar("\xB1\x31"));
    }

    /**
     * El caso que fallaba: una expresión con comas adentro (un closure que arma un
     * arreglo). Con una coma Laravel la tomaba como "opciones"; con dos, como
     * "opciones y profundidad". En los dos casos el JSON salía sin escapar.
     *
     * @test
     */
    public function la_directiva_escapa_aunque_la_expresion_tenga_comas()
    {
        $filas = collect([(object) ['id' => 1, 'nombre' => self::MALICIOSO, 'visible' => true]]);

        $plantillas = [
            'sin comas'  => '@json($filas)',
            'una coma'   => '@json($filas->map(function ($f) { return [\'id\' => $f->id, \'nombre\' => $f->nombre]; })->values())',
            'dos comas'  => '@json($filas->map(function ($f) { return [\'id\' => $f->id, \'nombre\' => $f->nombre, \'visible\' => $f->visible]; })->values())',
            'con opción' => '@json($filas, JSON_PRETTY_PRINT)',
        ];

        foreach ($plantillas as $caso => $plantilla) {
            $compilada = Blade::compileString($plantilla);
            $this->assertStringContainsString('JsonSeguro::codificar(', $compilada, $caso);

            ob_start();
            eval('?>' . $compilada);
            $salida = ob_get_clean();

            $this->assertStringNotContainsString('</script>', $salida, "Con {$caso} el JSON salió sin escapar.");
            $this->assertSame(self::MALICIOSO, json_decode($salida, true)[0]['nombre'], $caso);
        }
    }
}
