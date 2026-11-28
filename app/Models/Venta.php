<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use LogicException;

/** Venta: el documento comercial, del presupuesto a la entrega, del mostrador o de la tienda. */
class Venta extends Model
{
    use HasFactory;

    /** Estados, con su texto para la pantalla. La clave es el valor del ENUM. */
    public const ESTADOS = [
        'presupuesto'       => 'Presupuesto',
        'pendiente_pago'    => 'Pendiente de pago',
        'pagada'            => 'Pagada',
        'en_preparacion'    => 'En preparación',
        'despachada'        => 'Despachada',
        'lista_retiro'      => 'Lista para retirar',
        'entregada_parcial' => 'Entregada parcial',
        'entregada'         => 'Entregada',
        'cancelada'         => 'Cancelada',
        'devuelta_parcial'  => 'Devuelta parcial',
        'devuelta'          => 'Devuelta',
    ];

    // `pendiente_pago` está para que el cajero pueda filtrar los pedidos de la tienda.
    public const ESTADOS_EN_USO = [
        'presupuesto', 'pendiente_pago', 'pagada', 'entregada_parcial', 'entregada', 'cancelada', 'devuelta_parcial', 'devuelta',
    ];

    public const ESTADOS_VENDIDOS = [
        'pagada', 'en_preparacion', 'despachada', 'lista_retiro',
        'entregada_parcial', 'entregada', 'devuelta_parcial', 'devuelta',
    ];

    public const ESTADOS_SIN_COBRO = ['presupuesto', 'pendiente_pago', 'cancelada'];

    /** Filtros del listado por la situación del pago, con su texto. */
    public const FILTROS_PAGO = [
        'transferencia_en_revision' => 'Transferencias por revisar',
    ];

    /** Los valores del ENUM `canal`, con su texto para la pantalla. */
    public const CANALES = [
        'mostrador' => 'Mostrador',
        'online'    => 'Tienda online',
    ];

    protected $table = 'ventas';

    protected $fillable = ['cliente_id', 'usuario_id', 'observaciones'];

    protected $attributes = [
        'canal'        => 'mostrador',
        'estado'       => 'presupuesto',
        'modo_entrega' => 'retiro',
        'subtotal'     => 0,
        'descuento'    => 0,
        'costo_envio'  => 0,
        'total'        => 0,
    ];

