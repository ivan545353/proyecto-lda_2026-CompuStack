<?php

namespace App\Services;

use App\Exceptions\ReglaDeNegocioException;
use App\Exceptions\StockInsuficienteException;
use App\Models\CarritoLinea;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\User;
use App\Models\VentaLinea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** La única puerta por la que se escriben el stock, lo reservado y el costo, siempre con la fila bloqueada. */
class StockService
{
    /**
     * Compromete unidades sin moverlas: baja el disponible, no el stock, y no deja asiento en el kardex.
     *
     * @throws StockInsuficienteException
     */
    public function reservar(Producto $producto, int $cantidad): void
    {
        $this->exigirCantidadPositiva($cantidad);

        DB::transaction(function () use ($producto, $cantidad) {
            // Se decide con la fila bloqueada, no con el modelo que trajo quien llama.
            $p = Producto::lockForUpdate()->findOrFail($producto->id);

            if ($p->stock_disponible < $cantidad) {
                // Sin el número: este mensaje llega a la tienda, que nunca publica unidades.
                throw new StockInsuficienteException(
                    "Ya no hay stock suficiente de «{$p->nombre}» para {$cantidad} unidades."
                );
            }

            $p->stock_reservado = $p->stock_reservado + $cantidad;
            $p->save();
        });
    }

    /** Suelta una reserva; nunca baja de cero ni falla, para que un vencimiento no la deje tomada. */
    public function liberar(Producto $producto, int $cantidad): void
    {
        $this->exigirCantidadPositiva($cantidad);

        DB::transaction(function () use ($producto, $cantidad) {
            $p = Producto::lockForUpdate()->findOrFail($producto->id);

            $p->stock_reservado = max(0, $p->stock_reservado - $cantidad);
            $p->save();
        });
    }

    /**
     * Descuenta stock por una venta. `$deReserva` es la parte ya reservada para esta venta: se consume
     * de `stock_reservado` y cuenta como disponible propio.
     *
     * @throws StockInsuficienteException
     */
    public function descontar(
        Producto $producto,
        int $cantidad,
        Model $origen,
        ?User $usuario = null,
        int $deReserva = 0,
    ): MovimientoStock {
        $this->exigirCantidadPositiva($cantidad);

        if ($deReserva < 0 || $deReserva > $cantidad) {
            throw new ReglaDeNegocioException(
                'La parte reservada de una salida tiene que estar entre cero y la cantidad que sale.'
            );
        }

        return DB::transaction(function () use ($producto, $cantidad, $origen, $usuario, $deReserva) {
            $p = Producto::lockForUpdate()->findOrFail($producto->id);
            $disponible = $p->stock_disponible + $deReserva;

            if ($disponible < $cantidad) {
                throw new StockInsuficienteException(
                    "No hay stock disponible de «{$p->nombre}»: hay {$disponible} y se piden {$cantidad}."
                );
            }

            $p->stock           = $p->stock - $cantidad;
            // Con la invariante nunca hace falta el tope; si algo la rompió, no se agrava.
            $p->stock_reservado = max(0, $p->stock_reservado - $deReserva);
            $p->save();

            return $this->registrar($p, 'venta', -$cantidad, $origen, $usuario);
        });
    }

    /** Repone stock por una devolución. */
    public function reponer(
        Producto $producto,
        int $cantidad,
        Model $origen,
        ?User $usuario = null,
        ?string $motivo = null,
    ): MovimientoStock {
        $this->exigirCantidadPositiva($cantidad);

        return DB::transaction(function () use ($producto, $cantidad, $origen, $usuario, $motivo) {
            $p = Producto::lockForUpdate()->findOrFail($producto->id);

            $p->stock = $p->stock + $cantidad;
            $p->save();

            return $this->registrar($p, 'devolucion', $cantidad, $origen, $usuario, $motivo);
        });
    }

    /** Ingresa la mercadería recibida y recalcula el costo promedio ponderado. */
    public function recibirCompra(
        Producto $producto,
        int $cantidad,
        float|string $costoUnitario,
        Model $orden,
        User $usuario,
        ?string $remitoNumero = null,
        ?string $remitoFecha = null,
    ): MovimientoStock {
        $this->exigirCantidadPositiva($cantidad);

        if ((float) $costoUnitario < 0) {
            throw new ReglaDeNegocioException('El costo unitario de una recepción no puede ser negativo.');
        }

        return DB::transaction(function () use (
            $producto, $cantidad, $costoUnitario, $orden, $usuario, $remitoNumero, $remitoFecha
        ) {
            $p = Producto::lockForUpdate()->findOrFail($producto->id);

            $stockPrevio = $p->stock;
            $costoPrevio = (float) $p->costo_promedio;
            $costoNuevo  = (float) $costoUnitario;
            $promedio = ($stockPrevio + $cantidad) > 0
                ? (($stockPrevio * $costoPrevio) + ($cantidad * $costoNuevo)) / ($stockPrevio + $cantidad)
                : $costoNuevo;

            $p->stock          = $stockPrevio + $cantidad;
            $p->costo_promedio = round($promedio, 2);
            $p->save();

            return $this->registrar($p, 'compra', $cantidad, $orden, $usuario, null, $remitoNumero, $remitoFecha);
        });
    }

