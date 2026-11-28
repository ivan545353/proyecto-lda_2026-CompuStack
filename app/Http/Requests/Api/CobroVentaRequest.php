<?php

namespace App\Http\Requests\Api;

use App\Models\Pago;
use App\Support\Importe;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la forma del cobro: medios ofrecidos, montos positivos con dos decimales y sin medios repetidos. El
 * saldo no se valida acá: depende de pagos que otra petición puede estar escribiendo, y lo valida el servicio
 * con la venta bloqueada. Lo que decide el servidor está declarado `prohibited`.
 */
class CobroVentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // la ruta exige venta.cobrar
    }

    /** Normaliza los montos escritos con coma. */
    protected function prepareForValidation(): void
    {
        $pagos = $this->input('pagos');

        if (! is_array($pagos)) {
            return;
        }

        // No se descarta ninguna fila: `metodo` es un campo oculto y ninguna llega vacía. Las filas sin monto
        // las descarta el servicio, y una con un campo `prohibited` se sigue rechazando.
        $this->merge([
            'pagos' => array_map(
                function ($pago) {
                    if (! is_array($pago)) {
                        return $pago;
                    }

                    // En blanco es «por este medio no entró nada». "1.500,50" → "1500.50"; lo ambiguo llega sin
                    // tocar y la regla lo rechaza: nunca se adivina.
                    $pago['monto'] = filled($pago['monto'] ?? null)
                        ? Importe::normalizar($pago['monto'])
                        : null;

                    return $pago;
                },
                $pagos,
            ),
        ]);
    }

    public function rules(): array
    {
        return [
            // A lo sumo un renglón por medio ofrecido: acota una petición armada a mano.
            'pagos'   => ['required', 'array', 'min:1', 'max:'.count(Pago::METODOS_EN_USO)],
            'pagos.*' => ['array'],

            'pagos.*.metodo' => [
                'required', 'string',
                // Contra los ofrecidos: un cobro por una pasarela lo escribe sólo su acreditación.
                Rule::in(Pago::METODOS_EN_USO),
                'distinct',
            ],

            'pagos.*.monto' => [
                'nullable', 'numeric',
                'decimal:0,2',
                'min:0.01', 'max:9999999999',
            ],

            // --- Lo que el servidor decide o acredita el webhook ---------------
            'pagos.*.venta_id'        => ['prohibited'],
            'pagos.*.usuario_id'      => ['prohibited'],
            'pagos.*.fecha'           => ['prohibited'],
            'pagos.*.mp_payment_id'   => ['prohibited'],
            'pagos.*.mp_status'       => ['prohibited'],
            'pagos.*.comision'        => ['prohibited'],
            'pagos.*.neto_acreditado' => ['prohibited'],
            'pagos.*.cuotas'          => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'pagos.required' => 'Cargá el monto de al menos un medio de pago.',
            'pagos.min'      => 'Cargá el monto de al menos un medio de pago.',
            'pagos.max'      => 'Hay más medios de pago cargados que medios disponibles.',

            'pagos.*.metodo.required' => 'Falta el medio de pago de esta línea.',
            'pagos.*.metodo.in'       => 'Ese medio de pago no está disponible en esta etapa.',
            'pagos.*.metodo.distinct' => 'Ese medio de pago ya está cargado en otra línea. Dejá una sola, con el monto total.',

            'pagos.*.monto.numeric' => 'El monto no se entiende. Escribilo como 1500,50.',
            'pagos.*.monto.decimal' => 'El monto va con dos decimales como máximo.',
            'pagos.*.monto.min'     => 'El monto tiene que ser mayor que cero. Si por este medio no se cobró nada, dejá el campo vacío.',

            'pagos.*.venta_id.prohibited'        => 'La venta que se cobra la determina la pantalla, no el formulario.',
            'pagos.*.usuario_id.prohibited'      => 'El cajero es quien está usando el sistema, y no se elige.',
            'pagos.*.fecha.prohibited'           => 'La fecha del cobro la pone el sistema.',
            'pagos.*.mp_payment_id.prohibited'   => 'El identificador de Mercado Pago lo acredita el webhook, no el mostrador.',
            'pagos.*.mp_status.prohibited'       => 'El estado de Mercado Pago lo informa Mercado Pago.',
            'pagos.*.comision.prohibited'        => 'La comisión la informa el medio de pago, no el cajero.',
            'pagos.*.neto_acreditado.prohibited' => 'El neto acreditado lo informa el medio de pago, no el cajero.',
            'pagos.*.cuotas.prohibited'          => 'Las cuotas las informa el medio de pago, no el cajero.',
        ];
    }

    public function attributes(): array
    {
        return [
            'pagos'          => 'medios de pago',
            'pagos.*.metodo' => 'medio de pago',
            'pagos.*.monto'  => 'monto',
        ];
    }
}