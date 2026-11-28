<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Se va la columna que decía «un producto, un proveedor»: los proveedores de un
     * producto viven en la pivote `producto_proveedor`, que ya tiene los datos. Dejarla
     * sería tener dos fuentes para la misma pregunta.
     */
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            // La clave foránea se borra ANTES que la columna. MariaDB no permite
            // eliminar una columna que todavía participa de una restricción, y el
            // error que devuelve no nombra la clave: pide adivinar.
            $table->dropForeign(['proveedor_id']);
            $table->dropColumn('proveedor_id');
        });
    }

    /**
     * El rollback devuelve la columna, no los datos.
     *
     * Vuelve el esquema a como estaba —nullable, con su clave foránea y en su
     * posición—, pero los valores no se reconstruyen. Se podrían derivar de
     * `producto_proveedor` tomando el proveedor preferido de cada producto, y eso
     * es una migración de datos, no de esquema. Queda escrito en lugar de dar a
     * entender que `migrate:rollback` deja todo como estaba.
     */
    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->foreignId('proveedor_id')->nullable()->after('marca_id')
                ->constrained('proveedores')->nullOnDelete();
        });
    }
};