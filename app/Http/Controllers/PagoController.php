<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Support\MaquinaEstadosVenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** La pantalla de cobro de una venta; el cobro se registra por la API. */
class PagoController extends Controller
{
    /** La página del cobro; el saldo y los avisos llegan en la ficha, por la API. */
    public function create(Venta $venta): View|RedirectResponse
    {
        // La API vuelve a exigirlo al cobrar; esto es la red para una URL guardada en favoritos.
        if (! MaquinaEstadosVenta::puede($venta->estado, 'pagada')) {
            return redirect()->route('ventas.show', $venta)->with(
                'error',
                "La venta {$venta->numeroFormateado()} está «{$venta->estadoTexto()}» y en ese estado no "
                .'se cobra. Una venta se cobra una sola vez.',
            );
        }

        return view('ventas.cobro', ['venta' => $venta]);
    }
}
