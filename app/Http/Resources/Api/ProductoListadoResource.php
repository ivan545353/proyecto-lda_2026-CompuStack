<?php

namespace App\Http\Resources\Api;

use App\Support\Api\Imagenes;
use App\Support\Api\Precios;
use App\Support\Api\TextosTienda;
use Illuminate\Http\Resources\Json\JsonResource;

/** Un producto en el listado de la tienda; los precios viajan sólo con `tienda.ver_precios`. */
class ProductoListadoResource extends JsonResource
{
    public function toArray($request): array
    {
        $disponibilidad = $this->disponibilidad();

        return [
            'id'                   => $this->id,
            'codigo'               => $this->codigo,
            'nombre'               => $this->nombre,
            'descripcion_breve'    => $this->descripcionBreve(),
            'imagen'               => Imagenes::url($this->imagenes[0] ?? null),
            'categoria'            => ['id' => $this->categoria->id, 'nombre' => $this->categoria->nombre],
            'es_novedad'           => $this->esNovedadMarcada(),
            'es_destacado'         => (bool) $this->destacado,
            'disponibilidad'       => $disponibilidad,
            'disponibilidad_texto' => TextosTienda::disponibilidad($disponibilidad),
            // Sin el permiso la clave no viaja, ni en null.
            'precios'              => $this->when(
                $request->user()?->can('tienda.ver_precios') === true,
                fn () => Precios::de($this->resource),
            ),
        ];
    }

    /** Si es novedad: la marca que dejó `Producto::paginaEnTienda` o, si no está, la calcula. */
    protected function esNovedadMarcada(): bool
    {
        return (bool) ($this->resource->getAttribute('es_novedad') ?? $this->esNovedad());
    }
}
