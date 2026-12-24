<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\Producto;
use App\Models\ProductoImagen;
use App\Support\ArchivosDeLaTienda;
use App\Support\OptimizadorImagen;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Las imágenes de un producto como una sola lista ordenada: la primera es la
 * principal (productos.url_imagen) y el resto son las adicionales
 * (producto_imagenes, en ese orden).
 *
 * El formulario manda la galería entera tal como quedó, como fichas en orden:
 *
 *   principal   la principal que ya tenía el producto
 *   id:15       una adicional que ya tenía (producto_imagenes.id)
 *   url:https…  una imagen nueva por URL
 *   archivo:0   una imagen nueva subida, índice en galeria_archivos[]
 *
 * Así cambiar la principal, reordenar, agregar y quitar son lo mismo: la lista
 * nueva. Reemplaza a los siete campos que tenía cada caso por separado.
 */
class GaleriaProducto
{
    const PATRON_FICHA = '/^(principal|id:\d+|url:https?:\/\/\S+|archivo:\d+)$/i';

    /** Lo que puede pesar una foto al subirla: después se guarda achicada en WebP. */
    const MAX_KB_POR_FOTO = 8192;

    /** Ancho máximo con que se guarda una foto subida. */
    const ANCHO_FOTO = 1600;

    /**
     * El tope por foto en KB: el de arriba, o menos si el PHP del servidor no deja
     * subir tanto (upload_max_filesize / post_max_size). Sin esto, una foto que
     * pasa el límite de PHP llega vacía y el aviso no dice por qué.
     */
    public static function maxKbPorFoto(): int
    {
        return (int) min(static::MAX_KB_POR_FOTO, floor(UploadedFile::getMaxFilesize() / 1024));
    }

    /** Cuántas imágenes admite un producto en total, principal incluida. */
    public static function maximo(): int
    {
        return Configuracion::imagenesAdicionalesActivas()
            ? 1 + Configuracion::maxImagenesAdicionales()
            : 1;
    }

    public static function reglas(): array
    {
        return [
            'galeria'            => 'nullable|array|max:' . static::maximo(),
            'galeria.*'          => ['string', 'max:2100', 'regex:' . static::PATRON_FICHA],
            'galeria_archivos'   => 'nullable|array',
            'galeria_archivos.*' => 'file|mimes:jpg,jpeg,png,gif,webp|max:' . static::maxKbPorFoto(),   // sin SVG: puede traer scripts
        ];
    }

    public static function mensajes(): array
    {
        $maxMb = round(static::maxKbPorFoto() / 1024, 1);

        return [
            'galeria.max'                 => 'Se pueden cargar hasta :max imágenes por producto.',
            'galeria.*.regex'             => 'Una de las imágenes no es válida: si es una URL, tiene que empezar con http:// o https://.',
            'galeria_archivos.*.mimes'    => 'Uno de los archivos no es una foto (JPG, PNG, GIF o WEBP).',
            'galeria_archivos.*.max'      => 'Cada imagen puede pesar hasta ' . str_replace('.', ',', (string) $maxMb) . ' MB.',
            'galeria_archivos.*.uploaded' => 'No se pudo subir una de las fotos. Probá con una más liviana.',
        ];
    }

    /**
     * Deja la galería del producto como dice la lista. Las imágenes subidas que
     * quedan fuera se borran del disco; las URL externas no son nuestras.
     *
     * @param string[]       $fichas
     * @param UploadedFile[] $archivos
     */
    public function sincronizar(Producto $producto, array $fichas, array $archivos): void
    {
        $anteriores = $this->urlsActuales($producto);
        $nuevas     = [];

        foreach (array_slice($fichas, 0, static::maximo()) as $ficha) {
            $url = $this->resolver($producto, (string) $ficha, $archivos);
            if ($url !== null && !in_array($url, $nuevas, true)) {
                $nuevas[] = $url;
            }
        }

        DB::transaction(function () use ($producto, $nuevas) {
            $producto->forceFill(['url_imagen' => $nuevas[0] ?? null])->save();

            $producto->imagenes()->delete();
            foreach (array_slice($nuevas, 1) as $orden => $url) {
                ProductoImagen::create(['producto_id' => $producto->id, 'url' => $url, 'orden' => $orden]);
            }
        });

        foreach (array_diff($anteriores, $nuevas) as $url) {
            ArchivosDeLaTienda::borrar($url);
        }

        $producto->unsetRelation('imagenes');
    }

    /** @return string[] la principal primero y después las adicionales en orden */
    private function urlsActuales(Producto $producto): array
    {
        $urls = $producto->getOriginal('url_imagen') ? [$producto->getOriginal('url_imagen')] : [];

        return array_merge($urls, $producto->imagenes()->orderBy('orden')->orderBy('id')->pluck('url')->all());
    }

    private function resolver(Producto $producto, string $ficha, array $archivos): ?string
    {
        if ($ficha === 'principal') {
            return $producto->getOriginal('url_imagen') ?: null;
        }

        [$tipo, $dato] = explode(':', $ficha, 2) + [1 => ''];

        switch (strtolower($tipo)) {
            case 'id':
                return $producto->imagenes()->whereKey((int) $dato)->value('url');
            case 'url':
                return static::esDireccionWeb($dato) ? $dato : null;
            case 'archivo':
                $archivo = $archivos[(int) $dato] ?? null;
                return $archivo instanceof UploadedFile
                    ? OptimizadorImagen::guardarSubida(
                        $archivo,
                        tenant('id') . '/productos',
                        pathinfo($archivo->hashName(), PATHINFO_FILENAME),
                        static::ANCHO_FOTO
                    )
                    : null;
        }

        return null;
    }

    /** La dirección completa de una imagen guardada: la que se ve y la que se exporta. */
    public static function urlPublica(string $url): string
    {
        return static::esExterna($url) ? $url : url('storage/' . $url);
    }

    /**
     * La galería como direcciones completas, la principal primero. Es lo que se
     * exporta a Excel y contra lo que se compara lo que vuelve en una planilla.
     *
     * @param string[] $adicionales las de producto_imagenes, en orden
     * @return string[]
     */
    public static function urlsPublicas(?string $principal, array $adicionales): array
    {
        $urls = $principal ? [static::urlPublica($principal)] : [];
        foreach ($adicionales as $url) {
            if ($url !== $principal) {
                $urls[] = static::urlPublica((string) $url);
            }
        }

        return $urls;
    }

    /** Una dirección que se puede cargar como foto. Una ruta del servidor no lo es. */
    public static function esDireccionWeb(string $url): bool
    {
        return preg_match('#^https?://\S+$#i', $url) === 1;
    }

    public static function esExterna(string $url): bool
    {
        return stripos($url, 'http') === 0;
    }
}
