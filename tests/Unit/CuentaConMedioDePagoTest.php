<?php

namespace Tests\Unit;

use App\Support\AjusteDePago;
use App\Support\CuentaConMedioDePago;
use PHPUnit\Framework\TestCase;

/** La cuenta de descuentos y recargos por medio de pago, sin base de datos. */
class CuentaConMedioDePagoTest extends TestCase
{
    private function linea($precio, $cantidad, $moneda = 1, ?AjusteDePago $propio = null): array
    {
        return ['moneda_id' => $moneda, 'precio' => $precio, 'cantidad' => $cantidad, 'ajuste' => $propio];
    }

    /** @test */
    public function un_ajuste_desconocido_vacio_o_negativo_es_ninguno()
    {
        $this->assertTrue(AjusteDePago::de('regalo', 'porcentaje', 10)->esNinguno());
        $this->assertTrue(AjusteDePago::de('descuento', 'porcentaje', 0)->esNinguno());
        $this->assertTrue(AjusteDePago::de('descuento', 'porcentaje', -5)->esNinguno());
        $this->assertTrue(AjusteDePago::de('recargo', 'monto', 'abc')->esNinguno());
        $this->assertTrue(AjusteDePago::desdeArray(null)->esNinguno());
        $this->assertTrue(AjusteDePago::desdeArray([])->esNinguno());
        // Un modo raro se toma como porcentaje.
        $this->assertTrue(AjusteDePago::de('descuento', '???', 10)->esPorcentaje());
    }

    /** @test */
    public function por_unidad_con_porcentaje_y_monto_y_nunca_debajo_de_cero()
    {
        $this->assertSame(-100.0, AjusteDePago::de('descuento', 'porcentaje', 10)->porUnidad(1000));
        $this->assertSame(150.0, AjusteDePago::de('recargo', 'porcentaje', 15)->porUnidad(1000));
        $this->assertSame(-50.0, AjusteDePago::de('descuento', 'monto', 50)->porUnidad(1000));
        // Un descuento más grande que el precio lo deja en cero, no negativo.
        $this->assertSame(-300.0, AjusteDePago::de('descuento', 'monto', 500)->porUnidad(300));
        // Un descuento en porcentaje topea en 100.
        $this->assertSame(-1000.0, AjusteDePago::de('descuento', 'porcentaje', 250)->porUnidad(1000));
        $this->assertSame(0.0, AjusteDePago::de('descuento', 'porcentaje', 10)->porUnidad(0));
        $this->assertSame(900.0, AjusteDePago::de('descuento', 'porcentaje', 10)->aplicarA(1000));
        // Redondeo a centavos.
        $this->assertSame(-33.33, AjusteDePago::de('descuento', 'porcentaje', 10)->porUnidad(333.33));
    }

    /** @test */
    public function los_textos_se_leen_bien()
    {
        $this->assertSame('10% de descuento', AjusteDePago::de('descuento', 'porcentaje', 10)->texto());
        $this->assertSame('12,5% de recargo', AjusteDePago::de('recargo', 'porcentaje', 12.5)->texto());
        $this->assertSame('U$S1.500,00 de descuento', AjusteDePago::de('descuento', 'monto', 1500)->texto('U$S'));
        $this->assertSame('', AjusteDePago::ninguno()->texto());
    }

    /** @test */
    public function el_porcentaje_general_se_aplica_a_cada_linea()
    {
        $cuenta = CuentaConMedioDePago::calcular(
            [$this->linea(1000, 2), $this->linea(500, 1)],
            AjusteDePago::de('descuento', 'porcentaje', 10), 1, [1 => 1.0]
        );

        $this->assertSame([-100.0, -50.0], $cuenta->ajustesUnitarios);
        $this->assertSame(['subtotal' => 2500.0, 'ajuste' => -250.0, 'total' => 2250.0], $cuenta->totales[1]);
        $this->assertFalse($cuenta->fijoAplica);
        $this->assertTrue($cuenta->tieneAjuste());
    }

