<?php

namespace App\Http\Controllers;

use App\Models\Rol;
use Illuminate\View\View;

/**
 * Las pantallas de roles y permisos: sólo entregan la página; las operaciones van por la API. El
 * administrador ve y modifica qué hace cada rol sin que nadie recompile nada.
 */
class RolController extends Controller
{
    /** La página del listado; las filas las trae la API. */
    public function index(): View
    {
        return view('roles.index');
    }

    /** El formulario de alta. */
    public function create(): View
    {
        return view('roles.form');
    }

    // El binding da el 404 de un rol que no existe; el rol mismo no viaja en la página.
    public function edit(Rol $rol): View
    {
        return view('roles.form', ['rolId' => $rol->id]);
    }
}
