<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el ajuste de inventario: el conteo físico (no la diferencia) y el motivo. `stock_esperado` es
 * el stock que mostró la pantalla, para detectar que otro lo movió mientras se contaba. `producto_id` y
 * `tipo` están prohibidos: el producto lo da la ruta y el tipo, el servicio.
 */
class AjusteStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // la ruta exige stock.ajustar
    }

    public function rules(): array
    {
        return [
            // El tope corta un error de tipeo antes de que llegue a la base.
            'stock_contado' => ['required', 'integer', 'min:0', 'max:1000000'],

            // Obligatorio: sin documento de origen, es lo único que explica el ajuste.
            'motivo' => ['required', 'string', 'min:3', 'max:255'],

            'stock_esperado' => ['required', 'integer', 'min:0'],

            'producto_id' => ['prohibited'],
            'tipo'        => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'stock_contado.required' => 'Escribí cuántas unidades contaste.',
            'stock_contado.integer'  => 'El conteo se escribe en unidades enteras.',
            'stock_contado.min'      => 'El conteo no puede ser negativo: no existen menos de cero unidades.',
            'stock_contado.max'      => 'Ese conteo parece un error de tipeo.',

            'motivo.required' => 'Escribí por qué cambió el stock: es lo único que lo explica, porque un ajuste no tiene comprobante.',
            'motivo.min'      => 'El motivo es demasiado corto para que se entienda después.',
            'motivo.max'      => 'El motivo no puede superar los 255 caracteres.',

            'stock_esperado.required' => 'Volvé a abrir el formulario: se perdió el stock de referencia.',

            'producto_id.prohibited' => 'El producto se toma de la pantalla, no del formulario.',
            'tipo.prohibited'        => 'El tipo de movimiento lo determina el sistema.',
        ];
    }

    public function attributes(): array
    {
        return [
            'stock_contado'  => 'conteo físico',
            'motivo'         => 'motivo',
            'stock_esperado' => 'stock de referencia',
        ];
    }
}