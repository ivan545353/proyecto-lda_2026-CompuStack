<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con un usuario autenticado por credencial, exige que su cuenta siga activa, en cada pedido: una
 * cuenta desactivada no sigue operando hasta que su credencial venza. Si no, 401 `sesion_invalida`.
 */
class VerificarCuentaActiva
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario !== null && ! $usuario->activo) {
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
