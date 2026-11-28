<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocioException;
use App\Http\Api\Paginado;
use App\Http\Api\Recurso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AjusteMasivoRequest;
use App\Http\Requests\Api\PaginadoRequest;
use App\Http\Resources\Api\LoteAjusteResource;
use App\Http\Resources\Api\ProyeccionAjusteResource;
use App\Models\LoteAjuste;
use App\Services\AjusteMasivoService;
use Illuminate\Http\JsonResponse;

/**
 * Endpoints del ajuste masivo de precios y su historial. Si no hubo nada que cambiar, es 409: no se
 * escribió ningún lote.
 */
class AjusteMasivoController extends Controller
{
    public function __construct(private AjusteMasivoService $service)
    {
    }

    /** La vista previa: una página de «precio actual → nuevo», con los conteos del conjunto y el criterio; no escribe. */
    public function vistaPrevia(AjusteMasivoRequest $request): JsonResponse
    {
        $datos = $request->ajuste();

        $pagina = $this->service->consulta($datos)
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina())
            ->through(fn ($producto) => [
                'producto'   => $producto,
                'proyeccion' => $this->service->proyectar($producto, $datos),
            ]);

        return Paginado::respuesta($pagina, ProyeccionAjusteResource::class, [], [
            'conteos'        => $this->service->previsualizar($datos),
            'criterio_texto' => $this->service->criterioTexto($datos),
        ]);
    }

    /** Aplica el ajuste y devuelve el lote (201). */
    public function store(AjusteMasivoRequest $request): JsonResponse
    {
        $lote = $this->service->aplicar($request->ajuste(), $request->user());

        if ($lote === null) {
            throw new ReglaDeNegocioException(
                'El ajuste corrió y no cambió ningún precio: no hubo productos a los que '
                .'aplicarlo. Revisá el recorte, y si los que buscabas tienen el precio fijado '
                .'a mano, marcá la casilla para incluirlos.'
            );
        }

        $mensaje = "Ajuste aplicado a {$lote->alcanzados} producto(s). Se puede deshacer.";

        if ($lote->omitidos > 0) {
            $mensaje .= " Quedaron {$lote->omitidos} sin cambios, por no tener costo cargado o "
                .'porque el precio nuevo era el que ya tenían.';
        }

        return Recurso::respuesta(new LoteAjusteResource($lote->load(['usuario', 'revertido', 'reversion'])), 201, $mensaje);
    }

    /** El historial de lotes, del más nuevo al más viejo, con `reversible`: el único que se puede deshacer. */
    public function lotes(PaginadoRequest $request): JsonResponse
    {
        $ultimo     = LoteAjuste::ultimoReversible()?->load(['usuario', 'reversion', 'revertido']);
        $reversible = $ultimo?->id;

        $pagina = LoteAjuste::query()
            ->with(['usuario', 'reversion', 'revertido'])
            ->recientes()
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina());

        $pagina->getCollection()->each(fn (LoteAjuste $lote) => $lote->setAttribute('es_reversible', $lote->id === $reversible));

        return Paginado::respuesta($pagina, LoteAjusteResource::class, [], [
            'reversible' =>$ultimo === null ? null : (new LoteAjusteResource($ultimo->setAttribute('es_reversible', true)))->resolve(),
        ]);
    }

    /** Deshace el lote escribiendo otro (201); si no es el último reversible, 409. */
    public function deshacer(LoteAjuste $lote): JsonResponse
    {
        $reversion = $this->service->deshacer($lote, request()->user());

        if ($reversion === null) {
            throw new ReglaDeNegocioException(
                'No se devolvió ningún precio: todos los productos de ese ajuste cambiaron de '
                .'precio después, y devolverlos pisaría esos cambios. El ajuste sigue estando y '
                .'se puede volver a intentar.'
            );
        }

        $mensaje = "Se devolvieron los precios de {$reversion->alcanzados} producto(s).";

        if ($reversion->omitidos > 0) {
            $mensaje .= " Quedaron {$reversion->omitidos} sin devolver, porque su precio cambió "
                .'después del ajuste y devolverlo pisaría ese cambio.';
        }

        return Recurso::respuesta(new LoteAjusteResource($reversion->load(['usuario', 'revertido', 'reversion'])), 201, $mensaje);
    }
}
