<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use Illuminate\View\View;

/** Pantallas de productos, sin datos: los pide `pantallas/productos.js` a la API. */
class ProductoController extends Controller
{
    /** El listado. */
    public function index(): View
    {
        return view('productos.index');
    }

    /** El formulario de alta. */
    public function create(): View
    {
        return view('productos.form');
    }

    /** El formulario de edición, con el id del producto. */
    public function edit(Producto $producto): View
    {
        return view('productos.form', ['productoId' => $producto->id]);
    }
}
