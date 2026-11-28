<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Paginado;
use App\Http\Api\Recurso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FactorCostoRequest;
use App\Http\Requests\Api\PaginadoRequest;
use App\Http\Resources\Api\FactorCostoResource;
use App\Models\FactorCosto;
use App\Services\PrecioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/** Endpoints de los factores de costo. */
class FactorCostoController extends Controller
{
    public function __construct(private PrecioService $service)
    {
    }

    /** El listado, en el orden en que se aplican. */
    public function index(PaginadoRequest $request): JsonResponse
    {
        $pagina = FactorCosto::query()->ordenados()
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina());

        return Paginado::respuesta($pagina, FactorCostoResource::class, []);
    }

    /** Un factor. */
    public function show(FactorCosto $factor): JsonResponse
    {
        return Recurso::respuesta(new FactorCostoResource($factor));
    }

    /** Crea un factor (201). */
    public function store(FactorCostoRequest $request): JsonResponse
    {
        $factor = $this->service->guardarFactor($request->validated());

        return Recurso::respuesta(
            new FactorCostoResource($factor),
            201,
            "Factor «{$factor->nombre}» creado. Los precios ya calculados no lo tienen adentro hasta que recalcules.",
        );
    }

    /** Actualiza un factor. */
    public function update(FactorCostoRequest $request, FactorCosto $factor): JsonResponse
    {
        $factor = $this->service->guardarFactor($request->validated(), $factor);

        return Recurso::respuesta(
            new FactorCostoResource($factor),
            200,
            "Factor «{$factor->nombre}» actualizado. Los precios ya calculados no cambiaron.",
        );
    }

    /** Borra el factor. */
    public function destroy(FactorCosto $factor): JsonResponse
    {
        $id     = $factor->id;
        $nombre = $factor->nombre;

        $this->service->eliminarFactor($factor);

        return Recurso::respuesta(
            new JsonResource(['id' => $id, 'eliminado' => true]),
            200,
            "Factor «{$nombre}» eliminado. Los precios que ya lo tenían adentro no cambiaron.",
        );
    }
}
