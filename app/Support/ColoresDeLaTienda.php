<?php

namespace App\Support;

/**
 * Los colores de la tienda pública, como variables CSS para layouts/app.
 *
 * La tienda elige tres colores en Configuración › Apariencia:
 *  - marca: botones, precios y detalles (el "color principal" de siempre);
 *  - menú: la barra de arriba y el cajón del celular. Sin elegir, el de marca;
 *  - fondo: detrás de los productos. Sin elegir, blanco.
 *
 * Con un fondo claro (crema, gris perla) cambia sólo el fondo: las tarjetas siguen
 * blancas encima. Con uno oscuro (negro, azul noche) se arma un tema oscuro con ese
 * color: tarjetas, bordes y textos salen de él, para que todo se lea; y la marca,
 * usada como texto (precios, links), se aclara si no se leería.
 *
 * public/css/tienda.css define todos los tokens con sus valores de siempre; esto
 * sólo pisa los que dependen de la tienda.
 */
class ColoresDeLaTienda
{
    const BLANCO = '#ffffff';
    const NEGRO = '#000000';

    // Textos del tema oscuro: claros, con la misma jerarquía que los del claro.
    const TEXTO_OSCURO = '#f2f4f7';
    const TEXTO_SUAVE_OSCURO = '#b8bfcb';
    const TEXTO_TENUE_OSCURO = '#8b93a1';

    /** @var ColorHex */
    private $marca;

    /** @var ColorHex */
    private $menu;

    /** @var ColorHex|null */
    private $fondo;

    public function __construct(ColorHex $marca, ?ColorHex $menu = null, ?ColorHex $fondo = null)
    {
        $this->marca = $marca;
        $this->menu = $menu ?: $marca;
        $this->fondo = $fondo;
    }

    public function menu(): ColorHex
    {
        return $this->menu;
    }

    /** Si el fondo elegido es oscuro: la tienda va con el tema oscuro de Bootstrap. */
    public function fondoOscuro(): bool
    {
        return $this->fondo !== null && !$this->fondo->esClaro();
    }

    /** Donde van las tarjetas: blanco, o con un fondo oscuro, un poco más claro que él. */
    public function superficie(): ColorHex
    {
        return $this->fondoOscuro()
            ? $this->fondo->mezclaCon(ColorHex::desde(self::BLANCO), .08)
            : ColorHex::desde(self::BLANCO);
    }

    /** @return array<string, string> variable CSS => valor */
    public function variables(): array
    {
        $textoMarca = $this->marca->textoLegible();
        $textoMenu = $this->menu->textoLegible();

        $variables = [
            '--color-primary'           => $this->marca->hex(),
            '--color-primary-rgb'       => $this->marca->rgb(),
            '--color-primary-texto'     => $textoMarca->hex(),
            '--color-primary-texto-rgb' => $textoMarca->rgb(),
            // La marca como texto (precios, links) sobre las tarjetas.
            '--color-primary-tinta'     => $this->marca->legibleSobre($this->superficie())->hex(),
            '--color-menu'              => $this->menu->hex(),
            '--color-menu-texto'        => $textoMenu->hex(),
            '--color-menu-texto-rgb'    => $textoMenu->rgb(),
        ];

        if ($this->fondo === null) {
            return $variables;
        }

        $variables['--tienda-fondo'] = $this->fondo->hex();

        if (!$this->fondoOscuro()) {
            // Las tarjetas siguen blancas; el pie y los fondos suaves, un tono del fondo.
            $variables['--tienda-superficie-suave'] = $this->fondo->mezclaCon(ColorHex::desde(self::NEGRO), .03)->hex();
            return $variables;
        }

        $blanco = ColorHex::desde(self::BLANCO);

        return $variables + [
            '--tienda-superficie'       => $this->superficie()->hex(),
            '--tienda-superficie-suave' => $this->fondo->mezclaCon($blanco, .04)->hex(),
            '--tienda-borde'            => $this->fondo->mezclaCon($blanco, .16)->hex(),
            '--tienda-borde-fuerte'     => $this->fondo->mezclaCon($blanco, .26)->hex(),
            '--tienda-texto'            => self::TEXTO_OSCURO,
            '--tienda-texto-suave'      => self::TEXTO_SUAVE_OSCURO,
            '--tienda-texto-tenue'      => self::TEXTO_TENUE_OSCURO,
            // Las fotos de producto casi siempre vienen con fondo blanco: sobre la
            // tarjeta oscura quedaban como un recuadro suelto. La zona de la foto va
            // blanca de borde a borde y el blanco de la foto se funde con ella.
            '--tienda-foto-fondo'       => self::BLANCO,
        ];
    }
}
