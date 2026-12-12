<?php

namespace Tests\Unit;

use App\Support\LogoEnModoOscuro;
use Tests\TestCase;

/**
 * En el panel con modo oscuro, un logo oscuro lleva base blanca (si no, desaparece)
 * y uno claro o dorado va directo (la base le queda como una calcomanía).
 */
class LogoEnModoOscuroTest extends TestCase
{
    /** @var string[] */
    private $archivos = [];

    protected function tearDown(): void
    {
        foreach ($this->archivos as $archivo) {
            @unlink($archivo);
        }

        parent::tearDown();
    }

    /**
     * Lienzo de 200x200 con círculos de colores: [diámetro, [r, g, b]] del más grande
     * al más chico, todos centrados. Sin $transparente, el fondo es blanco.
     */
    private function logo(array $circulos, bool $transparente = true): string
    {
        $imagen = imagecreatetruecolor(200, 200);
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);
        imagefill($imagen, 0, 0, $transparente
            ? imagecolorallocatealpha($imagen, 0, 0, 0, 127)
            : imagecolorallocate($imagen, 255, 255, 255));
        foreach ($circulos as [$diametro, $rgb]) {
            imagefilledellipse($imagen, 100, 100, $diametro, $diametro, imagecolorallocate($imagen, ...$rgb));
        }

        $ruta = tempnam(sys_get_temp_dir(), 'logo') . '.png';
        imagepng($imagen, $ruta);
        imagedestroy($imagen);

        return $this->archivos[] = $ruta;
    }

    /** @test */
    public function un_logo_negro_o_azul_marino_lleva_base()
    {
        $this->assertTrue(LogoEnModoOscuro::necesitaFondoClaro($this->logo([[160, [0, 0, 0]]])));
        $this->assertTrue(LogoEnModoOscuro::necesitaFondoClaro($this->logo([[160, [13, 35, 64]]])));
    }

    /** @test */
    public function un_logo_dorado_va_directo_aunque_tenga_detalles_oscuros()
    {
        $this->assertFalse(LogoEnModoOscuro::necesitaFondoClaro($this->logo([[160, [201, 162, 74]], [50, [70, 45, 15]]])));
    }

    /** @test */
    public function si_buena_parte_es_oscura_lleva_base()
    {
        // Mitad dorado, mitad negro (aprox.): lo negro desaparecería.
        $this->assertTrue(LogoEnModoOscuro::necesitaFondoClaro($this->logo([[160, [201, 162, 74]], [115, [0, 0, 0]]])));
    }

    /** @test */
    public function sin_transparencia_o_ilegible_lleva_base_como_antes()
    {
        $this->assertTrue(LogoEnModoOscuro::necesitaFondoClaro($this->logo([[160, [201, 162, 74]]], false)));
        $this->assertTrue(LogoEnModoOscuro::necesitaFondoClaro(sys_get_temp_dir() . '/no-existe-' . uniqid() . '.png'));
    }
}
