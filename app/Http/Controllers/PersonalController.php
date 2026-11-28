<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\View\View;

/**
 * Las pantallas del personal: sólo entregan la página; las operaciones van por la API. Toda ruta que
 * recibe una persona pasa por `soloPersonal()`: una cuenta de la tienda no es de esta pantalla (404).
 */
class PersonalController extends Controller
{
    /** La página del listado; las filas las trae la API. */
    public function index(): View
    {
        return view('personal.index');
    }

    /** El formulario de alta. */
    public function create(): View
    {
        return view('personal.form');
    }

    /** El formulario de edición, con el id y nada más. */
    public function edit(User $usuario): View
    {
        return view('personal.form', ['usuarioId' => $this->soloPersonal($usuario)->id]);
    }

    /** La pantalla del cambio de rol, con el id y nada más. */
    public function editarRol(User $usuario): View
    {
        return view('personal.rol', ['usuarioId' => $this->soloPersonal($usuario)->id]);
    }

    /** Una cuenta de la tienda da 404: no es que no se pueda editar, es que esta pantalla no es la suya. */
    private function soloPersonal(User $usuario): User
    {
        abort_unless($usuario->esDeGestion(), 404);

        return $usuario;
    }
}
