<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\Like;

/** Marca comercial de los productos. */
class Marca extends Model
{
    use HasFactory;

    protected $table = 'marcas';

    protected $fillable = ['nombre', 'slug', 'logo', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'marca_id');
    }

    /** Cantidad de productos activos de la marca. */
    public function productosActivos(): int
    {
        return $this->productos()->where('activo', true)->count();
    }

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
}