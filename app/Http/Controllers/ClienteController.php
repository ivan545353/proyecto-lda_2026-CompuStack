<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\View\View;

/** Pantallas de clientes, sin datos: los pide `pantallas/clientes.js` a la API. */
class ClienteController extends Controller
{
    /** El listado. */
    public function index(): View
    {
        return view('clientes.index');
    }

    /** El formulario de alta. */
    public function create(): View
    {
        return view('clientes.form');
    }

    /** El formulario de edición, con el id del cliente. */
    public function edit(Cliente $cliente): View
    {
        return view('clientes.form', ['clienteId' => $cliente->id]);
    }
}
