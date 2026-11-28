<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un factor que forma el neto (flete, IIBB absorbido…), sin itemizarse. `modo` dice si se calcula
 * sobre el costo o sobre la venta: uno sobre la venta se recupera dividiendo, no multiplicando.
 */
class FactorCosto extends Model
{
    public const MODOS = [
        'recargo'  => 'Recargo sobre el costo (multiplica por 1 + %)',
        'recupero' => 'Recupero sobre la venta (divide por 1 − %)',
    ];

    protected $table = 'factores_costo';

    protected $fillable = ['nombre', 'modo', 'porcentaje', 'orden', 'activo'];

    protected $attributes = ['orden' => 0, 'activo' => true];

    protected function casts(): array
    {
        return [
            'porcentaje' => 'decimal:3',
            'orden'      => 'integer',
            'activo'     => 'boolean',
        ];
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    /** El orden en que se aplican, que es el que se ve en el desglose. */
    public function scopeOrdenados(Builder $query): Builder
    {
        return $query->orderBy('orden')->orderBy('id');
    }
}