    /** @test */
    public function el_ajuste_del_producto_manda_sobre_el_general()
    {
        $cuenta = CuentaConMedioDePago::calcular([
            $this->linea(1000, 1),                                              // usa el general: -10%
            $this->linea(1000, 1, 1, AjusteDePago::ninguno()),                  // sin descuento
            $this->linea(1000, 2, 1, AjusteDePago::de('descuento', 'monto', 30)), // -30 por unidad
        ], AjusteDePago::de('descuento', 'porcentaje', 10), 1, []);

        $this->assertSame([-100.0, 0.0, -30.0], $cuenta->ajustesUnitarios);
        $this->assertSame(['subtotal' => 4000.0, 'ajuste' => -160.0, 'total' => 3840.0], $cuenta->totales[1]);
    }

    /** @test */
    public function el_monto_fijo_general_es_uno_por_compra()
    {
        $cuenta = CuentaConMedioDePago::calcular(
            [$this->linea(1000, 3), $this->linea(200, 5)],
            AjusteDePago::de('recargo', 'monto', 500), 1, [1 => 1.0]
        );

        $this->assertSame([0.0, 0.0], $cuenta->ajustesUnitarios);
        $this->assertTrue($cuenta->fijoAplica);
        $this->assertSame(['subtotal' => 4000.0, 'ajuste' => 500.0, 'total' => 4500.0], $cuenta->totales[1]);
    }

    /** @test */
    public function el_monto_fijo_no_aplica_si_todos_los_productos_tienen_su_propio_ajuste()
    {
        $cuenta = CuentaConMedioDePago::calcular(
            [$this->linea(1000, 1, 1, AjusteDePago::ninguno())],
            AjusteDePago::de('descuento', 'monto', 500), 1, []
        );

        $this->assertFalse($cuenta->fijoAplica);
        $this->assertSame(1000.0, $cuenta->totales[1]['total']);
        $this->assertFalse($cuenta->tieneAjuste());
    }

    /** @test */
    public function un_descuento_fijo_nunca_deja_el_total_negativo()
    {
        $cuenta = CuentaConMedioDePago::calcular([$this->linea(300, 1)], AjusteDePago::de('descuento', 'monto', 1000), 1, []);

        $this->assertSame(['subtotal' => 300.0, 'ajuste' => -300.0, 'total' => 0.0], $cuenta->totales[1]);
    }

    /** @test */
    public function el_monto_fijo_va_a_la_moneda_de_la_tienda_o_se_convierte()
    {
        // Pesos (1) y dólares (2, 1 USD = 1000 ARS): el fijo de $500 va a los pesos.
        $cuenta = CuentaConMedioDePago::calcular(
            [$this->linea(10, 1, 2), $this->linea(2000, 1, 1)],
            AjusteDePago::de('descuento', 'monto', 500), 1, [1 => 1.0, 2 => 1000.0]
        );
        $this->assertSame(0.0, $cuenta->totales[2]['ajuste']);
        $this->assertSame(1500.0, $cuenta->totales[1]['total']);

        // Sólo dólares: los $500 se convierten a U$S 0,50.
        $cuenta = CuentaConMedioDePago::calcular(
            [$this->linea(10, 1, 2)],
            AjusteDePago::de('descuento', 'monto', 500), 1, [1 => 1.0, 2 => 1000.0]
        );
        $this->assertSame(['subtotal' => 10.0, 'ajuste' => -0.5, 'total' => 9.5], $cuenta->totales[2]);
    }

    /** @test */
    public function productos_sin_moneda_van_juntos_en_la_moneda_cero()
    {
        $cuenta = CuentaConMedioDePago::calcular(
            [$this->linea(100, 1, null)],
            AjusteDePago::de('recargo', 'porcentaje', 10), null, []
        );

        $this->assertSame(['subtotal' => 100.0, 'ajuste' => 10.0, 'total' => 110.0], $cuenta->totales[0]);
    }

    /** @test */
    public function sin_ajuste_los_totales_son_los_de_siempre()
    {
        $cuenta = CuentaConMedioDePago::calcular([$this->linea(1234.56, 3)], AjusteDePago::ninguno(), 1, []);

        $this->assertSame(['subtotal' => 3703.68, 'ajuste' => 0.0, 'total' => 3703.68], $cuenta->totales[1]);
        $this->assertFalse($cuenta->tieneAjuste());
    }
}
