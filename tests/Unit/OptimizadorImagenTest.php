<?php

namespace Tests\Unit;

use App\Support\OptimizadorImagen;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Las fotos que se suben desde el panel se guardan como WebP livianas de hasta
 * 1600 px de ancho, salvo que no convenga: ahí queda la original tal cual.
 */
class OptimizadorImagenTest extends TestCase
{
    /** @var string[] */
    private $archivos = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('El GD de este PHP no tiene WebP.');
        }

        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        foreach ($this->archivos as $archivo) {
            @unlink($archivo);
        }

        parent::tearDown();
    }

    /** Una foto con degradé, que pesa como una foto de verdad. */
    private function foto($ancho, $alto)
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        for ($x = 0; $x < $ancho; $x += 4) {
            imagefilledrectangle($imagen, $x, 0, $x + 3, $alto - 1, imagecolorallocate($imagen, $x % 256, 120, 255 - $x % 256));
        }

        return $imagen;
    }

    private function subida($imagen, $extension, callable $guardar, $nombre = 'foto')
    {
        $ruta = $this->archivos[] = tempnam(sys_get_temp_dir(), 'foto') . '.' . $extension;
        $guardar($imagen, $ruta);
        imagedestroy($imagen);

        return new UploadedFile($ruta, $nombre . '.' . $extension, null, null, true);
    }

    private function tamanio($ruta)
    {
        $info = getimagesize(Storage::disk('public')->path($ruta));

        return [$info[0], $info[1]];
    }

    public function test_una_foto_grande_queda_en_webp_de_1600_de_ancho_y_mas_liviana()
    {
        $archivo = $this->subida($this->foto(3200, 2400), 'jpg', function ($i, $r) { imagejpeg($i, $r, 95); });

        $ruta = OptimizadorImagen::guardarSubida($archivo, 'tienda/productos', 'abc', 1600);

        $this->assertSame('tienda/productos/abc.webp', $ruta);
        $this->assertSame([1600, 1200], $this->tamanio($ruta));
        $this->assertLessThan($archivo->getSize(), Storage::disk('public')->size($ruta));
    }

    public function test_nunca_agranda_una_foto_chica()
    {
        $archivo = $this->subida($this->foto(800, 600), 'jpg', function ($i, $r) { imagejpeg($i, $r, 95); });

        $ruta = OptimizadorImagen::guardarSubida($archivo, 'tienda/productos', 'abc', 1600);

        $this->assertSame([800, 600], $this->tamanio($ruta));
    }

    public function test_un_png_con_fondo_transparente_lo_conserva()
    {
        $imagen = imagecreatetruecolor(2000, 2000);
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);
        imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 0, 0, 0, 127));
        imagefilledrectangle($imagen, 500, 500, 1500, 1500, imagecolorallocate($imagen, 200, 30, 90));
        $archivo = $this->subida($imagen, 'png', function ($i, $r) { imagepng($i, $r); });

        $ruta = OptimizadorImagen::guardarSubida($archivo, 'tienda/productos', 'abc', 1600);

        $this->assertStringEndsWith('.webp', $ruta);
        $webp = imagecreatefromwebp(Storage::disk('public')->path($ruta));
        $this->assertSame(127, (imagecolorat($webp, 0, 0) >> 24) & 0x7F, 'la esquina sigue transparente');
        $this->assertSame(0, (imagecolorat($webp, 800, 800) >> 24) & 0x7F, 'el centro sigue opaco');
        imagedestroy($webp);
    }

    /** Los celulares guardan la foto acostada y anotan en el EXIF que hay que girarla. */
    public function test_endereza_la_foto_segun_la_rotacion_del_celular()
    {
        $archivo = $this->subida($this->foto(300, 100), 'jpg', function ($i, $r) {
            imagejpeg($i, $r, 95);
            file_put_contents($r, $this->conOrientacion(file_get_contents($r), 6));   // 6 = girar 90° a la derecha
        });

        $ruta = OptimizadorImagen::guardarSubida($archivo, 'tienda/productos', 'abc', 1600);

        $this->assertSame([100, 300], $this->tamanio($ruta));
    }

    public function test_si_la_webp_pesa_mas_queda_la_original()
    {
        // Ruido guardado en JPEG de calidad mínima: recomprimido en WebP calidad 80 crece.
        mt_srand(7);
        $imagen = imagecreatetruecolor(400, 400);
        for ($x = 0; $x < 400; $x++) {
            for ($y = 0; $y < 400; $y++) {
                imagesetpixel($imagen, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        $archivo = $this->subida($imagen, 'jpg', function ($i, $r) { imagejpeg($i, $r, 5); });

        $ruta = OptimizadorImagen::guardarSubida($archivo, 'tienda/productos', 'abc', 1600);

        $this->assertSame('tienda/productos/abc.jpg', $ruta);
        $this->assertSame($archivo->getSize(), Storage::disk('public')->size($ruta));
        Storage::disk('public')->assertMissing('tienda/productos/abc.webp');
    }

    public function test_un_gif_queda_tal_cual_para_no_perder_la_animacion()
    {
        $archivo = $this->subida($this->foto(2000, 1000), 'gif', function ($i, $r) { imagegif($i, $r); });

        $ruta = OptimizadorImagen::guardarSubida($archivo, 'tienda/productos', 'abc', 1600);

        $this->assertSame('tienda/productos/abc.gif', $ruta);
        $this->assertSame([2000, 1000], $this->tamanio($ruta));
    }

    /** Agrega al JPEG un bloque EXIF mínimo con la orientación dada. */
    private function conOrientacion($jpeg, $orientacion)
    {
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"          // big endian, el primer IFD empieza en el byte 8
              . "\x00\x01"                             // una sola entrada
              . "\x01\x12\x00\x03\x00\x00\x00\x01"     // Orientation, SHORT, 1 valor
              . pack('n', $orientacion) . "\x00\x00"
              . "\x00\x00\x00\x00";                    // no hay otro IFD
        $app1 = "Exif\x00\x00" . $tiff;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }
}
