<?php

namespace App\Http\Requests\Api;

use App\Support\Importe;
use Illuminate\Foundation\Http\FormRequest;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Valida la edición de un borrador de orden de compra. `estado` y `total_estimado` están prohibidos: los
 * mueven la máquina de estados y las líneas.
 */
class OrdenCompraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // la ruta exige compra.editar
    }

    protected function prepareForValidation(): void
    {
        $lineas = $this->input('lineas');

        if (! is_array($lineas)) {
            return;
        }

        // Una fila vacía se descarta; con algo cargado se conserva, para que la validación diga qué le falta.
        $lineas = array_values(array_filter(
            $lineas,
            fn ($linea) => is_array($linea) && collect($linea)->contains(fn ($valor) => filled($valor)),
        ));

        // "25.000,50" pasa a "25000.50"; lo ambiguo queda sin tocar para que la regla lo rechace.
        foreach ($lineas as $indice => $linea) {
            if (array_key_exists('costo_unitario', $linea)) {
                $lineas[$indice]['costo_unitario'] = Importe::normalizar($linea['costo_unitario']);
            }
        }

        $this->merge(['lineas' => $lineas]);
    }

    public function rules(): array
    {
        return [
            'proveedor_id' => [
                'required', 'integer',
                Rule::exists('proveedores', 'id')->where('activo', true),
            ],

            'observaciones' => ['nullable', 'string', 'max:255'],

            'lineas'   => ['required', 'array', 'min:1', 'max:50'],
            'lineas.*' => ['array'],

            'lineas.*.producto_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('productos', 'id'),
                $this->loProvee(...),
            ],

            'lineas.*.cantidad_pedida' => ['required', 'integer', 'min:1', 'max:100000'],

            'lineas.*.costo_unitario' => ['required', 'numeric', 'min:0', 'max:9999999999'],

            'estado'         => ['prohibited'],
            'total_estimado' => ['prohibited'],
        ];
    }

    /** @var array<int, int>|null */
    private ?array $provistos = null;

    /**
     * Los productos que provee el proveedor de la orden, calculados una vez por petición.
     *
     * @return array<int, int>  producto_id => posición, para buscar con isset
     */
    private function provistos(): array
    {
        if ($this->provistos !== null) {
            return $this->provistos;
        }

        return $this->provistos = DB::table('producto_proveedor')
            ->where('proveedor_id', $this->integer('proveedor_id'))
            ->pluck('producto_id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();
    }

    /** Rechaza un producto que el proveedor de la orden no provee. */
    protected function loProvee(string $atributo, mixed $valor, Closure $fallar): void
    {
        if (! ctype_digit((string) $valor)) {
            return;   // la regla `integer` ya lo rechaza; no se encadenan dos errores
        }

        if (! array_key_exists((int) $valor, $this->provistos())) {
            $fallar('Ese proveedor no provee este producto. Cargalo en los proveedores del producto, o elegí otro.');
        }
    }

    public function messages(): array
    {
        return [
            'proveedor_id.required' => 'Elegí a qué proveedor se le hace el pedido.',
            'proveedor_id.exists'   => 'Ese proveedor no existe o está dado de baja: no se le pueden hacer pedidos nuevos.',

            'lineas.required' => 'La orden necesita al menos un producto.',
            'lineas.min'      => 'La orden necesita al menos un producto.',
            'lineas.max'      => 'Una orden no puede tener más de 50 productos. Dividila en dos pedidos.',

            'lineas.*.producto_id.required' => 'Elegí el producto de esta línea.',
            'lineas.*.producto_id.distinct' => 'Ese producto está cargado más de una vez. Dejá una sola línea con la cantidad total.',
            'lineas.*.producto_id.exists'   => 'Ese producto no existe.',

            'lineas.*.cantidad_pedida.required' => 'Escribí cuántas unidades se piden.',
            'lineas.*.cantidad_pedida.min'      => 'La cantidad pedida tiene que ser al menos 1.',

            'lineas.*.costo_unitario.required' => 'Escribí el costo unitario acordado.',
            'lineas.*.costo_unitario.numeric'  => 'El costo no se entiende. Escribilo como 25.000,50.',
            'lineas.*.costo_unitario.min'      => 'El costo no puede ser negativo.',

            'estado.prohibited'         => 'El estado de la orden lo decide el sistema.',
            'total_estimado.prohibited' => 'El total se calcula a partir de las líneas.',
        ];
    }

    public function attributes(): array
    {
        return [
            'proveedor_id'  => 'proveedor',
            'observaciones' => 'observaciones',
        ];
    }
}