<?php

namespace App\Http\Requests\Api;

use App\Support\Importe;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el alta y la edición del vínculo entre un producto y un proveedor. El producto lo da la
 * ruta, y en la edición también el proveedor: en el cuerpo están prohibidos. `costo_ultimo`,
 * `codigo_proveedor` y `es_preferido` tienen que venir, para que omitirlos no blanquee lo guardado.
 */
class ProductoProveedorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // las rutas exigen producto.editar
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('costo_ultimo')) {
            // "25.000,50" → "25000.50"; lo ambiguo llega sin tocar y lo rechaza la regla `numeric`.
            $merge['costo_ultimo'] = Importe::normalizar($this->input('costo_ultimo'));
        }

        if ($this->has('codigo_proveedor')) {
            $codigo = $this->input('codigo_proveedor');
            // Sólo se recorta: es el código del proveedor, y cambiarle la caja sería editar su dato.
            $merge['codigo_proveedor'] = is_string($codigo) ? trim($codigo) : $codigo;
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $producto  = $this->route('producto');
        $esEdicion = $this->route('proveedor') !== null;

        return [
            // En el alta el proveedor tiene que estar activo: vincularlo es preparar una compra.
            'proveedor_id' => $esEdicion
                ? ['prohibited']
                : [
                    'required', 'integer',
                    Rule::exists('proveedores', 'id')->where('activo', true),

                    // El servicio lo vuelve a revisar dentro del bloqueo, por si otra pestaña inserta el mismo par.
                    Rule::unique('producto_proveedor', 'proveedor_id')
                        ->where('producto_id', $producto->id),
                ],

            // `gt:0`: «no sé cuánto cobra» es vacío, no cero. El máximo es el de decimal(12,2).
            'costo_ultimo' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],

            'codigo_proveedor' => ['present', 'nullable', 'string', 'max:40'],

            'es_preferido' => ['required', 'boolean'],

            'producto_id' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'proveedor_id.required'   => 'Elegí el proveedor.',
            'proveedor_id.exists'     => 'Ese proveedor no existe o está dado de baja: no se le pueden cargar productos nuevos.',
            'proveedor_id.unique'     => 'Ese proveedor ya está cargado para este producto. Editá el vínculo que ya existe.',
            'proveedor_id.prohibited' => 'El proveedor de este vínculo no se cambia. Quitalo y cargá el otro.',

            'costo_ultimo.present' => 'Falta el costo. Dejalo vacío si todavía no lo sabés.',
            'costo_ultimo.numeric' => 'El costo no se entiende. Escribilo como 25.000,50.',
            'costo_ultimo.decimal' => 'El costo lleva como máximo dos decimales.',
            'costo_ultimo.gt'      => 'El costo tiene que ser mayor que cero. Si todavía no lo sabés, dejalo vacío.',

            'codigo_proveedor.present' => 'Falta el código del proveedor. Dejalo vacío si no lo usás.',
            'codigo_proveedor.max'     => 'El código del proveedor no puede tener más de 40 caracteres.',

            'producto_id.prohibited' => 'El vínculo pertenece al producto de esta pantalla.',
            'es_preferido.required'  => 'Falta indicar si se le pide la reposición a este proveedor.',
        ];
    }

    public function attributes(): array
    {
        return [
            'proveedor_id'     => 'proveedor',
            'costo_ultimo'     => 'costo',
            'codigo_proveedor' => 'código del proveedor',
            'es_preferido'     => 'proveedor preferido',
        ];
    }
}