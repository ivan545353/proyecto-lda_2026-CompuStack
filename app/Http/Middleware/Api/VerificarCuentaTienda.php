<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La frontera de las rutas propias de la tienda (perfil de cliente, carrito, pedidos online): una
 * cuenta de gestión no tiene nada de eso, y recibe el mismo 401 `sesion_invalida` de una credencial
 * que no sirve. Corre después de `VerificarCuentaActiva`; acá sólo se mira el ámbito.
 */
class VerificarCuentaTienda
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario !== null && $usuario->esDeGestion()) {
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
