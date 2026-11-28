<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

/** Los filtros del listado de marcas; uno inválido es 422. */
class MarcaFiltroRequest extends PaginadoRequest
{
    public const POR_PAGINA = 15;

    public const ESTADOS = ['activas', 'inactivas'];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'q'      => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::in(self::ESTADOS)],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'q.max'     => 'La búsqueda puede tener hasta :max caracteres.',
            'estado.in' => 'Ese estado no existe: activas o inactivas.',
        ];
    }

    /** De a 15 por omisión. */
    public function porPagina(): int
    {
        return $this->integer('por_pagina', self::POR_PAGINA);
    }

    /** Los filtros aplicados, normalizados. */
    public function criterios(): array
    {
        return [
            'q'      => $this->filled('q') ? (string) $this->input('q') : null,
            'estado' => $this->filled('estado') ? (string) $this->input('estado') : null,
        ];
    }
}
