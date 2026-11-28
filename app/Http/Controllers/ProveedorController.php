<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use Illuminate\View\View;

/** Pantallas de proveedores, sin datos: los pide `pantallas/proveedores.js` a la API. */
class ProveedorController extends Controller
{
    /** El listado. */
    public function index(): View
    {
        return view('proveedores.index');
    }

    /** El formulario de alta. */
    public function create(): View
    {
        return view('proveedores.form');
    }

    /** El formulario de edición, con el id del proveedor. */
    public function edit(Proveedor $proveedor): View
    {
        return view('proveedores.form', ['proveedorId' => $proveedor->id]);
    }
}
