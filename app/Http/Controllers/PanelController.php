<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Dos pantallas y dos permisos, uno por acción: entrar al panel propio es una
// cosa y ver el conjunto es otra. El Administrativo tiene sólo `panel.ver_global` y no
// vende, así que una sola ruta con `can:panel.ver_propio` lo dejaría afuera.
class PanelController extends Controller
{
    // A dónde va alguien al entrar, en orden de preferencia.
    private const DESTINOS = [
        'panel.ver_global' => 'panel.general',
        'panel.ver_propio' => 'panel',
        'venta.ver'        => 'ventas.index',
        'producto.ver'     => 'productos.index',
    ];

    // Lleva a quien entra a la primera pantalla que su rol puede ver. Apuntar derecho al
    // panel dejaría a un rol sin permiso de panel frente a un 403 sin navbar del que salir.
    public function inicio(Request $request): RedirectResponse
    {
        foreach (self::DESTINOS as $permiso => $ruta) {
            if ($request->user()->can($permiso)) {
                return redirect()->route($ruta);
            }
        }

        abort(403, 'Tu rol todavía no tiene ninguna pantalla asignada. Pedile a un administrador que revise sus permisos.');
    }

    // Las dos páginas: los números llegan por `GET /api/v1/panel` y `GET /api/v1/panel/general`.
    public function propio(): View
    {
        return view('panel.propio');
    }

    public function general(): View
    {
        return view('panel.general');
    }
}
