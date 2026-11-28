<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Recurso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DireccionRequest;
use App\Http\Resources\Api\DireccionResource;
use App\Models\Cliente;
use App\Models\Direccion;
use App\Services\DireccionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Endpoints de las direcciones de un cliente. La dirección se busca dentro de las del cliente de la ruta:
 * una ajena es 404. La lista viaja en la ficha del cliente.
 */
class DireccionController extends Controller
{
    public function __construct(private DireccionService $service)
    {
    }

    /** Da de alta una dirección (201); si es la primera, el mensaje dice que quedó predeterminada. */
    public function store(DireccionRequest $request, Cliente $cliente): JsonResponse
    {
        $direccion = $this->service->crear($cliente, $request->validated());

        return Recurso::respuesta(new DireccionResource($direccion), 201, $direccion->es_predeterminada
            ? 'Se agregó la dirección y quedó como predeterminada.'
            : 'Se agregó la dirección.');
    }

    /** Edita la dirección; si se quiso desmarcar la predeterminada, el mensaje dice que sigue siéndolo. */
    public function update(DireccionRequest $request, Cliente $cliente, int $direccion): JsonResponse
    {
        $modelo = $this->direccionDe($cliente, $direccion);

        // Se calcula ANTES de guardar: después el dato ya cambió.
        $seQuisoDesmarcar = $modelo->es_predeterminada && ! $request->boolean('es_predeterminada');

        $modelo = $this->service->actualizar($modelo, $request->validated());

        return Recurso::respuesta(new DireccionResource($modelo), 200, $seQuisoDesmarcar
            ? 'Se guardó la dirección. Sigue siendo la predeterminada: para cambiarla, marcá otra.'
            : 'Se guardó la dirección.');
    }

    /** Borra la dirección; si era la predeterminada, el mensaje dice cuál la reemplaza. */
    public function destroy(Cliente $cliente, int $direccion): JsonResponse
    {
        $modelo = $this->direccionDe($cliente, $direccion);
        $id     = $modelo->id;
        $era    = $modelo->es_predeterminada;

        $this->service->eliminar($modelo);

        $quedan = $cliente->direcciones()->exists();

        return Recurso::respuesta(new JsonResource(['id' => $id, 'eliminada' => true]), 200, $era && $quedan
            ? 'Se eliminó la dirección. La más antigua de las que quedaban pasó a ser la predeterminada.'
            : 'Se eliminó la dirección.');
    }

    /** La dirección, buscada dentro de las del cliente: una de otro cliente da 404. */
    private function direccionDe(Cliente $cliente, int $id): Direccion
    {
        return $cliente->direcciones()->findOrFail($id);
    }
}
