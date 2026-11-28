<?php

namespace App\Http\Requests\Api;

use App\Models\Pago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida una devolución: cuántas unidades vuelven de cada línea (las que no vuelven, en cero), el medio por
 * el que vuelve la plata y el motivo. El tope de cada línea y que sea de esta venta los valida el servicio,
 * con la venta bloqueada. El monto y el estado los calcula el servidor: están declarados `prohibited`.
 */
class DevolucionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // la ruta exige venta.anular
    }

    public function rules(): array
    {
        return [
            'cantidades'   => ['required', 'array', 'min:1'],
            'cantidades.*' => ['nullable', 'integer', 'min:0', 'max:100000'],

            'metodo' => ['required', 'string', Rule::in(Pago::METODOS_EN_USO)],

            // Por qué el cliente lo trajo de vuelta; va a cada movimiento de reingreso del kardex.
            'motivo' => ['nullable', 'string', 'max:255'],

            // --- Lo que el servidor decide y nadie manda ---------------------
            'monto'  => ['prohibited'],
            'estado' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'cantidades.required' => 'No llegó ninguna cantidad para devolver.',
            'cantidades.*.integer' => 'Las unidades que vuelven se escriben en números enteros.',
            'cantidades.*.min'     => 'Las unidades que vuelven no pueden ser negativas. Si de ese producto no vuelve nada, dejalo en cero.',
            'cantidades.*.max'     => 'Esa cantidad parece un error de tipeo.',

            'metodo.required' => 'Indicá por qué medio vuelve la plata.',
            'metodo.in'       => 'Ese medio de pago no está disponible en esta etapa.',

            'motivo.max' => 'El motivo no puede pasar de 255 caracteres.',

            'monto.prohibited'  => 'Cuánta plata vuelve lo calcula el sistema a partir de lo que se devuelve.',
            'estado.prohibited' => 'Que la devolución sea parcial o total lo decide cuánto se devolvió, no el operador.',
        ];
    }

    public function attributes(): array
    {
        return [
            'cantidades' => 'unidades que se devuelven',
            'metodo'     => 'medio por el que vuelve la plata',
            'motivo'     => 'motivo',
        ];
    }
}