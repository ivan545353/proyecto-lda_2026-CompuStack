<?php

namespace App\Http\Controllers;

use App\Models\OrdenCompra;
use App\Support\MaquinaEstadosCompra;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Pantallas de órdenes de compra, sin datos: los pide `pantallas/compras.js` a la API. */
class CompraController extends Controller
{
    /** El listado. */
    public function index(): View
    {
        return view('compras.index');
    }

    /** Qué hay que reponer: la entrada al armador. */
    public function sugeridos(): View
    {
        return view('compras.sugeridos');
    }

    /** El armador de pedido: un borrador por proveedor. */
    public function armar(): View
    {
        return view('compras.pedido');
    }

    /** La ficha de la orden. */
    public function show(OrdenCompra $orden): View
    {
        return view('compras.show', ['orden' => $orden]);
    }

    /** La edición del borrador; si ya no es borrador, vuelve al listado. */
    public function edit(OrdenCompra $orden): View|RedirectResponse
    {
        if (! $orden->esEditable()) {
            return redirect()->route('compras.index')->with(
                'error',
                "La orden {$orden->numeroFormateado()} está «{$orden->estadoTexto()}» y ya no se puede modificar: "
                .'el monto quedó comprometido al aprobarla.'
            );
        }

        return view('compras.form', ['orden' => $orden]);
    }

    /** La recepción; si el estado no deja recibir, vuelve a la ficha. */
    public function recepcion(OrdenCompra $orden): View|RedirectResponse
    {
        if (! MaquinaEstadosCompra::puedeRecibir($orden->estado)) {
            return redirect()->route('compras.show', $orden)->with(
                'error',
                "La orden {$orden->numeroFormateado()} está «{$orden->estadoTexto()}» y no puede recibir "
                .'mercadería. Sólo se recibe contra una orden aprobada, enviada o parcialmente recibida.',
            );
        }

        return view('compras.recepcion', ['orden' => $orden]);
    }
}
