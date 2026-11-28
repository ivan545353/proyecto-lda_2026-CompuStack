<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use Illuminate\View\View;

/** Pantallas del kardex y del ajuste de inventario, sin datos: los pide `pantallas/stock.js` a la API. */
class StockController extends Controller
{
    /** El kardex. */
    public function index(): View
    {
        return view('stock.index');
    }

    /** El formulario de ajuste de un producto, con su id. */
    public function crearAjuste(Producto $producto): View
    {
        return view('stock.ajuste', ['productoId' => $producto->id]);
    }
}
