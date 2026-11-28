<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\View\View;

/**
 * Pantallas de direcciones de un cliente, sin datos: los pide `pantallas/direcciones.js` a la API. La dirección
 * se busca dentro de las del cliente y no por binding implícito, que la resolvería aunque fuera de otro.
 */
class DireccionController extends Controller
{
    /** El formulario de alta. */
    public function create(Cliente $cliente): View
    {
        return view('clientes.direccion', ['clienteId' => $cliente->id]);
    }

    /** El formulario de edición, con los ids; 404 si la dirección es de otro cliente. */
    public function edit(Cliente $cliente, int $direccion): View
    {
        $cliente->direcciones()->findOrFail($direccion);

        return view('clientes.direccion', ['clienteId' => $cliente->id, 'direccionId' => $direccion]);
    }
}
