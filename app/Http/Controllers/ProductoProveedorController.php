<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use Illuminate\View\View;

/** Pantallas de los proveedores de un producto, sin datos: los pide `pantallas/producto-proveedores.js`. */
class ProductoProveedorController extends Controller
{
    /** El comparador de proveedores del producto. */
    public function index(Producto $producto): View
    {
        return view('productos.proveedores', ['productoId' => $producto->id]);
    }

    /** La edición de un vínculo; un proveedor que no provee el producto da 404. */
    public function edit(Producto $producto, int $proveedor): View
    {
        $producto->proveedores()->findOrFail($proveedor);

        return view('productos.proveedor', ['productoId' => $producto->id, 'proveedorId' => $proveedor]);
    }
}
