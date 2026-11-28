<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas públicas que la gestión también consulta con permiso, como el árbol de categorías. Identifica
 * al usuario si la credencial sirve; si no sirve, no es 401: el pedido sigue como visitante, porque la
 * app la manda igual. Lo que la gestión pide de más lo corta el permiso, con 403.
 */
class CredencialSiSirve
{
    public function handle(Request $request, Closure $next): Response
    {
        if (filled($request->header('Authorization'))) {
            $usuario = Auth::guard('sanctum')->user();

            if ($usuario !== null && $usuario->activo) {
                Auth::shouldUse('sanctum');
            }
        }

        return $next($request);
    }
}
