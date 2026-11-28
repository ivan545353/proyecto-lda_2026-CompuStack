<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** El stock de un producto, con quién retiene lo reservado (pedidos y carritos). */
class StockProductoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'codigo'          => $this->codigo,
            'nombre'          => $this->nombre,
            'texto'           => $this->rotulo(),
            'activo'          => (bool) $this->activo,
            'stock'           => (int) $this->stock,
            'stock_reservado' => (int) $this->stock_reservado,
            'disponible'      => $this->stock_disponible,
            'stock_minimo'    => (int) $this->stock_minimo,
            'reservas'        => $this->whenHas('reservas'),
        ];
    }
}
