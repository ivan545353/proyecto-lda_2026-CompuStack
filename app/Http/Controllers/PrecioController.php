<?php

namespace App\Http\Controllers;

use App\Models\FactorCosto;
use App\Models\Impuesto;
use Illuminate\View\View;

/** Pantallas del módulo Precios, sin datos: los pide `pantallas/precios.js` a la API. */
class PrecioController extends Controller
{
    /** La configuración de precios. */
    public function index(): View
    {
        return view('precios.index');
    }

    /** El simulador. */
    public function simulador(): View
    {
        return view('precios.simulador');
    }

    /** El formulario de alta de un impuesto. */
    public function crearImpuesto(): View
    {
        return view('precios.impuesto');
    }

    /** El formulario de edición de un impuesto, con su id. */
    public function editarImpuesto(Impuesto $impuesto): View
    {
        return view('precios.impuesto', ['impuestoId' => $impuesto->id]);
    }

    /** El formulario de alta de un factor de costo. */
    public function crearFactor(): View
    {
        return view('precios.factor');
    }

    /** El formulario de edición de un factor de costo, con su id. */
    public function editarFactor(FactorCosto $factor): View
    {
        return view('precios.factor', ['factorId' => $factor->id]);
    }
}
