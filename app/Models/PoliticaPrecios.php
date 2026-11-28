<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** La política de precios del comercio (ganancia global, recargo de lista, redondeo): una sola fila, la 1. */
class PoliticaPrecios extends Model
{
    /** La única fila que la tabla admite. */
    public const FILA = 1;

    public const MODOS_REDONDEO = [
        'cercano' => 'Al múltiplo más cercano',
        'arriba'  => 'Siempre hacia arriba',
        'abajo'   => 'Siempre hacia abajo',
    ];

    protected $table = 'politica_precios';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = ['ganancia_global', 'recargo_lista', 'redondeo_multiplo', 'redondeo_modo'];

    protected function casts(): array
    {
        return [
            'ganancia_global'   => 'decimal:3',
            'recargo_lista'     => 'decimal:3',
            'redondeo_multiplo' => 'decimal:2',
        ];
    }

    /** La política vigente. La escribe la migración, así que siempre existe. */
    public static function vigente(): self
    {
        return static::findOrFail(self::FILA);
    }

    /** El margen sobre la venta que equivale al multiplicador de ganancia global. */
    public function margenGlobal(): float
    {
        $multiplicador = (float) $this->ganancia_global;

        return $multiplicador > 0 ? round((1 - (1 / $multiplicador)) * 100, 2) : 0.0;
    }
}