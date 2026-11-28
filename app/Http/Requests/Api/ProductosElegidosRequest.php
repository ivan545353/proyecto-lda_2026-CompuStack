<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Los sugeridos con que se abre el armador (`productos[]`, hasta un tope), o ninguno; una lista inválida es 422. */
class ProductosElegidosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // la ruta exige compra.crear
    }

    public function rules(): array
    {
        return [
            'productos'   => ['nullable', 'array', 'max:'.PedidoCompraRequest::MAXIMO_LINEAS],
            'productos.*' => ['integer', 'distinct', Rule::exists('productos', 'id')],
        ];
    }

    public function messages(): array
    {
        return [
            'productos.array'     => 'La lista de productos no es válida.',
            'productos.max'       => 'Un pedido no puede tener más de :max líneas.',
            'productos.*.integer' => 'Ese producto no es válido.',
            'productos.*.distinct' => 'Ese producto está elegido dos veces.',
            'productos.*.exists'  => 'Ese producto no existe.',
        ];
    }

    /**
     * Los ids pedidos, como enteros.
     *
     * @return array<int, int>
     */
    public function elegidos(): array
    {
        return array_map('intval', (array) ($this->validated('productos') ?? []));
    }
}
