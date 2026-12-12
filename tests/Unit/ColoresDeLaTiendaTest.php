<?php

namespace Tests\Unit;

use App\Support\ColoresDeLaTienda;
use App\Support\ColorHex;
use Tests\TestCase;

/** Los tres colores de la tienda (botones, barra del menú y fondo) como variables CSS. */
class ColoresDeLaTiendaTest extends TestCase
{
    private function colores(string $marca, ?string $menu = null, ?string $fondo = null, ?string $tarjeta = null): ColoresDeLaTienda
    {
        return new ColoresDeLaTienda(
            ColorHex::desde($marca),
            $menu ? ColorHex::desde($menu) : null,
            $fondo ? ColorHex::desde($fondo) : null,
            $tarjeta ? ColorHex::desde($tarjeta) : null
        );
    }

    /** @test */
    public function sin_color_de_tarjeta_son_blancas_con_los_tonos_de_siempre()
    {
        $v = $this->colores('#0d6efd')->variables();

        $this->assertSame('#ffffff', $v['--tarjeta-fondo']);
        $this->assertSame('#e7e9ee', $v['--tarjeta-borde']);
        $this->assertSame('#1d2433', $v['--tarjeta-texto']);
    }

    /** @test */
    public function una_tarjeta_oscura_sobre_una_pagina_clara_tiene_su_propio_texto()
    {
        $v = $this->colores('#c9a24a', '#000000', '#e6e6fa', '#111111')->variables();

        // La página sigue clara (texto oscuro de siempre); adentro de la tarjeta, texto claro.
        $this->assertArrayNotHasKey('--tienda-texto', $v);
        $this->assertSame('#111111', $v['--tarjeta-fondo']);
        $this->assertSame(ColoresDeLaTienda::TEXTO_OSCURO, $v['--tarjeta-texto']);
        $this->assertGreaterThanOrEqual(4.5, ColorHex::desde($v['--tarjeta-texto'])->contrasteCon(ColorHex::desde('#111111')));
        // El precio dorado se lee sobre la tarjeta negra.
        $this->assertGreaterThanOrEqual(3.0, ColorHex::desde($v['--tarjeta-tinta'])->contrasteCon(ColorHex::desde('#111111')));
    }

    /** @test */
    public function una_tarjeta_clara_de_color_tiene_texto_oscuro_y_bordes_de_su_tono()
    {
        $v = $this->colores('#0d6efd', null, null, '#fdf6e3')->variables();

        $this->assertSame('#1d2433', $v['--tarjeta-texto']);
        $this->assertNotSame('#e7e9ee', $v['--tarjeta-borde']);
        $this->assertSame('#ffffff', $v['--tarjeta-foto']);
    }

    /** @test */
    public function sin_elegir_barra_ni_fondo_queda_como_siempre()
    {
        $v = $this->colores('#0d6efd')->variables();

        $this->assertSame('#0d6efd', $v['--color-menu']);
        $this->assertArrayNotHasKey('--tienda-fondo', $v);
        $this->assertArrayNotHasKey('--tienda-texto', $v);
        $this->assertFalse($this->colores('#0d6efd')->fondoOscuro());
    }

    /** @test */
    public function un_fondo_claro_cambia_solo_el_fondo_y_las_tarjetas_siguen_blancas()
    {
        $v = $this->colores('#0d6efd', null, '#f3ece2')->variables();

        $this->assertSame('#f3ece2', $v['--tienda-fondo']);
        $this->assertArrayNotHasKey('--tienda-superficie', $v);
        $this->assertArrayNotHasKey('--tienda-texto', $v);
    }

    /** @test */
    public function un_fondo_oscuro_arma_un_tema_oscuro_que_se_lee()
    {
        $colores = $this->colores('#c9a24a', '#000000', '#000000');
        $v = $colores->variables();

        $this->assertTrue($colores->fondoOscuro());
        $this->assertSame('#000000', $v['--tienda-fondo']);
        $this->assertSame('#000000', $v['--color-menu']);
        $this->assertSame('#ffffff', $v['--color-menu-texto']);
        $this->assertSame(ColoresDeLaTienda::TEXTO_OSCURO, $v['--tienda-texto']);
        // Las fotos (casi siempre con fondo blanco) van sobre blanco, no sobre la tarjeta oscura.
        $this->assertSame('#ffffff', $v['--tienda-foto-fondo']);

        // Las tarjetas, un poco más claras que el fondo; el texto claro se lee encima.
        $superficie = ColorHex::desde($v['--tienda-superficie']);
        $this->assertNotSame('#000000', $superficie->hex());
        $this->assertGreaterThanOrEqual(4.5, ColorHex::desde($v['--tienda-texto'])->contrasteCon($superficie));
    }

    /** @test */
    public function sobre_un_fondo_oscuro_la_marca_como_texto_se_aclara_si_no_se_lee()
    {
        // Azul marino de marca en una tienda negra: el precio no se vería; pasa a uno más claro.
        $v = $this->colores('#0a1f44', '#000000', '#000000')->variables();
        $tinta = ColorHex::desde($v['--color-primary-tinta']);

        $this->assertNotSame('#0a1f44', $tinta->hex());
        $this->assertGreaterThanOrEqual(3.0, $tinta->contrasteCon(ColorHex::desde($v['--tienda-superficie'])));

        // El dorado ya se lee sobre negro: queda igual.
        $this->assertSame('#c9a24a', $this->colores('#c9a24a', null, '#000000')->variables()['--color-primary-tinta']);
    }

    /** @test */
    public function mezclar_colores()
    {
        $this->assertSame('#808080', ColorHex::desde('#000000')->mezclaCon(ColorHex::desde('#ffffff'), .5)->hex());
        $this->assertSame('#000000', ColorHex::desde('#000000')->mezclaCon(ColorHex::desde('#ffffff'), 0)->hex());
    }
}
