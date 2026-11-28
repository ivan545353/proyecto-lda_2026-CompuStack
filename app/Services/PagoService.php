<?php

namespace App\Services;

use App\Exceptions\ReglaDeNegocioException;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\User;
use App\Models\Venta;
use App\Support\Importe;
use App\Support\MaquinaEstadosVenta;
use Illuminate\Support\Facades\DB;

/**
 * El cobro de una venta, por el total exacto y repartido entre uno o más medios, y la acreditación de los
 * pagos de pasarela. El saldo se lee siempre con la venta bloqueada, y un reintento del mismo pago no escribe
 * nada. La devolución no pasa por acá: la escribe `VentaService`, para que la dependencia vaya en un solo sentido.
 */
class PagoService
{
    public function __construct(private VentaService $ventas)
    {
    }

    /**
     * Cobra una venta por el total exacto de su saldo y la pasa a pagada, que descuenta el stock. Si falta
     * stock, se revierten también los pagos recién escritos. Los importes se comparan en centavos enteros.
     *
     * @param  array{pagos: array<int, array{metodo: string, monto: float|string|null, mp_payment_id?: string|null}>}  $datos
     *
     * @throws ReglaDeNegocioException
     * @throws \App\Exceptions\TransicionInvalidaException
     * @throws \App\Exceptions\StockInsuficienteException
     */
    public function cobrar(Venta $venta, array $datos, User $usuario): Venta
    {
        $pagos = array_values(array_filter(
            $datos['pagos'] ?? [],
            fn ($pago) => is_array($pago) && filled($pago['monto'] ?? null),
        ));

        if ($pagos === []) {
            throw new ReglaDeNegocioException('Indicá el monto de al menos un medio de pago.');
        }

        // Lo que no depende del estado se pregunta antes de abrir la transacción.
        $this->exigirMediosDistintos($pagos);
        $this->exigirMontosPositivos($pagos);

        return DB::transaction(function () use ($venta, $pagos, $usuario) {
            // Primera lectura de la venta, y con lock: ninguna lectura de esta venta puede ir antes.
            $v = Venta::lockForUpdate()->findOrFail($venta->id);

            // Un reintento del mismo pago externo no escribe nada; va antes del estado, que ya sería `pagada`.
            if ($this->esReintentoYaAcreditado($pagos)) {
                return $v;
            }

            $this->exigirQueSePuedaCobrar($v, array_sum(array_map(
                fn (array $pago) => $this->centavos($pago['monto']),
                $pagos,
            )));

            // En el mostrador la fecha del hecho es ahora.
            foreach ($pagos as $datosPago) {
                $this->escribirPago(
                    $v, $datosPago['metodo'], $datosPago['monto'], $usuario->id, now(),
                    $datosPago['mp_payment_id'] ?? null,
                );
            }

            // El kardex lleva al cajero: la mercadería salió por su cobro.
            return $this->ventas->marcarPagada($v, $usuario);
        });
    }

    /**
     * Acredita un intento de pasarela aprobado: escribe su pago, sin cajero, y pasa el pedido a pagada. Si algo
     * falla, el intento sigue aprobado sin acreditar y el comando lo reintenta.
     *
     * @throws ReglaDeNegocioException
     * @throws \App\Exceptions\TransicionInvalidaException
     * @throws \App\Exceptions\StockInsuficienteException
     */
    public function acreditarIntento(IntentoPago $intento): Venta
    {
        return DB::transaction(function () use ($intento) {
            // Primera lectura de la venta, y con lock: serializa con `cobrar()` y con otra acreditación.
            $v = Venta::lockForUpdate()->findOrFail($intento->venta_id);
            $i = IntentoPago::lockForUpdate()->findOrFail($intento->id);

            if (Pago::where('intento_pago_id', $i->id)->exists()) {
                return $v;   // ya acreditado: el mismo intento dos veces no escribe nada
            }

            if ($i->estado !== 'aprobado') {
                throw new ReglaDeNegocioException(
                    "El intento de pago del pedido {$v->numeroFormateado()} no está aprobado, así que no hay nada que acreditar."
                );
            }

            $this->exigirQueSePuedaCobrar($v, $this->centavos($i->importe));

            // Sin cajero: lo acreditó la consulta al proveedor. La fecha es la de la aprobación.
            $this->escribirPago(
                $v, $i->pasarela, $i->importe, null, $i->resuelto_at ?? now(),
                $i->pasarela === 'mercadopago' ? $i->payment_id : null, $i->id,
            );

            $venta = $this->ventas->marcarPagada($v, null);

            $i->acreditado_at = now();
            $i->save();

            return $venta;
        });
    }

    // ------------------------------------------------------------------
    // Interno
    // ------------------------------------------------------------------

