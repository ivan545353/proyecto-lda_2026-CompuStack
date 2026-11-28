<?php

namespace App\Http\Requests\Api;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\Rule;

/** Los filtros del listado de productos de la administración y de su impresión; uno inválido es 422. */
class ProductoFiltroRequest extends PaginadoRequest
{
    public const POR_PAGINA = 20;

    public const ESTADOS = ['activos', 'inactivos'];

    public const STOCK = ['disponible', 'agotado', 'critico', 'sin_proveedor'];

    private const FILTROS = ['q', 'categoria_id', 'marca_id', 'proveedor_id', 'estado', 'stock'];

    // Los recortes del buscador de compras: no son filtros de la pantalla.
    private const RECORTES = ['con_proveedor', 'excluir'];

    public function authorize(): bool
    {
        return $this->user()?->can('producto.ver') === true;
    }

    /** Sin sesión, 401 en lugar de 403. */
    protected function failedAuthorization(): void
    {
        if ($this->user() === null) {
            throw new AuthenticationException;
        }

        parent::failedAuthorization();
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'forma'        => ['nullable', Rule::in(['gestion'])],
            'q'            => ['nullable', 'string', 'max:100'],
            'categoria_id' => ['nullable', 'integer', 'min:1'],
            'marca_id'     => ['nullable', 'integer', 'min:1'],
            // Que exista: ignorarlo devolvería el catálogo entero.
            'proveedor_id' => ['nullable', 'integer', 'min:1', 'exists:proveedores,id'],
            'estado'       => ['nullable', Rule::in(self::ESTADOS)],
            'stock'        => ['nullable', Rule::in(self::STOCK)],
            'con_proveedor' => ['nullable', 'boolean'],
            'excluir'      => ['nullable', 'array', 'max:50'],
            'excluir.*'    => ['integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'q.max'            => 'La búsqueda puede tener hasta :max caracteres.',
            'categoria_id.*'   => 'La categoría no es válida.',
            'marca_id.*'       => 'La marca no es válida.',
            'proveedor_id.*'   => 'El proveedor no es válido.',
            'excluir.max'      => 'No se pueden excluir más de :max productos.',
            'estado.in'        => 'Ese estado no existe: activos o inactivos.',
            'stock.in'         => 'Ese filtro de stock no existe. Podés usar: '.implode(', ', self::STOCK).'.',
        ];
    }

    public function porPagina(): int
    {
        return $this->integer('por_pagina', self::POR_PAGINA);
    }

    /** Los filtros validados, sin la forma ni el paginado. */
    public function filtros(): array
    {
        return array_intersect_key($this->validated(), array_flip([...self::FILTROS, ...self::RECORTES]));
    }

    public function criterios(): array
    {
        return [
            'forma' => 'gestion',
            ...array_map(fn (string $clave) => $this->filled($clave) ? (string) $this->input($clave) : null, array_combine(self::FILTROS, self::FILTROS)),
            'con_proveedor' => $this->boolean('con_proveedor'),
            'excluir'       => array_map('intval', array_values((array) $this->input('excluir', []))),
        ];
    }
}
