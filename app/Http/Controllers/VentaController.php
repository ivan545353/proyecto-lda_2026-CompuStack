<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use App\Models\Venta;
use App\Services\VentaService;
use App\Support\MaquinaEstadosVenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Las pantallas de ventas y presupuestos: sólo entregan la página; los datos y cada operación van por
 * `/api/v1/ventas`. Las guardias de estado son la red para una URL guardada: la API vuelve a exigirlo.
 */
class VentaController extends Controller
{
    public function __construct(private VentaService $service)
    {
    }

    /** La página del listado; las ventas y los vendedores llegan por la API. */
    public function index(): View
    {
        return view('ventas.index');
    }

    /** La página de la ficha; la venta llega por la API. */
    public function show(Venta $venta): View
    {
        return view('ventas.show', ['venta' => $venta]);
    }

    /** La página del alta del presupuesto, con el tope de descuento del usuario. */
    public function create(): View
    {
        return view('ventas.form', $this->armador(new Venta));
    }

    /** La página de la edición; sólo de un presupuesto. */
    public function edit(Venta $venta): View|RedirectResponse
    {
        if (! $venta->esPresupuesto()) {
            return redirect()->route('ventas.show', $venta)->with(
                'error',
                "La venta {$venta->numeroFormateado()} está «{$venta->estadoTexto()}» y ya no se puede "
                .'modificar: lo que se cobró no se corrige editando, se devuelve.',
            );
        }

        return view('ventas.form', $this->armador($venta));
    }

    /** La página de la entrega parcial; sólo si el estado la admite. */
    public function entrega(Venta $venta): View|RedirectResponse
    {
        if (! MaquinaEstadosVenta::puedeEntregarEnParte($venta->estado)) {
            return redirect()->route('ventas.show', $venta)->with(
                'error',
                "La venta {$venta->numeroFormateado()} está «{$venta->estadoTexto()}» y en ese estado no se "
                .'entrega en partes. Se entrega lo que se cobró y todavía no salió del local.',
            );
        }

        return view('ventas.entrega', ['venta' => $venta]);
    }

    /** La página de la devolución; sólo si el estado la admite. */
    public function devolucion(Venta $venta): View|RedirectResponse
    {
        if (! MaquinaEstadosVenta::puedeDevolver($venta->estado)) {
            return redirect()->route('ventas.show', $venta)->with(
                'error',
                "La venta {$venta->numeroFormateado()} está «{$venta->estadoTexto()}» y en ese estado no "
                .'se devuelve. Se devuelve lo que se cobró: un presupuesto se cancela.',
            );
        }

        return view('ventas.devolucion', ['venta' => $venta]);
    }

    /** Lo que el formulario necesita y no es de negocio: el tope del usuario y si hay algo que vender. */
    private function armador(Venta $venta): array
    {
        return [
            'venta'        => $venta,
            'hayProductos' => Producto::where('activo', true)->exists(),
            'tope'         => $this->service->topeDeDescuento(request()->user()),
        ];
    }
}
