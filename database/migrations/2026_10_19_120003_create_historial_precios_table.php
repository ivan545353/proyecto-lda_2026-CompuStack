<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Qué precio tenía un producto, cuál pasó a tener, por qué y quién lo cambió.
 *
 * No se pisa un número: se escribe el hecho siguiente, y es lo que hace posible
 * deshacer un ajuste masivo.
 *
 * El ENUM de `motivo` declara desde ahora los valores del ajuste masivo: la tabla va a
 * crecer —una fila por cambio de precio—, y agregarle un valor después reescribiría una
 * tabla grande. `lote_id` entra después: una clave foránea nullable es un ADD COLUMN que
 * no reescribe nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historial_precios', function (Blueprint $table) {
            $table->id();

            // En cascada, no RESTRICT: si fuera RESTRICT, un producto que alguna
            // vez cambió de precio no se podría borrar nunca y ProductoService
            // perdería la baja física. Lo que retiene a un producto siguen siendo
            // las ventas, las órdenes de compra y el kardex.
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();

            // Null = lo cambió el sistema, no una persona. Mismo criterio que movimientos_stock.
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();

            $table->decimal('precio_contado_anterior', 12, 2);
            $table->decimal('precio_contado_nuevo', 12, 2);
            $table->decimal('precio_lista_anterior', 12, 2);
            $table->decimal('precio_lista_nuevo', 12, 2);

            $table->enum('motivo', ['alta', 'recalculo', 'manual', 'ajuste_masivo', 'deshacer']);

            // Sin updated_at: un hecho pasado no se edita.
            $table->timestamp('created_at')->nullable();

            // El historial se lee siempre de un producto y del más nuevo al más
            // viejo. Es el mismo par que `movimientos_stock`.
            $table->index(['producto_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_precios');
    }
};