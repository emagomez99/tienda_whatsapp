<?php

namespace Tests\Unit;

use App\Models\Producto;
use App\Support\LineaDeCarrito;
use Tests\TestCase;

/**
 * Un producto que se puede pedir sin stock no tiene tope: si hay 2 y el cliente pide
 * 3, uno se encarga. El cliente (y la tienda, en el WhatsApp) tiene que saberlo.
 */
class AvisoDeEncargueTest extends TestCase
{
    private function linea(int $stock, bool $porEncargue, int $cantidad): LineaDeCarrito
    {
        $producto = new Producto();
        $producto->stock = $stock;
        $producto->por_encargue = $porEncargue;

        return new LineaDeCarrito($producto, null, $cantidad);
    }

    /** @test */
    public function si_pide_mas_de_lo_que_hay_dice_cuantas_salen_ya_y_cuantas_se_encargan()
    {
        $linea = $this->linea(2, true, 3);

        $this->assertSame(1, $linea->porEncargue());
        $this->assertSame('2 en stock · 1 por encargue', $linea->avisoDeEncargue());
    }

    /** @test */
    public function si_alcanza_el_stock_no_dice_nada()
    {
        $this->assertNull($this->linea(2, true, 2)->avisoDeEncargue());
        $this->assertNull($this->linea(5, true, 1)->avisoDeEncargue());
    }

    /** @test */
    public function sin_stock_es_todo_por_encargue()
    {
        $this->assertSame('Por encargue', $this->linea(0, true, 3)->avisoDeEncargue());
        $this->assertSame(3, $this->linea(-1, true, 3)->porEncargue());   // stock negativo cuenta como 0
    }

    /** @test */
    public function un_producto_que_no_se_encarga_nunca_lo_dice()
    {
        $this->assertNull($this->linea(2, false, 3)->avisoDeEncargue());
        $this->assertSame(0, $this->linea(2, false, 3)->porEncargue());
    }
}
