<?php

namespace App\Services;

use App\Models\Proveedor;
use Illuminate\Support\Facades\DB;

class ProveedorService
{
    /**
     * Tablas que referencian a un proveedor, con la columna que lo apunta. Se chequean acá y no en la
     * foreign key: una borraría en cascada en silencio y la otra fallaría con un error de integridad.
     */
    private const REFERENCIAS = [
        'producto_proveedor' => 'proveedor_id',
        'ordenes_compra'     => 'proveedor_id',
    ];

    /** Da de alta un proveedor. */
    public function crear(array $datos): Proveedor
    {
        return DB::transaction(fn () => Proveedor::create($this->camposDe($datos)));
    }

    /** Actualiza el proveedor y, si se desactiva y se pide, desactiva también sus productos. */
    public function actualizar(
        Proveedor $proveedor,
        array $datos,
        bool $desactivarProductos = false,
    ): Proveedor {
        return DB::transaction(function () use ($proveedor, $datos, $desactivarProductos) {
            $proveedor->update($this->camposDe($datos));

            // Por omisión los productos siguen activos y a la venta.
            if ($desactivarProductos && ! $proveedor->activo) {
                $proveedor->productos()->update(['productos.activo' => false]);

            }

            return $proveedor->fresh();
        });
    }

    /**
     * Borra el proveedor, o lo desactiva si está referenciado.
     *
     * @return bool  true si se borró la fila, false si sólo se desactivó
     */
    public function eliminar(Proveedor $proveedor): bool
    {
        if ($this->estaReferenciado($proveedor)) {
            $proveedor->update(['activo' => false]);

            return false;
        }

        DB::transaction(fn () => $proveedor->delete());

        return true;
    }

    /**
     * Los campos a escribir, enumerados uno por uno.
     *
     * @return array<string, mixed>
     */
    private function camposDe(array $datos): array
    {
        return [
            'razon_social' => $datos['razon_social'],
            'cuit'         => $datos['cuit'],
            'email'        => $datos['email'] ?? null,
            'telefono'     => $datos['telefono'] ?? null,
            'contacto'     => $datos['contacto'] ?? null,
            'canal_pedido' => $datos['canal_pedido'],

            // La dirección del portal sólo se guarda con ese canal.
            'portal_url' => $datos['canal_pedido'] === 'portal_externo'
                ? ($datos['portal_url'] ?? null)
                : null,

            'plazo_entrega_dias' => $datos['plazo_entrega_dias'],
            'activo'             => $datos['activo'],
        ];
    }

    private function estaReferenciado(Proveedor $proveedor): bool
    {
        foreach (self::REFERENCIAS as $tabla => $columna) {
            if (DB::table($tabla)->where($columna, $proveedor->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}