<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** El carrito de la tienda, guardado en el servidor. No se borra: se convierte en pedido. */
class Carrito extends Model
{
    public const ESTADOS = [
        'activo'      => 'Activo',
        'en_checkout' => 'En checkout',
        'convertido'  => 'Convertido en pedido',
        'abandonado'  => 'Abandonado',
    ];

    public const ESTADOS_VIGENTES = ['activo', 'en_checkout'];

    protected $attributes = ['estado' => 'activo'];

    protected function casts(): array
    {
        return [
            'reservado_hasta' => 'datetime',
        ];
    }

    /** La cuenta de tienda dueña. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Un renglón por producto. */
    public function lineas(): HasMany
    {
        return $this->hasMany(CarritoLinea::class, 'carrito_id');
    }

    /** El pedido en que se convirtió; uno solo, por el UNIQUE de la columna. */
    public function venta(): HasOne
    {
        return $this->hasOne(Venta::class, 'carrito_id');
    }

    /** `activo` o `en_checkout`: el que el usuario está usando. */
    public function scopeVigente(Builder $query): Builder
    {
        return $query->whereIn('estado', self::ESTADOS_VIGENTES);
    }

    /** En checkout y con la reserva todavía en plazo. */
    public function enCheckoutVigente(): bool
    {
        return $this->estado === 'en_checkout'
            && $this->reservado_hasta !== null
            && $this->reservado_hasta->isFuture();
    }
}
