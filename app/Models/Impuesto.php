<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un impuesto sobre el neto, itemizado en el comprobante. Los de alcance 'producto' son las
 * alícuotas de IVA, que el producto guarda por valor; los de alcance 'general' alcanzan a todo el catálogo.
 */
class Impuesto extends Model
{
    /** Cómo llega el impuesto al producto. */
    public const ALCANCES = [
        'producto' => 'Alícuota de IVA: cada producto elige una',
        'general'  => 'Alcanza a todos los productos',
    ];

    /** Cómo se declara en el comprobante, según la Ley 27.743. */
    public const COMPROBANTES = [
        'iva'              => 'IVA contenido',
        'otros_nacionales' => 'Otros impuestos nacionales indirectos',
        'no_se_muestra'    => 'No se declara en el comprobante',
    ];

    protected $table = 'impuestos';

    protected $fillable = ['nombre', 'alicuota', 'alcance', 'comprobante', 'orden', 'activo'];

    protected $attributes = ['orden' => 0, 'activo' => true];

    protected function casts(): array
    {
        return [
            'alicuota' => 'decimal:2',
            'orden'    => 'integer',
            'activo'   => 'boolean',
        ];
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function scopeDeAlcance(Builder $query, ?string $alcance): Builder
    {
        return $query->when(
            array_key_exists((string) $alcance, self::ALCANCES),
            fn (Builder $query) => $query->where('alcance', $alcance),
        );
    }

    /** Agrega cuántos productos usan la alícuota. */
    public function scopeConUso(Builder $query): Builder
    {
        return $query->select('impuestos.*')->selectSub(
            Producto::query()->selectRaw('COUNT(*)')->whereColumn('productos.alicuota_iva', 'impuestos.alicuota'),
            'productos_con_la_alicuota',
        );
    }

    /** El orden del desglose, que es el de la pantalla de factores. */
    public function scopeOrdenados(Builder $query): Builder
    {
        return $query->orderBy('orden')->orderBy('id');
    }

    /**
     * Las alícuotas de IVA que un producto puede elegir: clave '21.00' y texto 'IVA 21 %'.
     *
     * @return array<string, string>
     */
    public static function opcionesDeAlicuota(): array
    {
        return static::query()->activos()->deAlcance('producto')->ordenados()
            ->pluck('nombre', 'alicuota')
            ->all();
    }
}