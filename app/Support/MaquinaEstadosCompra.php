<?php

namespace App\Support;

use App\Exceptions\TransicionInvalidaException;
use App\Models\OrdenCompra;

/**
 * Transiciones permitidas de una orden de compra: lo que no está acá, no se puede. `aprobada` puede recibir
 * sin pasar por `enviada`; `recibida_parcial` no se cancela, se cierra como `recibida`; y
 * `recibida_parcial → recibida_parcial` es una segunda entrega parcial.
 */
final class MaquinaEstadosCompra
{
    /** @var array<string, array<int, string>> */
    private const TRANSICIONES = [
        'borrador'         => ['aprobada', 'cancelada'],
        'aprobada'         => ['enviada', 'recibida_parcial', 'recibida', 'cancelada'],
        'enviada'          => ['recibida_parcial', 'recibida', 'cancelada'],
        'recibida_parcial' => ['recibida_parcial', 'recibida'],
        'recibida'         => [],
        'cancelada'        => [],
    ];

    /** Estados desde los que se puede registrar una recepción. */
    public const RECIBEN = ['aprobada', 'enviada', 'recibida_parcial'];

    public static function puede(string $desde, string $hacia): bool
    {
        return in_array($hacia, self::TRANSICIONES[$desde] ?? [], true);
    }

    /**
     * Rechaza una transición que no está en la tabla.
     *
     * @throws TransicionInvalidaException
     */
    public static function validar(string $desde, string $hacia): void
    {
        if (! self::puede($desde, $hacia)) {
            $textoDesde = OrdenCompra::ESTADOS[$desde] ?? $desde;
            $textoHacia = OrdenCompra::ESTADOS[$hacia] ?? $hacia;

            throw new TransicionInvalidaException(
                "Una orden «{$textoDesde}» no puede pasar a «{$textoHacia}»."
            );
        }
    }

    public static function puedeRecibir(string $estado): bool
    {
        return in_array($estado, self::RECIBEN, true);
    }

    /** Los destinos posibles desde un estado. */
    public static function destinosDesde(string $estado): array
    {
        return self::TRANSICIONES[$estado] ?? [];
    }
}