<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

// Las páginas del ranking de vendedores y de los productos más vendidos: informes con su
// período, no avisos del panel. Las filas llegan por la API.
class InformeVentasController extends Controller
{
    public function vendedores(): View
    {
        return view('ventas.vendedores');
    }

    public function productos(): View
    {
        return view('ventas.productos');
    }
}
