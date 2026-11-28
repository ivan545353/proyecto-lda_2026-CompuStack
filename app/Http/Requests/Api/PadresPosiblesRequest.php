<?php

namespace App\Http\Requests\Api;

/** Los parámetros de los padres posibles: de una categoría existente (`categoria`) o de una nueva. */
class PadresPosiblesRequest extends PaginadoRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'categoria' => ['nullable', 'integer', 'exists:categorias,id'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'categoria.integer' => 'La categoría pedida no es válida.',
            'categoria.exists'  => 'La categoría pedida ya no existe.',
        ];
    }
}
