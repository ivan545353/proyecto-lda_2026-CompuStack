<?php

namespace App\Http\Requests\Api;

use App\Services\VentaService;
use App\Support\Importe;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Valida el alta y la edición del presupuesto. Lo que el servidor decide —estado, totales, vendedor, precios—
 * está declarado `prohibited`, para rechazarlo en lugar de descartarlo en silencio. El tope de descuento se
 * valida acá, para que el error caiga en el campo, y otra vez en el servicio.
 */
class VentaRequest extends FormRequest
{
    /** @var array<int, int>|null */
    private ?array $aceptables = null;

    public function authorize(): bool
    {
        return true;   // la ruta exige venta.crear o venta.editar
    }

    protected function prepareForValidation(): void
    {
        // "7,5" → "7.5". `numeric` espera el punto, y en Argentina se escribe con
        // coma. Lo ambiguo llega sin tocar y la regla lo rechaza: nunca se adivina.
        if ($this->has('descuento_porcentaje')) {
            $this->merge([
                'descuento_porcentaje' => Importe::normalizar($this->input('descuento_porcentaje')),
            ]);
        }

        $lineas = $this->input('lineas');

        if (! is_array($lineas)) {
            return;
        }

        // Una fila completamente vacía es una fila que el usuario agregó y no usó: se
        // descarta. Si tiene **algo** cargado se conserva, para que la validación le
        // diga qué le falta en lugar de borrarle lo que escribió.
        $this->merge([
            'lineas' => array_values(array_filter(
                $lineas,
                fn ($linea) => is_array($linea) && collect($linea)->contains(fn ($valor) => filled($valor)),
            )),
        ]);
    }

    public function rules(): array
    {
        $tope = $this->tope();

        return [
            // Null es consumidor final, el caso más común del mostrador.
            'cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')],

            'descuento_porcentaje' => ['nullable', 'numeric', 'min:0', 'max:'.$tope],

            'observaciones' => ['nullable', 'string', 'max:255'],

            'lineas'   => ['required', 'array', 'min:1', 'max:50'],
            'lineas.*' => ['array'],

            'lineas.*.producto_id' => [
                'required', 'integer',
                // El mismo producto dos veces; el servicio lo vuelve a verificar, porque la base no tiene UNIQUE.
                'distinct',
                Rule::exists('productos', 'id'),
                $this->vendible(...),
            ],

            'lineas.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],

            // --- Lo que el servidor decide y nadie manda ---------------------
            'estado'       => ['prohibited'],
            'canal'        => ['prohibited'],
            'modo_entrega' => ['prohibited'],
            'usuario_id'   => ['prohibited'],
            'subtotal'     => ['prohibited'],
            'descuento'    => ['prohibited'],
            'costo_envio'  => ['prohibited'],
            'total'        => ['prohibited'],

