<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de una orden de compra: un producto por orden, la cantidad pedida y la recibida, y el costo y el
 * código del proveedor congelados al escribirla. Cada entrega queda en el kardex.
 */
class OrdenCompraLinea extends Model
{
    use HasFactory;

    protected $table = 'orden_compra_lineas';

    protected $fillable = ['orden_compra_id', 'producto_id', 'cantidad_pedida', 'costo_unitario'];

    /** `cantidad_recibida` y `codigo_proveedor` quedan fuera de $fillable: los escribe sólo CompraService. */
    protected $attributes = ['cantidad_recibida' => 0];

    protected function casts(): array
    {
        return [
            'cantidad_pedida'   => 'integer',
            'cantidad_recibida' => 'integer',
            'costo_unitario'    => 'decimal:2',
        ];
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    /** Lo que todavía falta recibir de esta línea. */
    public function cantidadPendiente(): int
    {
        return max(0, $this->cantidad_pedida - $this->cantidad_recibida);
    }

    public function estaCompleta(): bool
    {
        return $this->cantidad_recibida >= $this->cantidad_pedida;
    }

    /** Lo comprometido por esta línea: la cantidad pedida, no la recibida, por el costo. */
    public function subtotalPedido(): float
    {
        return round($this->cantidad_pedida * (float) $this->costo_unitario, 2);
    }
}