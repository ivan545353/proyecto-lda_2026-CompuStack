<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Paginado;
use App\Http\Api\Recurso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\MarcaFiltroRequest;
use App\Http\Requests\Api\MarcaRequest;
use App\Http\Resources\Api\MarcaResource;
use App\Impresion\ImpresionFirmada;
use App\Impresion\ListadoMarcas;
use App\Models\Marca;
use App\Services\MarcaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/** Endpoints de marcas. */
class MarcaController extends Controller
{
    public function __construct(private MarcaService $service)
    {
    }

    /** El listado filtrado y paginado, con la cantidad de productos de cada marca. */
    public function index(MarcaFiltroRequest $request, ListadoMarcas $listado): JsonResponse
    {
        $pagina = $listado->consulta($request->validated())
            ->orderBy('id')
            ->withCount('productos')
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina());

        return Paginado::respuesta($pagina, MarcaResource::class, $request->criterios());
    }

    /** El enlace firmado para imprimir el listado en PDF o CSV. */
    public function impresion(MarcaFiltroRequest $request, ImpresionFirmada $impresion): JsonResponse
    {
        return Recurso::respuesta(new JsonResource(
            $impresion->enlace('marcas', $request->validated(), $request->query(), $request->user()),
        ));
    }

    /** Una marca, con la cantidad de productos. */
    public function show(Marca $marca): JsonResponse
    {
        return Recurso::respuesta(new MarcaResource($marca->loadCount('productos')));
    }

    /** Crea una marca (201). */
    public function store(MarcaRequest $request): JsonResponse
    {
        $marca = $this->service->crear($this->datos($request), $request->file('logo'));

        return Recurso::respuesta(new MarcaResource($marca), 201, "Marca «{$marca->nombre}» creada.");
    }

    /** Actualiza una marca; el mensaje dice qué pasó con sus productos si se desactivó. */
    public function update(MarcaRequest $request, Marca $marca): JsonResponse
    {
        $activos     = $marca->productosActivos();
        $seDesactiva = $marca->activo && ! $request->boolean('activo');
        $enCascada   = $request->boolean('desactivar_productos') && ! $request->boolean('activo');

        $marca = $this->service->actualizar(
            $marca,
            $this->datos($request),
            $request->file('logo'),
            $request->boolean('quitar_logo'),
            $enCascada,
        );

        $mensaje = match (true) {
            ! $seDesactiva || $activos === 0 => "Marca «{$marca->nombre}» actualizada.",
            $enCascada => "«{$marca->nombre}» se desactivó junto con sus {$activos} producto(s).",
            default => "«{$marca->nombre}» se desactivó. Sus {$activos} producto(s) siguen activos y a la venta; la marca ya no se va a ofrecer para productos nuevos.",
        };

        return Recurso::respuesta(new MarcaResource($marca->loadCount('productos')), 200, $mensaje);
    }

    /** Borra o desactiva la marca y dice cuál de las dos. */
    public function destroy(Marca $marca): JsonResponse
    {
        $id      = $marca->id;
        $nombre  = $marca->nombre;
        $seBorro = $this->service->eliminar($marca);

        return Recurso::respuesta(
            new JsonResource(['id' => $id, 'eliminada' => $seBorro]),
            200,
            $seBorro
                ? "Marca «{$nombre}» eliminada."
                : "La marca «{$nombre}» tiene productos asociados: se desactivó en lugar de eliminarse.",
        );
    }

    /** @return array{nombre: string, activo: bool} */
    private function datos(MarcaRequest $request): array
    {
        return [
            'nombre' => (string) $request->validated('nombre'),
            'activo' => $request->boolean('activo'),
        ];
    }
}
