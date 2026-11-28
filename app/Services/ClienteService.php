<?php

namespace App\Services;

use App\Exceptions\ReglaDeNegocioException;
use App\Models\Cliente;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de negocio de clientes. Nunca escribe `user_id`: la cuenta la maneja el módulo de usuarios. Un
 * cliente no se desactiva (se busca, no se elige de una lista): si tiene ventas o cuenta, la baja se rechaza.
 */
class ClienteService
{
    /** Tablas que le dan historial a un cliente; se chequean para rechazar la baja con un mensaje. */
    private const HISTORIAL = ['ventas' => 'cliente_id'];

    /** Da de alta un cliente de mostrador. */
    public function crear(array $datos): Cliente
    {
        return DB::transaction(fn () => Cliente::create($this->camposDe($datos)));
    }

    /** Actualiza los datos fiscales y de contacto. */
    public function actualizar(Cliente $cliente, array $datos): Cliente
    {
        return DB::transaction(function () use ($cliente, $datos) {
            // Ni user_id, aunque el arreglo lo traiga.
            $cliente->update($this->camposDe($datos));

            return $cliente->fresh();
        });
    }

    /** Borra el cliente; se niega si tiene cuenta o ventas. */
    public function eliminar(Cliente $cliente): void
    {
        // Una cuenta de tienda sin su cliente rompería el modelo: primero se elimina la cuenta.
        if ($cliente->user_id !== null) {
            throw new ReglaDeNegocioException(
                'Este cliente tiene una cuenta de acceso. Eliminá primero la cuenta desde el '
                .'módulo de usuarios: el cliente va a quedar como cliente de mostrador.'
            );
        }

        if ($this->tieneHistorial($cliente)) {
            throw new ReglaDeNegocioException(
                "«{$cliente->razon_social}» tiene operaciones registradas y no se puede eliminar: "
                .'borrarlo dejaría esas ventas sin saber a quién se le vendió.'
            );
        }

        // Sus direcciones se van con él (cascada del esquema): una dirección sin
        // cliente no significa nada.
        DB::transaction(fn () => $cliente->delete());
    }

    /**
     * Los campos a escribir, enumerados uno por uno.
     *
     * @return array<string, mixed>
     */
    private function camposDe(array $datos): array
    {
        return [
            'razon_social'  => $datos['razon_social'],
            'tipo_doc'      => $datos['tipo_doc'],
            // Sin documento va null y no cadena vacía: sólo null no colisiona con el UNIQUE.
            'nro_doc'       => blank($datos['nro_doc'] ?? null) ? null : $datos['nro_doc'],
            'condicion_iva' => $datos['condicion_iva'],
            'email'         => $datos['email'] ?? null,
            'telefono'      => $datos['telefono'] ?? null,
        ];
    }

    private function tieneHistorial(Cliente $cliente): bool
    {
        foreach (self::HISTORIAL as $tabla => $columna) {
            if (DB::table($tabla)->where($columna, $cliente->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}