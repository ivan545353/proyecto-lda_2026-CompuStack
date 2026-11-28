<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Direccion;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de negocio de las direcciones de un cliente. Garantiza que, si tiene alguna, exactamente una sea la
 * predeterminada; cada operación bloquea la fila del cliente para que dos pestañas no dejen dos marcadas.
 */
class DireccionService
{
    /** Da de alta una dirección; la primera queda predeterminada. */
    public function crear(Cliente $cliente, array $datos): Direccion
    {
        return DB::transaction(function () use ($cliente, $datos) {
            $this->bloquear($cliente->id);

            $esLaPrimera = ! $cliente->direcciones()->exists();

            $direccion = $cliente->direcciones()->create($this->camposDe($datos, [
                // La primera es predeterminada aunque no se marque.
                'es_predeterminada' => $esLaPrimera || $datos['es_predeterminada'],
            ]));

            if ($direccion->es_predeterminada) {
                $this->desmarcarLasDemas($cliente->id, $direccion->id);
            }

            return $direccion;
        });
    }

    /** Actualiza la dirección; desmarcar la predeterminada no la desmarca. */
    public function actualizar(Direccion $direccion, array $datos): Direccion
    {
        return DB::transaction(function () use ($direccion, $datos) {
            $this->bloquear($direccion->cliente_id);

            // Se conserva: para cambiar la predeterminada hay que marcar otra, y el controlador lo avisa.
            $queda = $direccion->es_predeterminada || $datos['es_predeterminada'];

            $direccion->update($this->camposDe($datos, ['es_predeterminada' => $queda]));

            if ($queda) {
                $this->desmarcarLasDemas($direccion->cliente_id, $direccion->id);
            }

            return $direccion->fresh();
        });
    }

    /** Borra la dirección; si era la predeterminada, la reemplaza la más antigua. */
    public function eliminar(Direccion $direccion): void
    {
        DB::transaction(function () use ($direccion) {
            $this->bloquear($direccion->cliente_id);

            $eraPredeterminada = $direccion->es_predeterminada;
            $clienteId         = $direccion->cliente_id;

            $direccion->delete();

            // Asciende la más antigua, la que menos sorprende.
            if ($eraPredeterminada) {
                Direccion::where('cliente_id', $clienteId)
                    ->orderBy('id')
                    ->first()
                    ?->update(['es_predeterminada' => true]);
            }
        });
    }

    /** Bloquea la fila del cliente hasta el fin de la transacción; así también se serializa el alta de la primera. */
    private function bloquear(int $clienteId): void
    {
        Cliente::whereKey($clienteId)->lockForUpdate()->first();
    }

    private function desmarcarLasDemas(int $clienteId, int $predeterminadaId): void
    {
        Direccion::where('cliente_id', $clienteId)
            ->whereKeyNot($predeterminadaId)
            ->where('es_predeterminada', true)
            ->update(['es_predeterminada' => false]);
    }

    /**
     * Los campos a escribir, enumerados uno por uno; `cliente_id` no está, para que no se mude de cliente.
     *
     * @return array<string, mixed>
     */
    private function camposDe(array $datos, array $extra): array
    {
        return array_merge([
            'calle'         => $datos['calle'],
            'numero'        => $datos['numero'],
            'piso_depto'    => $datos['piso_depto'] ?? null,
            'codigo_postal' => $datos['codigo_postal'],
            'localidad'     => $datos['localidad'],
            'provincia'     => $datos['provincia'],
        ], $extra);
    }
}