            'lineas.*.precio_unitario'   => ['prohibited'],
            'lineas.*.alicuota_iva'      => ['prohibited'],
            'lineas.*.costo_unitario'    => ['prohibited'],
            'lineas.*.neto'              => ['prohibited'],
            'lineas.*.iva'               => ['prohibited'],
            'lineas.*.total'             => ['prohibited'],
            'lineas.*.cantidad_devuelta' => ['prohibited'],
        ];
    }

    /** El tope de descuento de quien está cargando, en porcentaje; lo decide el servicio. */
    private function tope(): float
    {
        return app(VentaService::class)->topeDeDescuento($this->user());
    }

    /**
     * Rechaza un producto que no se puede vender: tiene que estar activo, o ya estar en la venta que se edita,
     * para que dar de baja un producto no deje sin poder editar los presupuestos que lo mencionan.
     */
    protected function vendible(string $atributo, mixed $valor, Closure $fallar): void
    {
        if (! ctype_digit((string) $valor)) {
            return;   // la regla `integer` ya lo rechaza; no se encadenan dos errores
        }

        if (! array_key_exists((int) $valor, $this->aceptables())) {
            $fallar('Ese producto está dado de baja y no se puede vender. Elegí otro, o volvé a activarlo en el catálogo.');
        }
    }

    /**
     * Los productos que esta venta puede tener, de entre los que trae la petición, en una sola consulta.
     *
     * @return array<int, int>  producto_id => posición, para buscar con array_key_exists
     */
    private function aceptables(): array
    {
        if ($this->aceptables !== null) {
            return $this->aceptables;
        }

        $pedidos = collect((array) $this->input('lineas', []))
            ->pluck('producto_id')
            ->filter(fn ($id) => ctype_digit((string) $id))
            ->map(fn ($id) => (int) $id)
            ->unique();

        $activos = $pedidos->isEmpty()
            ? collect()
            : DB::table('productos')
                ->whereIn('id', $pedidos)
                ->where('activo', true)
                ->pluck('id')
                ->map(fn ($id) => (int) $id);

        $yaEstaban = $this->route('venta')?->lineas()->pluck('producto_id')->map(fn ($id) => (int) $id)
            ?? collect();

        return $this->aceptables = $activos->merge($yaEstaban)->flip()->all();
    }

    public function messages(): array
    {
        $tope = $this->tope();

        return [
            'cliente_id.exists' => 'Ese cliente no existe. Si es nuevo, cargalo primero en Clientes.',

            'descuento_porcentaje.numeric' => 'El descuento no se entiende. Escribilo como 10 o 7,5.',
            'descuento_porcentaje.min'     => 'El descuento no puede ser negativo: eso sería un recargo, y el recargo por tarjeta no lo calcula este sistema.',
            'descuento_porcentaje.max'     => "El descuento máximo que podés aplicar es del {$tope} %. Un descuento mayor lo tiene que cargar alguien con autorización para hacerlo.",

            'lineas.required' => 'La venta necesita al menos un producto.',
            'lineas.min'      => 'La venta necesita al menos un producto.',
            'lineas.max'      => 'Una venta no puede tener más de 50 productos.',

            'lineas.*.producto_id.required' => 'Elegí el producto de esta línea.',
            'lineas.*.producto_id.distinct' => 'Ese producto ya está cargado en otra línea. Dejá una sola, con la cantidad total.',
            'lineas.*.producto_id.exists'   => 'Ese producto no existe.',

            'lineas.*.cantidad.required' => 'Escribí cuántas unidades se venden.',
            'lineas.*.cantidad.min'      => 'La cantidad tiene que ser al menos 1. Si no se vende, quitá el renglón.',
            'lineas.*.cantidad.integer'  => 'La cantidad se escribe en unidades enteras.',

            'estado.prohibited'       => 'El estado de la venta lo decide el sistema, y se mueve con las acciones de la ficha.',
            'canal.prohibited'        => 'El canal lo decide el sistema: en la Etapa 1 todas las ventas son de mostrador.',
            'modo_entrega.prohibited' => 'La entrega es siempre retiro en el local: los envíos son de una etapa siguiente.',
            'usuario_id.prohibited'   => 'El vendedor es quien está usando el sistema, y no se elige.',
            'subtotal.prohibited'     => 'El subtotal se calcula a partir de las líneas.',
            'descuento.prohibited'    => 'El descuento se calcula a partir del porcentaje.',
            'costo_envio.prohibited'  => 'El costo de envío es de una etapa siguiente.',
            'total.prohibited'        => 'El total se calcula a partir de las líneas y el descuento.',

            'lineas.*.precio_unitario.prohibited'   => 'El precio lo lee el sistema del catálogo: nunca viene del formulario.',
            'lineas.*.alicuota_iva.prohibited'      => 'La alícuota de IVA sale del producto.',
            'lineas.*.costo_unitario.prohibited'    => 'El costo sale del producto.',
            'lineas.*.neto.prohibited'              => 'El neto se calcula a partir del precio y la alícuota.',
            'lineas.*.iva.prohibited'               => 'El IVA se calcula a partir del precio y la alícuota.',
            'lineas.*.total.prohibited'             => 'El total de la línea se calcula a partir del precio y la cantidad.',
            'lineas.*.cantidad_devuelta.prohibited' => 'Lo devuelto se registra con una devolución, no editando la venta.',
        ];
    }

    public function attributes(): array
    {
        return [
            'cliente_id'           => 'cliente',
            'descuento_porcentaje' => 'descuento',
            'observaciones'        => 'observaciones',
            'lineas'               => 'productos de la venta',
        ];
    }
}