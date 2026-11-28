<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Paginado;
use App\Http\Api\Recurso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ImpuestoRequest;
use App\Http\Requests\Api\PaginadoRequest;
use App\Http\Resources\Api\ImpuestoResource;
use App\Models\Impuesto;
use App\Services\PrecioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/** Endpoints de impuestos. */
class ImpuestoController extends Controller
{
    public function __construct(private PrecioService $service)
    {
    }

    /** El listado en el orden del desglose, con cuántos productos usan cada alícuota. */
    public function index(PaginadoRequest $request): JsonResponse
    {
        $pagina = Impuesto::query()->conUso()->ordenados()
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina());

        return Paginado::respuesta($pagina, ImpuestoResource::class, []);
    }

    /** Un impuesto, con cuántos productos lo usan. */
    public function show(Impuesto $impuesto): JsonResponse
    {
        return Recurso::respuesta(new ImpuestoResource($this->conUso($impuesto)));
    }

    /** Crea un impuesto (201). */
    public function store(ImpuestoRequest $request): JsonResponse
    {
        $impuesto = $this->service->guardarImpuesto($request->validated());

        return Recurso::respuesta(
            new ImpuestoResource($this->conUso($impuesto)),
            201,
            "Impuesto «{$impuesto->nombre}» creado. Los precios ya calculados no lo tienen adentro hasta que recalcules.",
        );
    }

    /** Actualiza un impuesto; el alcance no cambia. */
    public function update(ImpuestoRequest $request, Impuesto $impuesto): JsonResponse
    {
        $impuesto = $this->service->guardarImpuesto($request->validated(), $impuesto);

        return Recurso::respuesta(
            new ImpuestoResource($this->conUso($impuesto)),
            200,
            "Impuesto «{$impuesto->nombre}» actualizado. Los precios ya calculados no cambiaron.",
        );
    }

    /** Borra o desactiva el impuesto y dice cuál de las dos. */
    public function destroy(Impuesto $impuesto): JsonResponse
    {
        $id      = $impuesto->id;
        $nombre  = $impuesto->nombre;
        $seBorro = $this->service->eliminarImpuesto($impuesto);

        return Recurso::respuesta(
            new JsonResource(['id' => $id, 'eliminado' => $seBorro]),
            200,
            $seBorro
                ? "Impuesto «{$nombre}» eliminado."
                : "«{$nombre}» es la alícuota de productos del catálogo: se desactivó en lugar de eliminarse.",
        );
    }

    /** El impuesto con el mismo conteo de uso que la fila del listado. */
    private function conUso(Impuesto $impuesto): Impuesto
    {
        return Impuesto::query()->conUso()->findOrFail($impuesto->id);
    }
}