    protected function casts(): array
    {
        return [
            'subtotal'    => 'decimal:2',
            'descuento'   => 'decimal:2',
            'costo_envio' => 'decimal:2',
            'total'       => 'decimal:2',
            'reserva_vence' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException(
                'Una venta no se borra: es un documento comercial. Lo que corresponde es cancelarla '
                .'antes de que exista comprobante, o devolverla después.'
            );
        });
    }

    // ------------------------------------------------------------------
    // Relaciones
    // ------------------------------------------------------------------

    /** Null significa consumidor final: la venta rápida de mostrador no identifica a nadie. */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** El vendedor. Separado del cajero que cobra, que vive en `pagos.usuario_id`. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(VentaLinea::class, 'venta_id');
    }
    
    /** Con qué se cobró. */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'venta_id');
    }

    /** Cada vez que mercadería de esta venta salió del local, con su comprobante. */
    public function entregas(): HasMany
    {
        return $this->hasMany(Entrega::class, 'venta_id')->orderBy('id');
    }


    /** El carrito de la tienda del que nació el pedido. */
    public function carrito(): BelongsTo
    {
        return $this->belongsTo(Carrito::class, 'carrito_id');
    }

    /** Cada intento de pagar el pedido por una pasarela. */
    public function intentosPago(): HasMany
    {
        return $this->hasMany(IntentoPago::class, 'venta_id');
    }

    /** Los comprobantes de transferencia que cargó el comprador. */
    public function comprobantesTransferencia(): HasMany
    {
        return $this->hasMany(ComprobanteTransferencia::class, 'venta_id');
    }

    /** ¿Cargó el comprobante? Con `withExists` ya leído no consulta: el listado no crece por pedido. */
    public function tieneComprobanteTransferencia(): bool
    {
        return (bool) ($this->comprobantes_transferencia_exists
            ?? $this->comprobantesTransferencia()->exists());
    }

    /** El último intento: decide el estado del pago. Relación, para leerlo una vez por pedido. */
    public function ultimoIntentoPago(): HasOne
    {
        return $this->hasOne(IntentoPago::class, 'venta_id')->latestOfMany('id');
    }

    /** Lo que salió del depósito por esta venta, con su fecha y su usuario. */
    public function movimientos(): MorphMany
    {
        return $this->morphMany(MovimientoStock::class, 'origen');
    }

    // ------------------------------------------------------------------
    // Lectura
    // ------------------------------------------------------------------

    /** El formato del número (V-00042), a partir del id. */
    public static function numeroDe(int|string $id): string
    {
        return 'V-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public function numeroFormateado(): string
    {
        return self::numeroDe($this->id);
    }

    public function estadoTexto(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

        public function esPresupuesto(): bool
    {
        return $this->estado === 'presupuesto';
    }

    public function sePuedeImprimir(): bool
    {
        return $this->estado !== 'cancelada';
    }

    /** El porcentaje de descuento que se cargó, derivado del monto. */
    public function descuentoPorcentaje(): float
    {
        $subtotal = (float) $this->subtotal;

        return $subtotal > 0
            ? round((float) $this->descuento * 100 / $subtotal, 2)
            : 0.0;
    }

    /** Cuánta plata quedó de esta venta, sumada en la base. */
    public function pagado(): float
    {
        return round((float) $this->pagos()->sum('monto'), 2);
    }

    /** Lo que falta cobrar; para validar un cobro, se lee con la venta bloqueada. */
    public function saldo(): float
    {
        return round((float) $this->total - $this->pagado(), 2);
    }
    
    /**
     * En qué situación está el pago del pedido, derivada de los datos. Es más fina que `estadoDelPago()`:
     * las tres formas de «pendiente» se dicen distinto.
     *
     * @return 'pagado'|'contado'|'falta_comprobante'|'esperando'|'en_revision'|'rechazado'|'falta_pagar'|'sin_cobrar'
     */
    public function situacionDelPago(): string
    {
        if (in_array($this->estado, self::ESTADOS_VENDIDOS, true)) {
            return 'pagado';
        }

        if ($this->estado === 'cancelada') {
            return 'sin_cobrar';
        }

        if ($this->medio_pago === 'contado') {
            return 'contado';
        }

        if ($this->medio_pago === 'transferencia') {
            return $this->tieneComprobanteTransferencia() ? 'en_revision' : 'falta_comprobante';
        }

        $ultimo = $this->ultimoIntentoPago;

        return match (true) {
            $ultimo === null                  => 'falta_pagar',
            $ultimo->estado === 'pendiente'   => 'esperando',
            $ultimo->aprobadoSinAcreditar()   => 'en_revision',
            $ultimo->estado === 'rechazado'   => 'rechazado',
            default                           => 'falta_pagar',   // vencido o con error
        };
    }

    /**
     * El estado del pago para el contrato, agrupando las situaciones.
     *
     * @return 'aprobado'|'pendiente'|'en_revision'|'rechazado'|'sin_cobrar'
     */
    public function estadoDelPago(): string
    {
        return match ($this->situacionDelPago()) {
            'pagado'                            => 'aprobado',
            'contado', 'falta_comprobante', 'esperando', 'falta_pagar' => 'pendiente',
            'en_revision'                       => 'en_revision',
            'rechazado'                         => 'rechazado',
            'sin_cobrar'                        => 'sin_cobrar',
        };
    }

    /** ¿Queda algo sin devolver? */
    public function tienePendientesDeDevolver(): bool
    {
        return $this->lineas->contains(
            fn (VentaLinea $linea) => $linea->cantidadPendienteDeDevolver() > 0
        );
    }

    /**
     * El único lugar que decide en qué estado queda una venta después de una entrega: del todo o en parte, salvo
     * que ya tuviera devoluciones, que no se borran al entregar lo que faltaba.
     */
    public function estadoDeEntrega(): string
    {
        if ($this->estado === 'devuelta_parcial') {
            return 'devuelta_parcial';
        }

        return $this->lineas->contains(fn (VentaLinea $linea) => $this->pendienteDeEntregar($linea) > 0)
            ? 'entregada_parcial'
            : 'entregada';
    }

    /**
     * Lo que falta entregar de una línea. En una venta devuelta en parte antes de que se registraran las
     * entregas no consta qué salió, así que no se ofrece entregar nada de esa línea.
     */
    public function pendienteDeEntregar(VentaLinea $linea): int
    {
        return $this->noConstaLoEntregado($linea) ? 0 : $linea->cantidadPendienteDeEntregar();
    }

    /** ¿Es una línea sin registro de entregas de una venta devuelta en parte? */
    public function noConstaLoEntregado(VentaLinea $linea): bool
    {
        return $this->estado === 'devuelta_parcial' && $linea->cantidad_entregada === null;
    }

    /**
     * Los renglones que piden más unidades de las que hay disponibles hoy. Un pedido con reserva
     * cuenta las suyas como propias: si no, avisaría faltantes de lo que él mismo retiene.
     *
     * @return Collection<int, VentaLinea>
     */
    public function faltantesDeStock(): Collection
    {
        $propias = $this->reserva_vence !== null;

        return $this->lineas
            ->filter(fn (VentaLinea $linea) => $linea->producto !== null
                && $linea->cantidad > $linea->producto->stock_disponible + ($propias ? $linea->cantidad : 0))
            ->values();
    }

    public function canalTexto(): string
    {
        return self::CANALES[$this->canal] ?? $this->canal;
    }

    public function esOnline(): bool
    {
        return $this->canal === 'online';
    }

    /** A quién se le vendió, para la pantalla y para el documento. */
    public function clienteTexto(): string
    {
        return $this->cliente?->razon_social ?? 'Sin identificar';
    }

    /** Clase del badge de estado. */
    public function estadoClase(): string
    {
        return match ($this->estado) {
            'presupuesto'    => 'text-bg-light border',
            'pendiente_pago' => 'text-bg-warning',
            'pagada', 'en_preparacion', 'despachada', 'lista_retiro' => 'text-bg-dark',
            'entregada'      => 'text-bg-success',
            'entregada_parcial', 'devuelta_parcial', 'devuelta' => 'text-bg-warning',
            'cancelada'      => 'text-bg-secondary',
            default          => 'text-bg-light border',
        };
    }

    // ------------------------------------------------------------------
    // Filtros
    //
    // Las columnas van calificadas con `ventas.`: `buscar()` arma una subconsulta
    // sobre `clientes`, y una columna sin calificar sería ambigua.
    // ------------------------------------------------------------------

    /** Busca por número de venta o por razón social del cliente. */
    public function scopeBuscar(Builder $query, ?string $texto): Builder
    {
        return $query->when(filled($texto), function (Builder $query) use ($texto) {
            $digitos = preg_replace('/\D/', '', (string) $texto);

            return $query->where(function (Builder $query) use ($texto, $digitos) {
                $query->whereHas('cliente', fn (Builder $cliente) => $cliente
                    ->where('razon_social', 'like', Like::contiene($texto)));

                if ($digitos !== '') {
                    $query->orWhere('ventas.id', (int) $digitos);
                }
            });
        });
    }

    /** Filtra por estado. */
    public function scopeConEstado(Builder $query, ?string $estado): Builder
    {
        return $query->when(
            array_key_exists((string) $estado, self::ESTADOS),
            fn (Builder $query) => $query->where('ventas.estado', $estado),
        );
    }

    public function scopeDeCliente(Builder $query, int|string|null $id): Builder
    {
        return $query->when(
            ctype_digit((string) $id),
            fn (Builder $query) => $query->where('ventas.cliente_id', (int) $id),
        );
    }

    /**
     * Los pedidos de la tienda de este cliente. No es `deCliente()`, que es un filtro del listado y sin valor
     * no filtra: éste siempre filtra.
     */
    public function scopeDelCliente(Builder $query, Cliente $cliente): Builder
    {
        return $query->where('ventas.cliente_id', $cliente->id)->where('ventas.canal', 'online');
    }

    /**
     * «Mis pedidos»: del más nuevo al más viejo, con el último intento y las unidades ya traídos. Sin ficha
     * de cliente, ninguno.
     */
    public static function paginaDelCliente(?Cliente $cliente, int $pagina, int $porPagina): LengthAwarePaginator
    {
        return ($cliente === null ? self::query()->whereKey([]) : self::delCliente($cliente))
            ->with('ultimoIntentoPago')
            ->withExists('comprobantesTransferencia')
            ->withSum('lineas as unidades', 'cantidad')
            ->orderByDesc('ventas.created_at')
            ->orderByDesc('ventas.id')
            ->paginate($porPagina, ['ventas.*'], 'pagina', $pagina);
    }

    /** Filtra por quién vendió, no por quién cobró. */
    public function scopeDeVendedor(Builder $query, int|string|null $id): Builder
    {
        return $query->when(
            ctype_digit((string) $id),
            fn (Builder $query) => $query->where('ventas.usuario_id', (int) $id),
        );
    }

    /** Pedidos por transferencia con comprobante y sin cobrar: lo que el local tiene que revisar. */
    public function scopeDePago(Builder $query, ?string $filtro): Builder
    {
        return $query->when(
            $filtro === 'transferencia_en_revision',
            fn (Builder $query) => $query->where('ventas.medio_pago', 'transferencia')
                ->where('ventas.estado', 'pendiente_pago')
                ->whereHas('comprobantesTransferencia'),
        );
    }

    /** Por canal; un valor fuera de la lista no filtra (la validación ya lo rechazó). */
    public function scopeDeCanal(Builder $query, ?string $canal): Builder
    {
        return $query->when(
            array_key_exists((string) $canal, self::CANALES),
            fn (Builder $query) => $query->where('ventas.canal', $canal),
        );
    }

    /** Desde la fecha de emisión, inclusive. */
    public function scopeDesde(Builder $query, ?string $fecha): Builder
    {
        return $query->when(
            filled($fecha) && strtotime($fecha) !== false,
            fn (Builder $query) => $query->whereDate('ventas.created_at', '>=', $fecha),
        );
    }

    /** Hasta la fecha de emisión, inclusive. */
    public function scopeHasta(Builder $query, ?string $fecha): Builder
    {
        return $query->when(
            filled($fecha) && strtotime($fecha) !== false,
            fn (Builder $query) => $query->whereDate('ventas.created_at', '<=', $fecha),
        );
    }
}