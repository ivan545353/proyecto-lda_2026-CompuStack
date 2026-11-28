<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Support\Like;

/** Categoría del catálogo, con jerarquía de hasta tres niveles (Componentes › Almacenamiento › SSD). */
class Categoria extends Model
{
    use HasFactory;

    public const PROFUNDIDAD_MAXIMA = 3;

    protected $table = 'categorias';

    protected $fillable = ['parent_id', 'nombre', 'slug', 'orden', 'peso_default_gramos', 'activo', 'ganancia'];

    protected function casts(): array
    {
        return [
            // Entero: la detección de ciclos compara con ===.
            'parent_id'           => 'integer',
            'orden'               => 'integer',
            'peso_default_gramos' => 'integer',
            'ganancia' => 'decimal:3',
            'activo'              => 'boolean',
        ];
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'parent_id');
    }

    public function hijas(): HasMany
    {
        return $this->hasMany(Categoria::class, 'parent_id');
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'categoria_id');
    }

    // ------------------------------------------------------------------
    // Filtros
    // ------------------------------------------------------------------

    /** Filtra por nombre que contiene el texto; sin texto, no filtra. */
    public function scopeBuscar(Builder $query, ?string $texto): Builder
    {
        return $query->when(filled($texto), fn (Builder $query) => $query
            ->where('nombre', 'like', Like::contiene($texto)));
    }

    /** Filtra por estado (activas o inactivas); cualquier otro valor no filtra. */
    public function scopeConEstado(Builder $query, ?string $estado): Builder
    {
        return match ($estado) {
            'activas'   => $query->where('activo', true),
            'inactivas' => $query->where('activo', false),
            default     => $query,
        };
    }

    /** Filtra por las hijas directas de un padre; 'raiz' da las de primer nivel y vacío no filtra. */
    public function scopeDePadre(Builder $query, int|string|null $padre): Builder
    {
        return match (true) {
            $padre === 'raiz'              => $query->whereNull('parent_id'),
            ctype_digit((string) $padre)   => $query->where('parent_id', (int) $padre),
            default                        => $query,
        };
    }

    // ------------------------------------------------------------------
    // Jerarquía
    // ------------------------------------------------------------------

    /**
     * Ids de las categorías que muestra la tienda: activas y con todos sus ancestros activos.
     *
     * @return array<int, int>
     */
    public static function idsVisiblesEnTienda(): array
    {
        $filas    = static::query()->get(['id', 'parent_id', 'activo'])->keyBy('id');
        $visibles = [];

        foreach ($filas as $fila) {
            $actual = $fila;
            $vistos = [];

            // Un ciclo en la base (carga a mano) deja la rama oculta en vez de colgar el pedido.
            while ($actual !== null) {
                if (! $actual->activo || isset($vistos[$actual->id])) {
                    continue 2;
                }

                $vistos[$actual->id] = true;
                $actual = $actual->parent_id === null ? null : $filas->get($actual->parent_id);
            }

            $visibles[] = $fila->id;
        }

        return $visibles;
    }

    /** Una página de raíces visibles en la tienda, con sus hijas y nietas visibles cargadas. */
    public static function arbolEnTienda(int $pagina, int $porPagina): LengthAwarePaginator
    {
        $visibles  = static::idsVisiblesEnTienda();
        $ordenadas = fn ($consulta) => $consulta
            ->whereIn('categorias.id', $visibles)
            ->orderBy('categorias.orden')->orderBy('categorias.nombre')->orderBy('categorias.id');

        return static::query()
            ->whereNull('categorias.parent_id')
            ->tap($ordenadas)
            ->with(['hijas' => $ordenadas, 'hijas.hijas' => $ordenadas])
            ->paginate($porPagina, ['*'], 'page', $pagina);
    }

    /**
     * Ids de todas las descendientes: hijas, nietas, etcétera.
     *
     * @return array<int, int>
     */
    public function idsDescendientes(): array
    {
        return array_merge(...$this->nivelesInferiores());
    }

    /** Cantidad de niveles del subárbol, contando esta categoría. Una hoja mide 1. */
    public function alturaSubarbol(): int
    {
        return 1 + count($this->nivelesInferiores());
    }

    /**
     * Cuántas subcategorías y productos activos hay en toda la rama.
     *
     * @return array{subcategorias: int, productos: int}
     */
    public function contenidoActivo(): array
    {
        $rama = [$this->id, ...$this->idsDescendientes()];

        return [
            'subcategorias' => static::query()->whereIn('id', $rama)->whereKeyNot($this->id)
                ->where('activo', true)->count(),
            'productos' => Producto::query()->whereIn('categoria_id', $rama)
                ->where('activo', true)->count(),
        ];
    }

    /** Nivel en el árbol. Una raíz es nivel 1. */
    public function nivel(): int
    {
        $nivel   = 1;
        $padreId = $this->parent_id;
        $vistos  = [$this->id];

        // $vistos corta el recorrido si la base llegara a tener un ciclo.
        while ($padreId !== null && ! in_array($padreId, $vistos, true)) {
            $vistos[] = $padreId;
            $padreId  = static::whereKey($padreId)->value('parent_id');
            $nivel++;
        }

        return $nivel;
    }

    /** Nivel calculado sobre `padre.padre` ya cargados, sin consultar la base. */
    public function nivelCargado(): int
    {
        $nivel  = 1;
        $actual = $this->padre;

        while ($actual !== null && $nivel < self::PROFUNDIDAD_MAXIMA) {
            $nivel++;
            $actual = $actual->padre;
        }

        return $nivel;
    }

    /** La ruta desde la raíz («Componentes › Placas de video»), sobre `padre.padre` ya cargados. */
    public function getRutaAttribute(): string
    {
        $partes = [$this->nombre];
        $actual = $this->padre;

        for ($n = 1; $actual !== null && $n < self::PROFUNDIDAD_MAXIMA; $n++) {
            array_unshift($partes, $actual->nombre);
            $actual = $actual->padre;
        }

        return implode(' › ', $partes);
    }

    /**
     * Ids de los niveles inferiores, agrupados por nivel (una consulta por nivel).
     *
     * @return array<int, array<int, int>>
     */
    private function nivelesInferiores(): array
    {
        $niveles = [];
        $vistos  = [$this->id];
        $actual  = [$this->id];

        while (true) {
            // Excluir los ya vistos corta un posible ciclo.
            $actual = static::whereIn('parent_id', $actual)
                ->whereKeyNot($vistos)
                ->pluck('id')
                ->all();

            if ($actual === []) {
                return $niveles;
            }

            $niveles[] = $actual;
            $vistos    = array_merge($vistos, $actual);
        }
    }
}