    /**
     * Fija el costo neto sin mover stock ni dejar asiento, y lo devuelve como quedó guardado.
     *
     * @throws ReglaDeNegocioException
     */
    public function fijarCosto(Producto $producto, float|string $costoNeto): string
    {
        if ((float) $costoNeto < 0) {
            throw new ReglaDeNegocioException(
                'El costo de un producto no puede ser negativo: no hay mercadería que se cobre al recibirla.'
            );
        }

        return DB::transaction(function () use ($producto, $costoNeto) {
            $p = Producto::lockForUpdate()->findOrFail($producto->id);

            $p->costo_promedio = round((float) $costoNeto, 2);
            $p->save();

            return $p->costo_promedio;
        });
    }

    /**
     * Ajusta el stock al conteo físico y deja el asiento; si el stock cambió desde que se mostró, lo rechaza.
     *
     * @throws ReglaDeNegocioException
     */
    public function ajustar(
        Producto $producto,
        int $stockContado,
        string $motivo,
        User $usuario,
        ?int $stockEsperado = null,
    ): MovimientoStock {
        $motivo = trim($motivo);

        if ($motivo === '') {
            throw new ReglaDeNegocioException(
                'Un ajuste de inventario necesita un motivo: es lo único que explica por qué cambió el stock.'
            );
        }

        if ($stockContado < 0) {
            throw new ReglaDeNegocioException(
                'El stock contado no puede ser negativo: no existen menos de cero unidades en un depósito.'
            );
        }

        return DB::transaction(function () use ($producto, $stockContado, $motivo, $usuario, $stockEsperado) {
            $p = Producto::lockForUpdate()->findOrFail($producto->id);

            if ($stockEsperado !== null && $p->stock !== $stockEsperado) {
                throw new ReglaDeNegocioException(
                    "El stock de «{$p->nombre}» cambió mientras cargabas el ajuste: ahora hay {$p->stock} "
                    ."y la pantalla mostraba {$stockEsperado}. Revisá el conteo y cargalo de nuevo."
                );
            }

            $diferencia = $stockContado - $p->stock;

            if ($diferencia === 0) {
                throw new ReglaDeNegocioException(
                    "El stock contado es el mismo que el registrado ({$p->stock}): no hay nada que ajustar."
                );
            }

            $p->stock = $stockContado;
            $p->save();

            return $this->registrar($p, 'ajuste', $diferencia, null, $usuario, $motivo);
        });
    }

    /** Escribe la fila del kardex; es privado para que no haya asiento sin movimiento de stock. */
    private function registrar(
        Producto $producto,
        string $tipo,
        int $cantidad,
        ?Model $origen,
        ?User $usuario,
        ?string $motivo = null,
        ?string $remitoNumero = null,
        ?string $remitoFecha = null,
    ): MovimientoStock {
        return MovimientoStock::create([
            'producto_id' => $producto->id,
            'tipo'        => $tipo,
            'cantidad'    => $cantidad,
            'stock_resultante' => $producto->stock,
            'origen_type' => $origen?->getMorphClass(),
            'origen_id'   => $origen?->getKey(),
            'usuario_id'  => $usuario?->id,
            'motivo'      => $motivo,
            'remito_numero' => $remitoNumero,
            'remito_fecha'  => $remitoFecha,
        ]);
    }
    /** Rechaza una cantidad no positiva: el signo lo decide el método, no quien llama. */
    private function exigirCantidadPositiva(int $cantidad): void
    {
        if ($cantidad <= 0) {
            throw new ReglaDeNegocioException(
                'La cantidad de un movimiento de stock tiene que ser mayor que cero. '
                .'Para llevar el stock a un valor exacto está el ajuste de inventario.'
            );
        }
    }

    /**
     * Cuánto de lo reservado retienen los pedidos y cuánto los carritos.
     *
     * @return array{pedidos: int, carritos: int}
     */
    public function reservas(Producto $producto): array
    {
        return [
            'pedidos' => (int) VentaLinea::query()->where('producto_id', $producto->id)
                ->whereHas('venta', fn (Builder $venta) => $venta->whereNotNull('reserva_vence'))
                ->sum('cantidad'),
            'carritos' => (int) CarritoLinea::query()->where('producto_id', $producto->id)
                ->whereHas('carrito', fn (Builder $carrito) => $carrito->whereNotNull('reservado_hasta'))
                ->sum('cantidad'),
        ];
    }
}
