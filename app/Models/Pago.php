<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Pago: un movimiento de plata contra una venta. No se borra ni se edita: una devolución escribe otro pago,
 * de monto negativo, por el medio que elige quien devuelve. El formulario manda sólo el método y el monto;
 * el resto lo escribe el servidor. `fecha` es cuándo entró la plata; `created_at`, cuándo se escribió la fila.
 */
class Pago extends Model
{
    /** Métodos de cobro, con su texto para la pantalla. La clave es el valor del ENUM. */
    public const METODOS = [
        'efectivo'      => 'Efectivo',
        'transferencia' => 'Transferencia',
        'qr'            => 'QR',
        'mercadopago'   => 'Mercado Pago',
        'simulador'     => 'Simulador — no es cobro real',
    ];

    /**
     * Los que ofrece el cajero. `mercadopago` y `simulador` no: los escribe sólo la acreditación de un intento
     * de pasarela, después de que el proveedor confirmó el pago.
     */
    public const METODOS_EN_USO = ['efectivo', 'transferencia', 'qr'];

    protected $table = 'pagos';

    /** Lo único que manda el formulario: con qué se pagó y cuánto. */
    protected $fillable = ['metodo', 'monto'];


    protected function casts(): array
    {
        return [
            'monto'           => 'decimal:2',
            'comision'        => 'decimal:2',
            'neto_acreditado' => 'decimal:2',
            'cuotas'          => 'integer',
            'fecha'           => 'datetime',
        ];
    }

    /** Un pago no se borra: si la plata volvió, eso es otro pago. */
    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException(
                'Un pago no se borra: es un documento financiero. Lo que corresponde es registrar '
                .'la devolución, que escribe el pago en contra y deja los dos hechos a la vista.'
            );
        });
    }

    // ------------------------------------------------------------------
    // Relaciones
    // ------------------------------------------------------------------

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    /** El cajero que cobró, separado del vendedor (`ventas.usuario_id`); null si lo acreditó una pasarela. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /** El intento de pasarela que este pago acredita; null en el mostrador. */
    public function intentoPago(): BelongsTo
    {
        return $this->belongsTo(IntentoPago::class, 'intento_pago_id');
    }

    // ------------------------------------------------------------------
    // Lectura
    // ------------------------------------------------------------------

    /** El texto de pantalla del método. */
    public function metodoTexto(): string
    {
        return self::METODOS[$this->metodo] ?? $this->metodo;
    }
}