    /**
     * Rechaza el cobro si el estado no admite pasar a pagada o el monto no es el saldo exacto.
     *
     * @throws ReglaDeNegocioException
     */
    private function exigirQueSePuedaCobrar(Venta $v, int $cobradoEnCentavos): void
    {
        if (! MaquinaEstadosVenta::puede($v->estado, 'pagada')) {
            throw new ReglaDeNegocioException(
                "La venta {$v->numeroFormateado()} está «{$v->estadoTexto()}» y en ese estado no se "
                .'cobra. Una venta se cobra una sola vez: si hay que devolver lo que entró, el camino '
                .'es la devolución.'
            );
        }

        $saldo = $v->saldo();

        if ($cobradoEnCentavos !== $this->centavos($saldo)) {
            throw $this->desajusteDeSaldo($v, $saldo, $cobradoEnCentavos / 100);
        }
    }

    /**
     * Escribe una fila de `pagos`, campo por campo. Sólo `metodo` y `monto` son asignables: el resto va por
     * asignación directa, porque un `create()` los descartaría en silencio.
     */
    private function escribirPago(
        Venta $v,
        string $metodo,
        float|string $monto,
        ?int $usuarioId,
        \DateTimeInterface $fecha,
        ?string $mpPaymentId = null,
        ?int $intentoId = null,
    ): Pago {
        $pago = $v->pagos()->make([
            'metodo' => $metodo,
            'monto'  => round((float) $monto, 2),
        ]);

        $pago->usuario_id      = $usuarioId;
        $pago->fecha           = $fecha;
        $pago->mp_payment_id   = $mpPaymentId;
        $pago->intento_pago_id = $intentoId;
        $pago->save();

        return $pago;
    }

    /**
     * ¿Es el reintento de un pago externo ya acreditado? Sólo si todas las líneas traen clave y todas están
     * registradas; una mezcla se rechaza. La búsqueda es global: la clave identifica un pago en el mundo.
     *
     * @param  array<int, array<string, mixed>>  $pagos
     *
     * @throws ReglaDeNegocioException
     */
    private function esReintentoYaAcreditado(array $pagos): bool
    {
        $claves = array_values(array_filter(array_map(
            fn (array $pago) => $pago['mp_payment_id'] ?? null,
            $pagos,
        )));

        if ($claves === []) {
            return false;   // cobro de mostrador: no hay clave que mirar
        }

        $acreditadas = Pago::query()
            ->whereIn('mp_payment_id', $claves)
            ->pluck('mp_payment_id')
            ->all();

        if ($acreditadas === []) {
            return false;
        }

        if (count($claves) === count($pagos) && count($acreditadas) === count($claves)) {
            return true;
        }

        throw new ReglaDeNegocioException(
            'El cobro trae medios de pago que ya están acreditados y otros que no. Un reintento '
            .'repite el mensaje completo; esto no es un reintento. No se registró nada.'
        );
    }

    /**
     * Rechaza un medio de pago repetido: un medio por línea, con su monto total.
     *
     * @param  array<int, array<string, mixed>>  $pagos
     */
    private function exigirMediosDistintos(array $pagos): void
    {
        $metodos = array_column($pagos, 'metodo');

        if (count($metodos) !== count(array_unique($metodos))) {
            throw new ReglaDeNegocioException(
                'El cobro tiene el mismo medio de pago cargado más de una vez. Dejá una sola línea '
                .'por medio, con el monto total.'
            );
        }
    }

    /**
     * Rechaza un monto que no sea positivo: lo negativo es una devolución y tiene otro camino.
     *
     * @param  array<int, array<string, mixed>>  $pagos
     */
    private function exigirMontosPositivos(array $pagos): void
    {
        foreach ($pagos as $pago) {
            if ($this->centavos($pago['monto'] ?? 0) <= 0) {
                throw new ReglaDeNegocioException(
                    'El monto de un medio de pago tiene que ser mayor que cero. Un monto negativo es '
                    .'la reversión de un pago, y eso lo escribe la devolución, no el cobro.'
                );
            }
        }
    }

    /** El error del desajuste, con un mensaje distinto si falta plata (pago parcial) o si sobra (vuelto). */
    private function desajusteDeSaldo(Venta $venta, float $saldo, float $cobrado): ReglaDeNegocioException
    {
        if ($cobrado < $saldo) {
            return new ReglaDeNegocioException(
                "El cobro tiene que ser por el total: la venta {$venta->numeroFormateado()} tiene un "
                .'saldo de '.Importe::pesos($saldo).' y estás cargando '.Importe::pesos($cobrado)
                .'. Faltan '.Importe::pesos(round($saldo - $cobrado, 2))
                .'. Los cobros en cuotas o en dos veces no están contemplados en esta etapa.'
            );
        }

        return new ReglaDeNegocioException(
            "Estás cargando ".Importe::pesos($cobrado)." y la venta {$venta->numeroFormateado()} tiene "
            .'un saldo de '.Importe::pesos($saldo).'. El sistema no registra el vuelto: cargá lo que '
            .'vale la venta, no lo que el cliente puso sobre el mostrador.'
        );
    }

    /** El importe en centavos enteros, para comparar dos importes con `===`. */
    private function centavos(float|string $importe): int
    {
        return (int) round((float) $importe * 100);
    }
}