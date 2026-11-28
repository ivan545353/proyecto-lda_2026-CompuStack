<?php

namespace Database\Factories;

use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/** @extends Factory<\App\Models\OrdenCompra> */
class OrdenCompraFactory extends Factory
{
    public function definition(): array
    {
        return [
            'proveedor_id'    => Proveedor::factory(),
            'usuario_creo_id' => User::factory(),
            'observaciones'   => null,
        ];
    }

    /*
    |----------------------------------------------------------------------
    | Estados
    |----------------------------------------------------------------------
    |
    | `estado`, las fechas y el total están fuera de $fillable: se escriben por
    | asignación directa. Los estados se encadenan (enviada() parte de aprobada())
    | para que la fila tenga las fechas y los usuarios que tendría en la realidad.
    |
    */

    public function aprobada(): static
    {
        return $this->afterCreating(function (OrdenCompra $orden) {
            $orden->estado            = 'aprobada';
            $orden->usuario_aprobo_id = $orden->usuario_creo_id;
            $orden->fecha_aprobacion  = now();
            $orden->save();
        });
    }

    public function enviada(): static
    {
        return $this->aprobada()->afterCreating(function (OrdenCompra $orden) {
            $orden->estado      = 'enviada';
            $orden->fecha_envio = now();
            $orden->save();
        });
    }

    public function recibidaParcial(): static
    {
        return $this->enviada()->afterCreating(function (OrdenCompra $orden) {
            $orden->estado = 'recibida_parcial';
            $orden->save();
        });
    }

    public function recibida(): static
    {
        return $this->enviada()->afterCreating(function (OrdenCompra $orden) {
            $orden->estado = 'recibida';
            $orden->save();
        });
    }

    public function cancelada(): static
    {
        return $this->afterCreating(function (OrdenCompra $orden) {
            $orden->estado = 'cancelada';
            $orden->save();
        });
    }

    /** Orden generada por la tarea de reposición: no la creó ninguna persona. */
    public function delSistema(): static
    {
        return $this->state(fn () => ['usuario_creo_id' => null]);
    }

    /** Con una línea; se encadena con productos distintos (el mismo dos veces choca con el UNIQUE). */
    public function conLinea(Producto $producto, int $cantidad, float $costo = 1000): static
    {
        return $this->afterCreating(function (OrdenCompra $orden) use ($producto, $cantidad, $costo) {
            $linea = $orden->lineas()->make([
                'producto_id'     => $producto->id,
                'cantidad_pedida' => $cantidad,
                'costo_unitario'  => $costo,
            ]);

            // `codigo_proveedor` está fuera de $fillable: se copia del vínculo, como en CompraService.
            $linea->codigo_proveedor = DB::table('producto_proveedor')
                ->where('producto_id', $producto->id)
                ->where('proveedor_id', $orden->proveedor_id)
                ->value('codigo_proveedor');

            $linea->save();

            // El total es derivado: se deja coherente con las líneas.
            $orden->total_estimado = $orden->lineas()->get()
                ->sum(fn ($linea) => $linea->subtotalPedido());

            $orden->save();
        });
    }
}