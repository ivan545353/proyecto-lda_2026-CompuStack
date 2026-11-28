<?php

namespace Database\Factories;

use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Ventas para los tests. Los estados sólo escriben el estado: no descuentan stock ni crean pagos, así que
 * lo que se prueba sobre stock o plata se arma con `VentaService`. Las líneas las crea `conLinea()`.
 *
 * @extends Factory<\App\Models\Venta>
 */
class VentaFactory extends Factory
{
    public function definition(): array
    {
        return [
            // Consumidor final, el caso más común de mostrador.
            'cliente_id'    => null,
            'usuario_id'    => User::factory(),
            'observaciones' => null,
        ];
    }

    // `presupuesto` es el estado por omisión: lo pone el DEFAULT de la columna.

    /** La venta, en `pagada`. */
    public function pagada(): static
    {
        return $this->afterCreating(function (Venta $venta) {
            $venta->estado = 'pagada';
            $venta->save();
        });
    }

    /** Se encadena a pagada(): en el flujo real nadie entrega lo que no se cobró. */
    public function entregada(): static
    {
        return $this->pagada()->afterCreating(function (Venta $venta) {
            $venta->estado = 'entregada';
            $venta->save();
        });
    }

    /** La venta, en `cancelada`. */
    public function cancelada(): static
    {
        return $this->afterCreating(function (Venta $venta) {
            $venta->estado = 'cancelada';
            $venta->save();
        });
    }

    /**
     * Agrega una línea, por omisión al precio de contado del producto, con el IVA calculado como lo calcula el
     * servicio. Se encadena con productos distintos.
     */
    public function conLinea(Producto $producto, int $cantidad, float|string|null $precio = null): static
    {
        return $this->afterCreating(function (Venta $venta) use ($producto, $cantidad, $precio) {
            $precio   = $precio ?? $producto->precio_contado;
            $alicuota = (float) $producto->alicuota_iva;

            $total = round($cantidad * (float) $precio, 2);
            $neto  = round($total / (1 + ($alicuota / 100)), 2);

            // Sólo producto_id y cantidad son asignables: el resto va por asignación directa.
            $linea = $venta->lineas()->make([
                'producto_id' => $producto->id,
                'cantidad'    => $cantidad,
            ]);

            $linea->descripcion     = $producto->nombre;
            $linea->precio_unitario = $precio;
            $linea->alicuota_iva    = $producto->alicuota_iva;
            $linea->costo_unitario  = $producto->costo_promedio;
            $linea->neto            = $neto;
            $linea->iva             = round($total - $neto, 2);
            $linea->total           = $total;

            $linea->save();

            // La fórmula completa del total es del servicio; acá sólo se suma, para no dejarlo en cero.
            $venta->subtotal = $venta->lineas()->sum('total');
            $venta->total    = round(
                (float) $venta->subtotal - (float) $venta->descuento + (float) $venta->costo_envio,
                2,
            );

            $venta->save();
        });
    }
}