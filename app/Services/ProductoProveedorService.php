<?php

namespace App\Services;

use App\Models\Producto;
use App\Models\Proveedor;
use App\Exceptions\ReglaDeNegocioException;
use App\Models\OrdenCompra;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los proveedores de un producto. Si tiene alguno, exactamente uno es el preferido; cada operación
 * bloquea la fila del producto, para que dos pestañas no dejen dos marcados.
 */
class ProductoProveedorService
{
    /** Agrega un proveedor al producto; el primero queda preferido. */
    public function vincular(Producto $producto, array $datos): void
    {
        DB::transaction(function () use ($producto, $datos) {
            $this->bloquear($producto->id);

             if ($producto->proveedores()->whereKey((int) $datos['proveedor_id'])->exists()) {
                $proveedor = Proveedor::findOrFail($datos['proveedor_id']);

                throw new ReglaDeNegocioException(
                    "{$proveedor->razon_social} ya figura como proveedor de «{$producto->nombre}». "
                    .'Editá el vínculo que ya existe para cambiarle el costo o el código.'
                );
            }

            $esElPrimero = ! $producto->proveedores()->exists();

            $preferido = $esElPrimero || (bool) ($datos['es_preferido'] ?? false);

            $producto->proveedores()->attach($datos['proveedor_id'], [
                'costo_ultimo'     => $datos['costo_ultimo'] ?? null,
                'codigo_proveedor' => $datos['codigo_proveedor'] ?? null,
                // El primero queda preferido aunque nadie lo pida
                'es_preferido'     => $preferido,
            ]);

            if ($preferido) {
                $this->desmarcarLosDemas($producto->id, (int) $datos['proveedor_id']);
            }
        });
    }

    /** Cambia costo, código y preferencia del vínculo. */
    public function actualizar(Producto $producto, int $proveedorId, array $datos): void
    {
        DB::transaction(function () use ($producto, $proveedorId, $datos) {
            $this->bloquear($producto->id);

            $actual = $producto->proveedores()->findOrFail($proveedorId);

            // El preferido no se desmarca: para cambiarlo hay que marcar otro.
            $queda = (bool) $actual->pivot->es_preferido || (bool) ($datos['es_preferido'] ?? false);

            $producto->proveedores()->updateExistingPivot($proveedorId, [
                'costo_ultimo'     => $datos['costo_ultimo'] ?? null,
                'codigo_proveedor' => $datos['codigo_proveedor'] ?? null,
                'es_preferido'     => $queda,
            ]);

            if ($queda) {
                $this->desmarcarLosDemas($producto->id, $proveedorId);
            }
        });
    }

    /** Marca a este proveedor como el preferido y desmarca al que lo fuera. */
    public function marcarPreferido(Producto $producto, int $proveedorId): void
    {
        DB::transaction(function () use ($producto, $proveedorId) {
            $this->bloquear($producto->id);

            // Dentro del bloqueo: un vínculo quitado en otra pestaña da 404.
            $producto->proveedores()->findOrFail($proveedorId);

            $producto->proveedores()->updateExistingPivot($proveedorId, ['es_preferido' => true]);

            $this->desmarcarLosDemas($producto->id, $proveedorId);
        });
    }

    /** Quita el proveedor del producto; con un pedido en curso, lo rechaza. */
    public function desvincular(Producto $producto, int $proveedorId): void
    {
        DB::transaction(function () use ($producto, $proveedorId) {
            $this->bloquear($producto->id);

            $vinculo = $producto->proveedores()->findOrFail($proveedorId);

            $enCurso = $this->pedidoEnCurso($producto, $proveedorId);

            if ($enCurso !== null) {
                throw new ReglaDeNegocioException(
                    "No se puede quitar a {$vinculo->razon_social} de «{$producto->nombre}»: "
                    ."la orden {$enCurso->numeroFormateado()} está «{$enCurso->estadoTexto()}» y "
                    .'le pide ese producto a ese proveedor. Recibila o cancelala primero.'
                );
            }

            $era = (bool) $vinculo->pivot->es_preferido;

            $producto->proveedores()->detach($proveedorId);

            // Si era el preferido, asciende el más antiguo.
            if ($era) {
                $siguiente = DB::table('producto_proveedor')
                    ->where('producto_id', $producto->id)
                    ->orderBy('created_at')
                    ->orderBy('proveedor_id')
                    ->first();

                if ($siguiente !== null) {
                    $producto->proveedores()->updateExistingPivot(
                        $siguiente->proveedor_id,
                        ['es_preferido' => true],
                    );
                }
            }
        });
    }

    /** Graba lo que cobró un proveedor en una recepción; si el vínculo ya no existe, no lo crea. */
    public function registrarCosto(Producto $producto, int $proveedorId, float|string $costo): void
    {
        if (! $producto->proveedores()->whereKey($proveedorId)->exists()) {
            return;
        }

        $producto->proveedores()->updateExistingPivot($proveedorId, [
            'costo_ultimo' => round((float) $costo, 2),
        ]);
    }

    /** La orden abierta más antigua que le pide este producto a este proveedor, o null. */
    public function pedidoEnCurso(Producto $producto, int $proveedorId): ?OrdenCompra
    {
        return $this->ordenesEnCurso($producto)
            ->where('proveedor_id', $proveedorId)
            ->orderBy('id')
            ->first();
    }

    /**
     * La orden abierta más antigua de cada proveedor del producto, en una consulta.
     *
     * @return Collection<int, OrdenCompra>  proveedor_id => orden
     */
    public function pedidosEnCurso(Producto $producto): Collection
    {
        return $this->ordenesEnCurso($producto)
            // keyBy se queda con la última de cada clave: en orden descendente, la más antigua.
            ->orderByDesc('id')
            ->get()
            ->keyBy('proveedor_id');
    }

    /** Las órdenes vivas que piden este producto, sin filtrar por proveedor. */
    private function ordenesEnCurso(Producto $producto): Builder
    {
        return OrdenCompra::query()
            ->abiertas()
            ->whereHas('lineas', fn (Builder $lineas) => $lineas->where('producto_id', $producto->id));
    }

    /** Bloquea la fila del producto hasta el fin de la transacción. */
    private function bloquear(int $productoId): void
    {
        Producto::whereKey($productoId)->lockForUpdate()->first();
    }

    /** Desmarca como preferido a todos menos al indicado. */
    private function desmarcarLosDemas(int $productoId, int $preferidoId): void
    {
        DB::table('producto_proveedor')
            ->where('producto_id', $productoId)
            ->where('proveedor_id', '!=', $preferidoId)
            ->where('es_preferido', true)
            ->update(['es_preferido' => false]);
    }

    /**
     * El código con el que el proveedor identifica cada producto; los que no provee no aparecen.
     *
     * @param  array<int, int|string>  $productoIds
     * @return Collection<int, ?string>  producto_id => código
     */
    public function codigosDe(int $proveedorId, array $productoIds): Collection
    {
        if ($productoIds === []) {
            return collect();
        }

        return DB::table('producto_proveedor')
            ->where('proveedor_id', $proveedorId)
            ->whereIn('producto_id', $productoIds)
            ->pluck('codigo_proveedor', 'producto_id');
    }
}