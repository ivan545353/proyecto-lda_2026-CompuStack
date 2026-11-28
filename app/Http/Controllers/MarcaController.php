<?php

namespace App\Http\Controllers;

use App\Models\Marca;
use Illuminate\View\View;

/** Pantallas de marcas, sin datos: los pide `pantallas/marcas.js` a la API. */
class MarcaController extends Controller
{
    /** El listado. */
    public function index(): View
    {
        return view('marcas.index');
    }

    /** El formulario de alta. */
    public function create(): View
    {
        return view('marcas.form');
    }

    /** El formulario de edición, con el id de la marca. */
    public function edit(Marca $marca): View
    {
        return view('marcas.form', ['marcaId' => $marca->id]);
    }
}
