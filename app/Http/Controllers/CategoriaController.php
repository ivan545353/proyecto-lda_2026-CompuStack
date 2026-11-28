<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use Illuminate\View\View;

/** Pantallas de categorías, sin datos: los pide `pantallas/categorias.js` a la API. */
class CategoriaController extends Controller
{
    /** El listado. */
    public function index(): View
    {
        return view('categorias.index');
    }

    /** El formulario de alta. */
    public function create(): View
    {
        return view('categorias.form');
    }

    /** El formulario de edición, con el id de la categoría. */
    public function edit(Categoria $categoria): View
    {
        return view('categorias.form', ['categoriaId' => $categoria->id]);
    }
}
