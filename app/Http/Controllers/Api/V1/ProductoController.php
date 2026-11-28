<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Paginado;
use App\Http\Api\Recurso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CatalogoRequest;
use App\Http\Requests\Api\ProductoFiltroRequest;
use App\Http\Requests\Api\ProductoRequest;
use App\Http\Resources\Api\ProductoFichaGestionResource;
use App\Http\Resources\Api\ProductoFichaResource;
use App\Http\Resources\Api\ProductoGestionResource;
use App\Http\Resources\Api\ProductoListadoResource;
use App\Impresion\ImpresionFirmada;
use App\Impresion\ListadoProductos;
use App\Models\Producto;
use App\Services\PrecioService;
use App\Services\ProductoService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** Endpoints de productos: el catálogo de la tienda y, con `forma=gestion`, el de la administración. */
class ProductoController extends Controller
{
    public function __construct(private ProductoService $service, private PrecioService $precios)
    {
    }

    /** El catálogo de la tienda o, con `forma=gestion`, el listado de la administración. */
    public function index(Request $request): JsonResponse
    {
        return $request->query('forma') === 'gestion'
            ? $this->listadoDeGestion(app(ProductoFiltroRequest::class))
            : $this->catalogo(app(CatalogoRequest::class));
    }

    /** La ficha de la tienda (sólo de un producto visible) o, con `forma=gestion`, la de la administración. */
    public function show(Request $request, string $producto): JsonResponse
    {
        if ($request->query('forma') !== 'gestion') {
            return Recurso::respuesta(new ProductoFichaResource(Producto::fichaEnTienda($producto)));
        }

        $request->user() ?? throw new AuthenticationException;
        Gate::authorize('producto.ver');

        return Recurso::respuesta(new ProductoFichaGestionResource(
            Producto::with(['categoria.padre.padre', 'marca', 'proveedores'])->findOrFail($producto),
        ));
    }

    /** Las alícuotas que admite el formulario, con la que el producto ya tenga aunque esté dada de baja. */
    public function opciones(Request $request): JsonResponse
    {
        $producto  = $request->filled('producto') ? Producto::findOrFail($request->integer('producto')) : null;
        $alicuotas = $this->service->opciones($producto)['alicuotas'];

        return Recurso::respuesta(new JsonResource([
            'alicuotas' => array_map(
                fn (string $valor, string $texto) => ['valor' => $valor, 'texto' => $texto],
                array_keys($alicuotas),
                $alicuotas,
            ),
        ]));
    }

    /** El enlace firmado para imprimir el listado en PDF o CSV. */
    public function impresion(ProductoFiltroRequest $request, ImpresionFirmada $impresion): JsonResponse
    {
        return Recurso::respuesta(new JsonResource(
            $impresion->enlace('productos', $request->filtros(), $request->query(), $request->user()),
        ));
    }

    /** Crea un producto con sus imágenes (201). */
    public function store(ProductoRequest $request): JsonResponse
    {
        $producto = $this->service->crear(
            $request->validated(),
            $request->file('imagenes', []),
            $request->ordenDeImagenes(),
            $request->user(),
        );

        return Recurso::respuesta($this->ficha($producto), 201, "Producto «{$producto->nombre}» creado.");
    }

    /** Actualiza un producto y sus imágenes. */
    public function update(ProductoRequest $request, Producto $producto): JsonResponse
    {
        $producto = $this->service->actualizar(
            $producto,
            $request->validated(),
            $request->file('imagenes', []),
            $request->ordenDeImagenes(),
            $request->user(),
        );

        return Recurso::respuesta($this->ficha($producto), 200, "Producto «{$producto->nombre}» actualizado.");
    }

    /** Recalcula el precio desde los factores; si es manual o no tiene costo, queda igual y el mensaje lo dice. */
    public function recalcular(Request $request, Producto $producto): JsonResponse
    {
        $resultado = $this->precios->recalcular($producto, $request->user());

        return Recurso::respuesta(
            new JsonResource([
                'id'        => $producto->id,
                'resultado' => $resultado,
                'aplicado'  => $resultado === PrecioService::APLICADO,
            ]),
            200,
            "«{$producto->nombre}»: ".PrecioService::RESULTADOS[$resultado],
        );
    }

    /** Borra o desactiva el producto y dice cuál de las dos. */
    public function destroy(Producto $producto): JsonResponse
    {
        $id      = $producto->id;
        $nombre  = $producto->nombre;
        $seBorro = $this->service->eliminar($producto);

        return Recurso::respuesta(
            new JsonResource(['id' => $id, 'eliminado' => $seBorro]),
            200,
            $seBorro
                ? "Producto «{$nombre}» eliminado."
                : "«{$nombre}» tiene stock o historial de movimientos: se desactivó en lugar de eliminarse.",
        );
    }

    /** Una página del catálogo de la tienda. */
    private function catalogo(CatalogoRequest $request): JsonResponse
    {
        $criterios = $request->criterios();

        // Ordenar por precio lo revela aunque no viaje: pide el permiso de verlo.
        if (in_array($criterios['orden'], Producto::ORDENES_CON_PRECIO, true)) {
            $request->user() ?? throw new AuthenticationException;
            Gate::authorize('tienda.ver_precios');
        }

        return Paginado::respuesta(
            Producto::paginaEnTienda($criterios, $request->pagina(), $request->porPagina()),
            ProductoListadoResource::class,
            $criterios,
        );
    }

    /** Una página del listado de la administración. */
    private function listadoDeGestion(ProductoFiltroRequest $request): JsonResponse
    {
        $pagina = app(ListadoProductos::class)->consulta($request->filtros())
            ->orderBy('id')
            ->with(['categoria.padre.padre', 'marca', 'proveedores'])
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina());

        return Paginado::respuesta($pagina, ProductoGestionResource::class, $request->criterios());
    }

    private function ficha(Producto $producto): ProductoFichaGestionResource
    {
        return new ProductoFichaGestionResource($producto->load(['categoria.padre.padre', 'marca', 'proveedores']));
    }
}
