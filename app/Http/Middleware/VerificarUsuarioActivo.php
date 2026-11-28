<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Corta la sesión de un usuario deshabilitado en su próximo pedido. Registrado en el grupo web, corre
 * en cada pedido: deshabilitar a alguien lo desconecta enseguida.
 */
class VerificarUsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && ! Auth::user()->activo) {
            return $this->cerrarSesion($request, 'Su cuenta fue deshabilitada.');
        }

        return $next($request);
    }

    /** Cierra la sesión, regenera el token CSRF y redirige con el motivo. */
    private function cerrarSesion(Request $request, string $motivo): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $motivo]);
    }
}