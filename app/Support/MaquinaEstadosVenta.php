<?php

namespace App\Support;

use App\Exceptions\TransicionInvalidaException;
use App\Models\Venta;

/**
 * Transiciones permitidas de una venta. **Lo que no está acá, no se puede.**
 */
final class MaquinaEstadosVenta
{
    /** @var array<string, array<int, string>> */
    private const TRANSICIONES = [
        'presupuesto'      => ['pagada', 'cancelada'],
        'pendiente_pago'   => ['pagada', 'cancelada'],
        'pagada'           => ['en_preparacion', 'entregada_parcial', 'entregada', 'devuelta_parcial', 'devuelta'],
        'en_preparacion'   => ['despachada', 'lista_retiro'],
        'despachada'       => ['entregada'],
        'lista_retiro'     => ['entregada'],
        'entregada_parcial' => ['entregada_parcial', 'entregada', 'devuelta_parcial', 'devuelta'],
        'entregada'        => ['devuelta_parcial', 'devuelta'],
        'devuelta_parcial' => ['devuelta_parcial', 'devuelta'],
        'cancelada'        => [],
        'devuelta'         => [],
    ];

    /** ¿La tabla permite pasar de un estado al otro? */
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
            $textoDesde = Venta::ESTADOS[$desde] ?? $desde;
            $textoHacia = Venta::ESTADOS[$hacia] ?? $hacia;

            throw new TransicionInvalidaException(
                "Una venta «{$textoDesde}» no puede pasar a «{$textoHacia}»."
            );
        }
    }

    /**
     * Los destinos posibles desde un estado.
     *
     * @return array<int, string>
     */
    public static function destinosDesde(string $estado): array
    {
        return self::TRANSICIONES[$estado] ?? [];
    }

    /** ¿Desde este estado se puede registrar una devolución? */
    public static function puedeDevolver(string $estado): bool
    {
        return self::puede($estado, 'devuelta_parcial') || self::puede($estado, 'devuelta');
    }

    /**
     * ¿Desde este estado sale mercadería? Parcial o total se deriva después, como en la devolución. Una venta
     * devuelta en parte también entrega lo que falta, y sigue en su estado: no se desdevuelve.
     */
    public static function puedeEntregar(string $estado): bool
    {
        return self::puede($estado, 'entregada_parcial') || self::puede($estado, 'entregada')
            || self::entregaSinCambiarDeEstado($estado);
    }

    /** ¿Desde este estado se puede entregar sólo una parte de lo pendiente? */
    public static function puedeEntregarEnParte(string $estado): bool
    {
        return self::puede($estado, 'entregada_parcial') || self::entregaSinCambiarDeEstado($estado);
    }

    /** Una venta devuelta en parte entrega quedándose en `devuelta_parcial`, que la tabla admite. */
    private static function entregaSinCambiarDeEstado(string $estado): bool
    {
        return $estado === 'devuelta_parcial' && self::puede($estado, $estado);
    }
}