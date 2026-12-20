<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Por dónde va una exportación a Excel, para mostrar la barra de avance mientras se
 * arma la planilla (con miles de productos tarda: los 30.000 de oleomc, unos 20 segundos).
 *
 * Un pedido arma la planilla y lo va anotando; la pantalla pregunta por otro pedido
 * cada segundo. Se encuentran por un código que inventa la pantalla. Queda unos
 * minutos en la caché de la tienda (la caché es una sola para todas: la clave lleva
 * la tienda, como en Configuracion) y se borra al terminar.
 */
class AvanceDeExportacion
{
    /** De sobra para la planilla más grande; si algo se corta, se borra solo. */
    const MINUTOS = 15;

    /** @var string */
    private $codigo;

    /** @var int productos ya escritos */
    private $hechos;

    /** @var int|null cuántos van en total; null mientras no empezó */
    private $total;

    private function __construct(string $codigo, int $hechos, ?int $total)
    {
        $this->codigo = $codigo;
        $this->hechos = $hechos;
        $this->total = $total;
    }

    /**
     * El avance de ese código, como está anotado. null si el código no sirve: lo manda
     * el navegador, y es parte de una clave de la caché.
     */
    public static function delCodigo($codigo): ?self
    {
        if (!is_string($codigo) || !preg_match('/^[A-Za-z0-9]{16,64}$/', $codigo)) {
            return null;
        }

        $anotado = Cache::get(self::clave($codigo));

        return new self(
            $codigo,
            (int) ($anotado['hechos'] ?? 0),
            isset($anotado['total']) ? (int) $anotado['total'] : null
        );
    }

    /** Arranca: todavía ninguno de $total. */
    public function empezar(int $total): void
    {
        $this->total = $total;
        $this->hechos = 0;
        $this->anotar();
    }

    public function avanzar(int $hechos): void
    {
        $this->hechos = $this->total === null ? $hechos : min($hechos, $this->total);
        $this->anotar();
    }

    /** La planilla ya está: no hay más que contar. */
    public function terminar(): void
    {
        Cache::forget(self::clave($this->codigo));
    }

    public function hechos(): int
    {
        return $this->hechos;
    }

    public function total(): ?int
    {
        return $this->total;
    }

    /** Lo que lee la pantalla para pintar la barra. */
    public function paraLaPantalla(): array
    {
        return ['hechos' => $this->hechos, 'total' => $this->total];
    }

    private function anotar(): void
    {
        Cache::put(self::clave($this->codigo), $this->paraLaPantalla(), self::MINUTOS * 60);
    }

    private static function clave(string $codigo): string
    {
        $tienda = (function_exists('tenancy') && tenancy()->initialized) ? 'tenant_' . tenant('id') : 'central';

        return $tienda . '_exportacion_' . $codigo;
    }
}
