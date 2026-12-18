<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Menu extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre',
        'slug',
        'meta_title',
        'meta_description',
        'parent_id',
        'tipo_enlace',
        'enlace_id',
        'enlace_valor',
        'orden',
        'activo',
        'filtros_etiquetas',
        'filtros_requeridos',
        'filtros_config',
        'filtro_stock',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'orden' => 'integer',
        'filtros_etiquetas' => 'array',
        'filtros_requeridos' => 'boolean',
        'filtros_config' => 'array',
    ];

    const TIPO_NINGUNO = 'ninguno';
    const TIPO_PROVEEDOR = 'proveedor';
    const TIPO_ETIQUETA = 'etiqueta';
    const TIPO_ESPECIFICACION = 'especificacion';
    const TIPO_CATEGORIA = 'categoria';
    /** El catálogo completo: no filtra nada (sus submenús sí, y la disponibilidad). */
    const TIPO_TODOS = 'todos';

    /** Todos los tipos, en el orden en que los guarda la base (ver el CHECK de menus.tipo_enlace). */
    const TIPOS = [self::TIPO_NINGUNO, self::TIPO_PROVEEDOR, self::TIPO_ETIQUETA, self::TIPO_ESPECIFICACION, self::TIPO_CATEGORIA, self::TIPO_TODOS];

    /** Los tipos que filtran por un registro (enlace_id): sin elegirlo, el menú no está completo. */
    const TIPOS_CON_REGISTRO = [self::TIPO_PROVEEDOR, self::TIPO_ETIQUETA, self::TIPO_CATEGORIA];

    /**
     * Relación: Menú padre
     */
    public function parent()
    {
        return $this->belongsTo(Menu::class, 'parent_id');
    }

    /**
     * Relación: Submenús hijos
     */
    public function children()
    {
        // Con la misma posición desempata el id: es el criterio de MenuController::mover.
        return $this->hasMany(Menu::class, 'parent_id')->orderBy('orden')->orderBy('id');
    }

    /**
     * Relación recursiva: Todos los hijos activos ordenados
     */
    public function childrenActivos()
    {
        return $this->hasMany(Menu::class, 'parent_id')
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('id')
            ->with('childrenActivos');
    }

    /**
     * Relación polimórfica: Proveedor asociado
     */
    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'enlace_id');
    }

    /**
     * Relación: Etiqueta asociada
     */
    public function etiqueta()
    {
        return $this->belongsTo(Etiqueta::class, 'enlace_id');
    }

    /** Categoría asociada (menús "Los de una categoría"). */
    public function categoria()
    {
        return $this->belongsTo(Categoria::class, 'enlace_id');
    }

    /**
     * Obtener el elemento relacionado según el tipo
     */
    public function getEnlaceAttribute()
    {
        if ($this->tipo_enlace === self::TIPO_PROVEEDOR) {
            return $this->proveedor;
        } elseif ($this->tipo_enlace === self::TIPO_ETIQUETA) {
            return $this->etiqueta;
        } elseif ($this->tipo_enlace === self::TIPO_CATEGORIA) {
            return $this->categoria;
        }
        return null;
    }

    /**
     * Generar la URL del menú según su tipo
     */
    public function getUrlAttribute(): string
    {
        if ($this->tipo_enlace === self::TIPO_NINGUNO) {
            return '#';
        }

        if ($this->slug) {
            return route('tienda.catalogo', $this->slug);
        }

        // Fallback para menús sin slug (no debería ocurrir en producción)
        $params = [];
        if ($this->tieneFiltros() || $this->filtro_stock !== 'todos') {
            $params['menu'] = $this->id;
        }
        if ($this->tipo_enlace === self::TIPO_PROVEEDOR) {
            $params['proveedor'] = $this->enlace_id;
            return route('tienda.index', $params);
        } elseif ($this->tipo_enlace === self::TIPO_ETIQUETA) {
            $params['etiqueta'] = $this->enlace_id;
            $params['etiqueta_valor'] = $this->enlace_valor;
            return route('tienda.index', $params);
        } elseif ($this->tipo_enlace === self::TIPO_ESPECIFICACION) {
            $params['especificacion'] = $this->enlace_valor;
            return route('tienda.index', $params);
        } elseif ($this->tipo_enlace === self::TIPO_TODOS) {
            return route('tienda.index', $params);
        }
        // Una categoría no tiene filtro equivalente en la tienda: sin slug no hay dirección.
        return '#';
    }

    /**
     * Meta title SEO. Si no se cargó uno específico, se arma con el nombre del menú
     * más el de la tienda.
     *
     * El nombre solo dice poco en un resultado de búsqueda: "Hidráulica" no indica
     * de quién es ni qué se vende. Sumando la tienda queda "Hidráulica | Oleohidráulica
     * MC", que es lo que se estila y da contexto sin que haya que cargar nada a mano.
     */
    public function getMetaTitleAttribute($value)
    {
        if ($value) {
            return $value;
        }

        $tienda = trim((string) Configuracion::nombreTienda());

        // Si el nombre del menú ya menciona la tienda, no se repite.
        if ($tienda === '' || mb_stripos($this->nombre, $tienda) !== false) {
            return $this->nombre;
        }

        return $this->nombre . ' | ' . $tienda;
    }

    public static function generarSlugUnico(string $nombre, $exceptId = null): string
    {
        $base = Str::slug($nombre) ?: 'menu';
        $slug = $base;
        $i = 2;
        while (true) {
            $query = static::where('slug', $slug);
            if ($exceptId) {
                $query->where('id', '!=', $exceptId);
            }
            if (!$query->exists()) {
                return $slug;
            }
            $slug = $base . '-' . $i++;
        }
    }

    /**
     * El menú y sus ancestros, desde él mismo hasta la raíz.
     *
     * Un submenú muestra los productos que cumplen su filtro y además los de cada menú
     * de arriba: "Notebook › Asus" son las notebooks Asus, no todo lo de Asus. Los
     * contenedores no filtran, así que en un árbol de contenedores no cambia nada.
     *
     * Se cortan los ciclos por las dudas: el formulario los impide, pero el reordenar
     * por AJAX guarda parent_id sin validarlo.
     */
    public function linaje(): array
    {
        $cadena = [];
        $vistos = [];
        $menu = $this;

        while ($menu && !isset($vistos[$menu->id])) {
            $vistos[$menu->id] = true;
            $cadena[] = $menu;
            $menu = $menu->parent;
        }

        return $cadena;
    }

    /**
     * Qué filtra este menú, en palabras: "Proveedor: Hercules", "Categoria: Drones".
     * Null para un contenedor, que no filtra.
     */
    public function descripcionFiltro(): ?string
    {
        if ($this->esContenedor() || $this->nombre_enlace === null || $this->nombre_enlace === '') {
            return null;
        }

        if ($this->tipo_enlace === self::TIPO_ETIQUETA) {
            return $this->nombre_enlace;
        }

        return $this->tipo_enlace_descripcion . ': ' . $this->nombre_enlace;
    }

    /**
     * Si muestra lo mismo que el inicio de la tienda: "Todos los productos", sin
     * "sólo con stock" y sin un menú de arriba que filtre. Su página es entonces una
     * copia del inicio: va con el inicio como canonical y no entra al sitemap, así
     * Google no ve dos páginas iguales.
     */
    public function muestraLoMismoQueElInicio(): bool
    {
        if ($this->tipo_enlace !== self::TIPO_TODOS || $this->filtro_stock !== 'todos') {
            return false;
        }

        foreach ($this->linaje() as $nivel) {
            if (!in_array($nivel->tipo_enlace, [self::TIPO_TODOS, self::TIPO_NINGUNO], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Los filtros que un submenú de este menú hereda: el de él y los de sus ancestros,
     * de la raíz hacia abajo. Es lo que se le muestra a quien arma un submenú para
     * que sepa que "Asus" dentro de "Notebook" no es todo lo de Asus.
     *
     * @return string[]
     */
    public function filtrosParaSubmenus(): array
    {
        $filtros = [];

        foreach (array_reverse($this->linaje()) as $nivel) {
            $descripcion = $nivel->descripcionFiltro();
            if ($descripcion !== null) {
                $filtros[] = $descripcion;
            }
        }

        return $filtros;
    }

    /** Hasta qué nivel un menú puede tener submenús (0 = primer nivel). */
    const NIVEL_MAXIMO_PADRE = 2;

    /** 0 para los de primer nivel, 1 para sus submenús, etc. */
    public function nivel(): int
    {
        return count($this->linaje()) - 1;
    }

    public function admiteSubmenus(): bool
    {
        return $this->nivel() <= self::NIVEL_MAXIMO_PADRE;
    }

    /** Submenús, sub-submenús, etc.: los que se borran en cascada con este. */
    public function cantidadDescendientes(): int
    {
        return $this->children->reduce(function ($total, Menu $hijo) {
            return $total + 1 + $hijo->cantidadDescendientes();
        }, 0);
    }

    /**
     * Verificar si el menú tiene hijos
     */
    public function tieneHijos(): bool
    {
        return $this->children()->where('activo', true)->exists();
    }

    /**
     * Verificar si es un contenedor (sin enlace)
     */
    public function esContenedor(): bool
    {
        return $this->tipo_enlace === self::TIPO_NINGUNO;
    }

    /**
     * Verificar si tiene filtros configurados
     * Solo aplica para menús con enlace (no contenedores)
     */
    /** @var \Illuminate\Support\Collection|null */
    private $etiquetasFiltroCache = null;

    /**
     * Si el cliente ve filtros en este menú. Una etiqueta oculta no cuenta: su
     * desplegable no se muestra.
     */
    public function tieneFiltros(): bool
    {
        // Los contenedores no pueden tener filtros porque no tienen base de productos
        if ($this->tipo_enlace === self::TIPO_NINGUNO) {
            return false;
        }

        return $this->getEtiquetasFiltro()->isNotEmpty();
    }

    /**
     * Las etiquetas de los filtros en cascada que ve el cliente, en el orden elegido.
     *
     * Deja afuera las ocultas: su desplegable quedaría vacío (la tienda no ofrece
     * valores de una etiqueta oculta) y, con "completar todos los filtros", el menú
     * no mostraría nada nunca.
     */
    public function getEtiquetasFiltro()
    {
        if ($this->etiquetasFiltroCache === null) {
            $ids = $this->filtros_etiquetas ?: [];

            $this->etiquetasFiltroCache = empty($ids) ? collect() : Etiqueta::whereIn('id', $ids)
                ->where('visible_usuarios', true)
                ->get()
                ->sortBy(function ($etiqueta) use ($ids) {
                    return array_search($etiqueta->id, $ids);
                })
                ->values();
        }

        return $this->etiquetasFiltroCache;
    }

    /**
     * Scope: Solo menús raíz (sin padre)
     */
    public function scopeRaiz($query)
    {
        return $query->whereNull('parent_id');
    }

    /**
     * Scope: Solo menús activos
     */
    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }

    /**
     * Obtener el árbol completo del menú sin caché (para evitar problemas)
     */
    public static function getArbolMenu()
    {
        try {
            return self::raiz()
                ->activos()
                ->orderBy('orden')
                ->orderBy('id')
                ->with('childrenActivos')
                ->get();
        } catch (\Exception $e) {
            return collect();
        }
    }

    /**
     * Limpiar caché del menú (mantenido por compatibilidad)
     */
    public static function limpiarCache()
    {
        Cache::forget('menu_arbol');
    }

    /**
     * Obtener descripción del tipo de enlace
     */
    public function getTipoEnlaceDescripcionAttribute(): string
    {
        if ($this->tipo_enlace === self::TIPO_PROVEEDOR) {
            return 'Proveedor';
        } elseif ($this->tipo_enlace === self::TIPO_ETIQUETA) {
            return 'Característica';
        } elseif ($this->tipo_enlace === self::TIPO_ESPECIFICACION) {
            return 'Especificación';
        } elseif ($this->tipo_enlace === self::TIPO_CATEGORIA) {
            return 'Categoría';
        } elseif ($this->tipo_enlace === self::TIPO_TODOS) {
            return 'Todos los productos';
        }
        return 'Contenedor';
    }

    /**
     * Obtener nombre del elemento enlazado
     */
    public function getNombreEnlaceAttribute(): ?string
    {
        if ($this->tipo_enlace === self::TIPO_PROVEEDOR) {
            return $this->proveedor ? $this->proveedor->nombre : null;
        } elseif ($this->tipo_enlace === self::TIPO_ETIQUETA) {
            $nombre = $this->etiqueta ? $this->etiqueta->nombre : '';
            return $nombre . ($this->enlace_valor ? ": {$this->enlace_valor}" : '');
        } elseif ($this->tipo_enlace === self::TIPO_ESPECIFICACION) {
            return $this->enlace_valor;
        } elseif ($this->tipo_enlace === self::TIPO_CATEGORIA) {
            return $this->categoria ? str_replace(' > ', ' › ', $this->categoria->camino()) : null;
        }
        return null;
    }

    /**
     * Boot del modelo para limpiar caché automáticamente
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($menu) {
            if (!$menu->slug && $menu->nombre) {
                $menu->slug = static::generarSlugUnico($menu->nombre);
            }
        });

        static::saved(function () {
            self::limpiarCache();
        });

        static::deleted(function () {
            self::limpiarCache();
        });
    }
}
