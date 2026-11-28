<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas que sirven a todos y mejoran con sesión (el catálogo: con sesión y permiso, trae los precios).
 * Sin `Authorization`, el pedido sigue como visitante. Con `Authorization` —sea o no `Bearer`— la
 * credencial tiene que servir: si no, 401 `sesion_invalida`, para que una credencial vencida no haga
 * desaparecer los precios sin explicación.
 */
class SesionOpcional
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! filled($request->header('Authorization'))) {
            return $next($request);
        }

        if (Auth::guard('sanctum')->user() === null) {
            throw new AuthenticationException;
        }

        // Para que `$request->user()` y `auth()->user()` lean este guard.
        Auth::shouldUse('sanctum');

        return $next($request);
    }
}
