<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cuánto de lo devuelto de cada renglón no había salido del local: no se entrega más. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venta_lineas', function (Blueprint $table) {
            $table->unsignedInteger('cantidad_devuelta_sin_entregar')->default(0)->after('cantidad_entregada');
        });
    }

    public function down(): void
    {
        Schema::table('venta_lineas', function (Blueprint $table) {
            $table->dropColumn('cantidad_devuelta_sin_entregar');
        });
    }
};
