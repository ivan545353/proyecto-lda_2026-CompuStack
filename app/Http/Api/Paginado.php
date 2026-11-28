<?php

namespace App\Http\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * La envoltura de todo listado de la API. Un listado pagina siempre, así la app tiene una sola forma
 * de leerlos. Una página después de la última devuelve `datos` vacío con sus metadatos, no 404.
 *
 * `criterios` devuelve lo que el servidor aplicó, ya normalizado, y siempre es un objeto: la app
 * descarta la respuesta que no coincide con su pantalla, y así una lenta no pisa a una más nueva. El
 * orden (que desempata siempre por `id`) lo arma quien construye el paginador.
 *
 * Las claves extra del sobre (`totales`, `conteos`…) entran por acá y no rearmando la respuesta con
 * `getData(true)`: decodificar como arreglo vuelve `{}` en `[]`.
 */
final class Paginado
{
    /**
     * @param  class-string<\Illuminate\Http\Resources\Json\JsonResource>  $resource
     * @param  array<string, mixed>  $criterios
     * @param  array<string, mixed>  $extra  claves que el listado suma al sobre, después de `criterios`
     */
    public static function respuesta(LengthAwarePaginator $pagina, string $resource, array $criterios, array $extra = []): JsonResponse
    {
        return response()->json([
            'datos'         => $resource::collection($pagina->getCollection())->resolve(),
            'pagina'        => $pagina->currentPage(),
            'por_pagina'    => $pagina->perPage(),
            'ultima_pagina' => $pagina->lastPage(),
            'total'         => $pagina->total(),
            'criterios'     => $criterios === [] ? new \stdClass : $criterios,
            ...$extra,
        ]);
    }
}
