<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

/**
 * Los parámetros de `GET /productos/{p}/proveedores`. El permiso depende de la forma: sin forma
 * (para compras) pide proveedor.ver; `comparador` y `disponibles` piden producto.editar.
 */
class ProveedoresDelProductoRequest extends PaginadoRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->forma() === null ? 'proveedor.ver' : 'producto.editar') === true;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'forma' => ['nullable', Rule::in(['comparador', 'disponibles'])],
        ];
    }

    public function forma(): ?string
    {
        $forma = $this->query('forma');

        return in_array($forma, ['comparador', 'disponibles'], true) ? $forma : null;
    }
}
