<?php

namespace App\Support;

/**
 * Los colores de la tienda pública, como variables CSS para layouts/app.
 *
 * La tienda elige tres colores en Configuración › Apariencia:
 *  - marca: botones, precios y detalles (el "color principal" de siempre);
 *  - menú: la barra de arriba y el cajón del celular. Sin elegir, el de marca;
 *  - fondo: detrás de los productos. Sin elegir, blanco;
 *  - tarjetas: productos, carrito, checkout. Sin elegir, blancas (o, con un fondo
 *    oscuro, un tono más claro que él). Su texto se acomoda a su color, no al fondo.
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

    /** @var ColorHex|null */
    private $tarjeta;

    public function __construct(ColorHex $marca, ?ColorHex $menu = null, ?ColorHex $fondo = null, ?ColorHex $tarjeta = null)
    {
        $this->marca = $marca;
        $this->menu = $menu ?: $marca;
        $this->fondo = $fondo;
        $this->tarjeta = $tarjeta;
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

    /** Las tarjetas (productos, carrito, checkout): el color elegido, o la superficie. */
    public function tarjeta(): ColorHex
    {
        return $this->tarjeta ?: $this->superficie();
    }

    /** @return array<string, string> variable CSS => valor */
    public function variables(): array
    {
        return $this->deLaPagina() + $this->deLasTarjetas();
    }

    /**
     * Lo de adentro de las tarjetas. tienda.css redefine con éstos los tokens dentro
     * de .card, así el texto, los chips, los bordes y el precio salen del color de la
     * tarjeta y se leen aunque sea oscura sobre una página clara (o al revés).
     *
     * @return array<string, string>
     */
    private function deLasTarjetas(): array
    {
        $tarjeta = $this->tarjeta();
        $blanco = ColorHex::desde(self::BLANCO);

        if ($tarjeta->esClaro()) {
            $esBlanca = $tarjeta->hex() === self::BLANCO;
            $colores = [
                // Blanca: los mismos tonos de siempre (tienda.css).
                '--tarjeta-suave'       => $esBlanca ? '#f6f7f9' : $tarjeta->mezclaCon(ColorHex::desde(self::NEGRO), .04)->hex(),
                '--tarjeta-borde'       => $esBlanca ? '#e7e9ee' : $tarjeta->mezclaCon(ColorHex::desde(self::NEGRO), .10)->hex(),
                '--tarjeta-texto'       => '#1d2433',
                '--tarjeta-texto-suave' => '#5f6878',
                '--tarjeta-texto-tenue' => '#9aa1ad',
            ];
        } else {
            $colores = [
                '--tarjeta-suave'       => $tarjeta->mezclaCon($blanco, .06)->hex(),
                '--tarjeta-borde'       => $tarjeta->mezclaCon($blanco, .16)->hex(),
                '--tarjeta-texto'       => self::TEXTO_OSCURO,
                '--tarjeta-texto-suave' => self::TEXTO_SUAVE_OSCURO,
                '--tarjeta-texto-tenue' => self::TEXTO_TENUE_OSCURO,
            ];
        }

        return ['--tarjeta-fondo' => $tarjeta->hex()] + $colores + [
            // El precio, con el color de marca legible sobre la tarjeta.
            '--tarjeta-tinta' => $this->marca->legibleSobre($tarjeta)->hex(),
            // Las fotos casi siempre vienen con fondo blanco: sobre una tarjeta de
            // color quedaban como un recuadro suelto. La zona de la foto va blanca de
            // borde a borde y el blanco de la foto se funde con ella.
            '--tarjeta-foto'  => self::BLANCO,
        ];
    }

    /** @return array<string, string> */
    private function deLaPagina(): array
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
            // La galería de la ficha: fotos con fondo blanco, sobre blanco (ver deLasTarjetas).
            '--tienda-foto-fondo'       => self::BLANCO,
        ];
    }
}
