<?php

namespace App\Support\Api;

use App\Models\Producto;
use App\Support\Importe;

/** Arma la clave `precios` de un producto; quién la ve lo decide el Resource. */
final class Precios
{
    /**
     * Los dos precios del producto, cada uno con su texto.
     *
     * @return array{contado: array{importe: string, texto: string}, lista: array{importe: string, texto: string}} */
    public static function de(Producto $producto): array
    {
        return [
            'contado' => ['importe' => Importe::json($producto->precio_contado), 'texto' => TextosTienda::precio('contado')],
            'lista'   => ['importe' => Importe::json($producto->precio_lista), 'texto' => TextosTienda::precio('lista')],
        ];
    }
}
