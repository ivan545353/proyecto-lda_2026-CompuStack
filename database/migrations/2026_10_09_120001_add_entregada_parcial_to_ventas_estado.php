<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agrega `entregada_parcial` a `ventas.estado`, en el orden del flujo y no al final: un
 * valor más en el ENUM reescribe la tabla, y con la tabla vacía eso no cuesta nada.
 *
 * `MODIFY COLUMN` a mano y no `->change()`: reemplaza la definición completa, así que se
 * repiten `NOT NULL` y el `DEFAULT` para que la columna no los pierda. El `down()` es la
 * misma operación con la lista anterior; sólo es seguro sin ventas en `entregada_parcial`.
 */
return new class extends Migration
{
    /** Los once, con `entregada_parcial` en el orden del flujo. */
    private const ONCE = [
        'presupuesto', 'pendiente_pago', 'pagada', 'en_preparacion',
        'despachada', 'lista_retiro', 'entregada_parcial', 'entregada',
        'cancelada', 'devuelta_parcial', 'devuelta',
    ];

    /** Los diez anteriores, tal como los declaró la migración de `ventas`. */
    private const DIEZ = [
        'presupuesto', 'pendiente_pago', 'pagada', 'en_preparacion',
        'despachada', 'lista_retiro', 'entregada', 'cancelada',
        'devuelta_parcial', 'devuelta',
    ];

    public function up(): void
    {
        $this->declarar(self::ONCE);
    }

    public function down(): void
    {
        $this->declarar(self::DIEZ);
    }

    /** @param  array<int, string>  $valores */
    private function declarar(array $valores): void
    {
        $lista = collect($valores)->map(fn (string $valor) => "'{$valor}'")->implode(', ');

        DB::statement(
            "ALTER TABLE ventas MODIFY COLUMN estado ENUM({$lista}) NOT NULL DEFAULT 'presupuesto'"
        );
    }
};