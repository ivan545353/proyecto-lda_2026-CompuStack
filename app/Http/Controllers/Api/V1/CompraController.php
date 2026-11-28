<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Paginado;
use App\Http\Api\Recurso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\OrdenCompraFiltroRequest;
use App\Http\Requests\Api\OrdenCompraRequest;
use App\Http\Requests\Api\PaginadoRequest;
use App\Http\Requests\Api\PedidoCompraRequest;
use App\Http\Requests\Api\ProductosElegidosRequest;
use App\Http\Requests\Api\RecepcionCompraRequest;
use App\Http\Resources\Api\OrdenCompraFichaResource;
use App\Http\Resources\Api\OrdenCompraResource;
use App\Impresion\ImpresionFirmada;
use App\Impresion\ListadoCompras;
use App\Impresion\PedidoCompra;
use App\Models\OrdenCompra;
use App\Models\OrdenCompraLinea;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Support\Importe;
use Illuminate\Database\Eloquent\Collection;
use App\Services\CompraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;

/** Endpoints de órdenes de compra; cada escritura devuelve la ficha y un mensaje con qué cambió y qué sigue. */
class CompraController extends Controller
{
    public function __construct(private CompraService $service)
    {
    }

    /** El listado filtrado y paginado, de la más nueva a la más vieja. */
    public function index(OrdenCompraFiltroRequest $request, ListadoCompras $listado): JsonResponse
    {
        $pagina = $listado->consulta($request->validated())
            ->with('proveedor:id,razon_social')
            ->withCount('lineas')
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina());

