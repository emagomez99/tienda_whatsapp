<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        // La importación de planillas sube el límite a 5 minutos (set_time_limit(300)),
        // pensado para un pedido web. En los tests ese límite queda para todo el
        // proceso de PHPUnit y la suite entera tarda más: se cortaba a la mitad con
        // "Maximum execution time exceeded". Cada test arranca sin límite, como la consola.
        set_time_limit(0);

        parent::setUp();
    }
}
