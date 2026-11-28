<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * La cuenta propia del usuario que está usando el sistema. El cambio de contraseña va por
 * `PUT /api/v1/yo/contrasena`, que rota la credencial.
 */
class CuentaController extends Controller
{
    /** El formulario, sin datos: el correo lo trae el JS de /yo. */
    public function editarPassword(): View
    {
        return view('cuenta.password');
    }
}