        return Paginado::respuesta($pagina, OrdenCompraResource::class, $request->criterios());
    }

    /** El enlace firmado para imprimir el listado en PDF o CSV. */
    public function impresion(OrdenCompraFiltroRequest $request, ImpresionFirmada $impresion): JsonResponse
    {
        return Recurso::respuesta(new JsonResource(
            $impresion->enlace('compras', $request->validated(), $request->query(), $request->user()),
        ));
    }

    /** Los proveedores para elegir: todos para el filtro, o sólo los activos con `activos=1`. */
    public function proveedores(PaginadoRequest $request): JsonResponse
    {
        $request->validate(['activos' => ['nullable', 'boolean']], ['activos.boolean' => '«activos» es 1 o 0.']);

        $pagina = Proveedor::query()
            ->when($request->boolean('activos'), fn ($consulta) => $consulta->where('activo', true))
            ->orderBy('razon_social')
            ->orderBy('id')
            ->paginate($request->porPagina(), ['id', 'razon_social', 'activo'], 'pagina', $request->pagina())
            ->through(fn (Proveedor $proveedor) => [
                'id'           => $proveedor->id,
                'razon_social' => $proveedor->razon_social,
                'activo'       => (bool) $proveedor->activo,
            ]);

        return Paginado::respuesta($pagina, JsonResource::class, ['activos' => $request->boolean('activos')]);
    }

    /** La ficha: líneas, lo que entró y qué acciones admite su estado. */
    public function show(OrdenCompra $orden): JsonResponse
    {
        return Recurso::respuesta(new OrdenCompraFichaResource($this->conFicha($orden)));
    }

    /** El enlace firmado del pedido formal; sin aprobar, 409. */
    public function pdf(Request $request, OrdenCompra $orden, PedidoCompra $pedido): JsonResponse
    {
        return Recurso::respuesta(new JsonResource($pedido->enlace($orden, $request->user())));
    }

    /** El PDF del pedido, por el enlace firmado: la firma es la autorización. */
    public function descargarPdf(Request $request, OrdenCompra $orden, PedidoCompra $pedido): Response
    {
        return $pedido->descarga($orden, $request->query('pedido_por'));
    }

    /** Qué hay que reponer, paginado; el sobre suma `grupos`, `sin_proveedor` y, con el permiso, `estimado_pagina`. */
    public function sugeridos(PaginadoRequest $request): JsonResponse
    {
        $verCosto = $request->user()->can('precio.ver_costo');

        $pagina = Producto::query()
            ->paraReponer()
            ->conProveedorActivo()
            // proveedorParaReponer() y el costo del vínculo leen esta relación.
            ->with('proveedores')
            ->orderBy('codigo')
            ->orderBy('id')
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina());

        $productos = $pagina->getCollection();

        $grupos = $productos
            ->groupBy(fn (Producto $producto) => $producto->proveedorParaReponer()->id)
            ->map(fn (Collection $deUno) => [
                'proveedor' => [
                    'id'           => $deUno->first()->proveedorParaReponer()->id,
                    'razon_social' => $deUno->first()->proveedorParaReponer()->razon_social,
                ],
                'productos' => $deUno->pluck('id')->all(),
                ...($verCosto ? ['estimado' => Importe::json($this->estimadoDe($deUno))] : []),
            ])
            ->sortBy('proveedor.razon_social')
            ->values()
            ->all();

        $estimadoPagina = $verCosto ? Importe::json($this->estimadoDe($productos)) : null;

        $pagina->through(fn (Producto $producto) => $this->sugerido($producto, $verCosto));

        return Paginado::respuesta($pagina, JsonResource::class, [], [
            'grupos'        => $grupos,
            'sin_proveedor' => Producto::query()->sinProveedorParaReponer()->count(),
            ...($verCosto ? ['estimado_pagina' => $estimadoPagina] : []),
        ]);
    }

    /** Los sugeridos elegidos como renglones; los que ya no hacen falta no entran y `descartados` los cuenta. */
    public function armador(ProductosElegidosRequest $request): JsonResponse
    {
        $elegidos  = $request->elegidos();
        $sugeridas = $this->service->lineasSugeridas($elegidos);

        $productos   = Producto::whereIn('id', array_column($sugeridas, 'producto_id'))->get(['id', 'codigo', 'nombre'])->keyBy('id');
        $proveedores = Proveedor::whereIn('id', array_column($sugeridas, 'proveedor_id'))->get(['id', 'razon_social'])->keyBy('id');

        $lineas = array_map(fn (array $linea) => [
            'producto'        => $productos[$linea['producto_id']]->only(['id', 'codigo', 'nombre']),
            'proveedor'       => $proveedores[$linea['proveedor_id']]->only(['id', 'razon_social']),
            'cantidad_pedida' => (int) $linea['cantidad_pedida'],
            // El renglón propone el último costo.
            'costo_unitario'  => Importe::json($linea['costo_unitario']),
        ], $sugeridas);

        $descartados = count($elegidos) - count($sugeridas);

        $respuesta = Recurso::respuesta(new JsonResource($lineas));

        return $respuesta->setData([
            ...$respuesta->getData(true),
            'descartados'  => $descartados,
            'aviso'        => match (true) {
                $descartados === 0 => null,
                $descartados === 1 => 'Uno de los productos que elegiste ya no hace falta pedirlo: le cargaron stock o ya '
                    .'tiene un pedido en curso. No se agregó.',
                default => "{$descartados} de los productos que elegiste ya no hacen falta: les cargaron stock o "
                    .'ya tienen un pedido en curso. No se agregaron.',
            },
            'hay_pedibles' => Producto::query()->where('activo', true)->conProveedorActivo()->exists(),
        ]);
    }

    /** Guarda el pedido del armador: un borrador por proveedor (201). */
    public function store(PedidoCompraRequest $request): JsonResponse
    {
        $ordenes = $this->service->armarPedido($request->validated(), $request->user());
        $ordenes->each->loadCount('lineas');

        $detalle = $ordenes
            ->map(fn (OrdenCompra $orden) => "{$orden->numeroFormateado()} a {$orden->proveedor->razon_social}")
            ->implode(', ');

        $cuantos = $ordenes->count();

        return Recurso::respuesta(OrdenCompraResource::collection($ordenes), 201, $cuantos === 1
            ? "Se creó el pedido {$detalle}, en borrador. Hay que aprobarlo para poder enviarlo."
            : "Se crearon {$cuantos} pedidos en borrador: {$detalle}. Hay que aprobar cada uno para poder enviarlo.");
    }

    /** Registra una recepción total o parcial (201). */
    public function recibir(RecepcionCompraRequest $request, OrdenCompra $orden): JsonResponse
    {
        $datos    = $request->validated();
        $remito   = $datos['remito_numero'] ?? null;
        $unidades = collect($datos['cantidades'])->sum(fn ($cantidad) => (int) $cantidad);

        $orden = $this->service->recibir($orden, $datos['cantidades'], $request->user(), [
            'numero' => $remito,
            'fecha'  => $datos['remito_fecha'] ?? null,
        ]);

        $conRemito  = $remito === null ? '' : " con el remito {$remito}";
        $pendientes = $orden->lineas->sum(fn (OrdenCompraLinea $linea) => $linea->cantidadPendiente());

        return $this->ficha($orden, $pendientes === 0
            ? "Se registraron {$unidades} unidad(es){$conRemito} y la orden quedó recibida completa. Se actualizó el "
              .'stock, el costo promedio de cada producto y el último costo de este proveedor.'
            : "Se registraron {$unidades} unidad(es){$conRemito}. Quedan {$pendientes} pendientes, así que la orden "
              .'sigue parcial. Se actualizó el stock, el costo promedio y el último costo de este proveedor.',
            201);
    }

    /** Edita un borrador; si ya se aprobó, 409. */
    public function update(OrdenCompraRequest $request, OrdenCompra $orden): JsonResponse
    {
        $orden = $this->service->actualizarBorrador($orden, $request->validated());

        return $this->ficha($orden, "Orden {$orden->numeroFormateado()} actualizada.");
    }

    /** Aprueba la orden. */
    public function aprobar(Request $request, OrdenCompra $orden): JsonResponse
    {
        $orden = $this->service->aprobar($orden, $request->user());

        // Aprobar no envía nada, y eso no es evidente para quien recién apretó el botón.
        return $this->ficha($orden,
            "Orden {$orden->numeroFormateado()} aprobada: el monto quedó comprometido y las líneas "
            .'se congelaron. El próximo paso es hacerle llegar el pedido al proveedor y marcarla como enviada.',
        );
    }

    /** Marca la orden como enviada. */
    public function enviada(OrdenCompra $orden): JsonResponse
    {
        $orden = $this->service->marcarEnviada($orden);

        return $this->ficha($orden,
            "Orden {$orden->numeroFormateado()} marcada como enviada. Queda registrado que el pedido "
            .'salió y cuándo; el envío lo hiciste vos, el sistema sólo lo anota.',
        );
    }

    /** Cancela la orden. */
    public function cancelar(OrdenCompra $orden): JsonResponse
    {
        $orden = $this->service->cancelar($orden);

        return $this->ficha($orden,
            "Orden {$orden->numeroFormateado()} cancelada. No se pidió nada y no se movió stock.",
        );
    }

    /** Cierra la orden con lo que llegó. */
    public function cerrar(OrdenCompra $orden): JsonResponse
    {
        // Se cuenta antes de cerrar: el número es parte de lo que el mensaje explica.
        $pendientes = $orden->lineas->sum(fn (OrdenCompraLinea $linea) => $linea->cantidadPendiente());

        $orden = $this->service->cerrarIncompleta($orden);

        return $this->ficha($orden,
            "Orden {$orden->numeroFormateado()} cerrada con lo que llegó. Quedaron {$pendientes} unidad(es) "
            .'sin recibir, y las líneas lo siguen diciendo.',
        );
    }

    private function ficha(OrdenCompra $orden, string $mensaje, int $estado = 200): JsonResponse
    {
        return Recurso::respuesta(new OrdenCompraFichaResource($this->conFicha($orden)), $estado, $mensaje);
    }

    /** Carga de una vez lo que lee la ficha. */
    private function conFicha(OrdenCompra $orden): OrdenCompra
    {
        return $orden->load([
            'proveedor',
            'lineas.producto:id,codigo,nombre,activo',
            'usuarioCreo:id,nombre,apellido',
            'usuarioAprobo:id,nombre,apellido',
            'movimientos.usuario:id,nombre,apellido',
            'movimientos.producto:id,codigo,nombre',
            'movimientos.origen',
        ]);
    }

    /** Un renglón de los sugeridos; el costo, sólo con precio.ver_costo. */
    private function sugerido(Producto $producto, bool $verCosto): array
    {
        $proveedor = $producto->proveedorParaReponer();

        return [
            'id'                  => $producto->id,
            'codigo'              => $producto->codigo,
            'nombre'              => $producto->nombre,
            'disponible'          => $producto->stock_disponible,
            'stock_minimo'        => (int) $producto->stock_minimo,
            'cantidad_reposicion' => (int) $producto->cantidad_reposicion,
            'proveedor'           => ['id' => $proveedor->id, 'razon_social' => $proveedor->razon_social],
            ...($verCosto ? [
                'costo_ultimo' => $proveedor->pivot->costo_ultimo === null ? null : Importe::json($proveedor->pivot->costo_ultimo),
            ] : []),
        ];
    }

    /**
     * Lo que saldría pedir estos productos al último costo de cada proveedor; no se guarda, y se redondea una
     * sola vez, al final.
     *
     * @param  Collection<int, Producto>  $productos
     */
    private function estimadoDe(Collection $productos): float
    {
        return round($productos->sum(function (Producto $producto) {
            $costo = $producto->proveedorParaReponer()->pivot->costo_ultimo;

            return $producto->cantidad_reposicion * (float) ($costo ?? 0);
        }), 2);
    }
}
