<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Pantallas del ajuste masivo, sin datos: los pide `pantallas/ajuste-masivo.js` a la API. */
class AjusteMasivoController extends Controller
{
    /** El formulario del ajuste. */
    public function index(): View
    {
        return view('precios.ajuste');
    }

    /** El historial de lotes. */
    public function lotes(): View
    {
        return view('precios.lotes');
    }
}
