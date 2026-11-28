<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
/**
 * El formulario de ingreso a la administración. Entrar y salir van por la API (`POST` y `DELETE
 * /api/v1/sesion`), igual que la app: el formulario lo envía el módulo central y la credencial queda
 * en una cookie.
 */
class AuthController extends Controller
{
    /** La página de ingreso. */
    public function mostrarLogin(): View
    {
        return view('auth.login');
    }
}
