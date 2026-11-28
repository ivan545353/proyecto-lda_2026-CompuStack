<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe el sistema de gestión a los roles de ámbito 'gestion'. Va sólo en ese grupo de rutas. A
 * una cuenta de la tienda se le cierra la sesión en vez de redirigirla: la tienda es la app, y en la
 * web no hay adónde mandarla.
 */
class VerificarAmbitoGestion
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && ! Auth::user()->esDeGestion()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta no tiene acceso al sistema de gestión.',
            ]);
        }

        return $next($request);
    }
}