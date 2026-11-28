<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Proveedor de mercadería: los productos que provee, sus órdenes de compra y por dónde se le pide. */
class Proveedor extends Model
{
    use HasFactory;

    /** Canales de pedido, con su texto para la pantalla; la clave es el valor del ENUM de la base. */
    public const CANALES = [
        'email'          => 'Correo electrónico',
        'portal_externo' => 'Portal del proveedor',
        'manual'         => 'Pedido manual',
    ];

    /** Dígitos mínimos para interpretar el texto buscado como un CUIT. */
    private const DIGITOS_MINIMOS_CUIT = 6;

    protected $table = 'proveedores';

    protected $fillable = [
        'razon_social', 'cuit', 'email', 'telefono', 'contacto',
        'canal_pedido', 'portal_url', 'plazo_entrega_dias', 'activo',
    ];

    protected function casts(): array
    {
        return [
            // Sin el cast, MariaDB devuelve el SMALLINT como string y una comparación estricta falla.
            'plazo_entrega_dias' => 'integer',
            'activo'             => 'boolean',
        ];
    }

    /** Los productos que provee, con el costo y el código de cada vínculo. */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'producto_proveedor', 'proveedor_id', 'producto_id')
            ->withPivot(['costo_ultimo', 'codigo_proveedor', 'es_preferido'])
            ->withTimestamps();
    }

    /** Las compras que se le hicieron. El historial de pedidos del proveedor. */
    public function ordenesCompra(): HasMany
    {
        return $this->hasMany(OrdenCompra::class, 'proveedor_id');
    }

    /** Cuántos productos activos tiene: los que tocaría la cascada de desactivación. */
    public function productosActivos(): int
    {
        // Calificado con la tabla: la consulta une el producto con la pivote.
        return $this->productos()->where('productos.activo', true)->count();
    }

    /** Texto del canal para la pantalla. Nunca se muestra el valor del ENUM. */
    public function canalPedidoTexto(): string
    {
        return self::CANALES[$this->canal_pedido] ?? $this->canal_pedido;
    }

    /** El CUIT como se lee en una factura (30-71234567-8); si no tiene once dígitos, tal cual está. */
    public function cuitFormateado(): string
    {
        return preg_match('/^\d{11}$/', (string) $this->cuit) === 1
            ? substr($this->cuit, 0, 2).'-'.substr($this->cuit, 2, 8).'-'.substr($this->cuit, 10)
            : (string) $this->cuit;
    }

    // ------------------------------------------------------------------
    // Filtros
    // ------------------------------------------------------------------

    /**
     * Busca por razón social, CUIT, contacto o correo. Con al menos 6 dígitos, también compara el CUIT sin
     * separadores; sin texto no filtra.
     */
    public function scopeBuscar(Builder $query, ?string $texto): Builder
    {
        return $query->when(filled($texto), function (Builder $query) use ($texto) {
            // Los comodines de LIKE son texto literal (ver App\Support\Like):
            // quien busca "100%" espera ese texto, no la tabla entera.
            $patron = Like::contiene($texto);

            $digitos = preg_replace('/\D/', '', (string) $texto);
            $esCuit  = strlen($digitos) >= self::DIGITOS_MINIMOS_CUIT;

            return $query->where(function (Builder $query) use ($patron, $digitos, $esCuit) {
                $query->where('razon_social', 'like', $patron)
                    ->orWhere('contacto', 'like', $patron)
                    ->orWhere('email', 'like', $patron);

                if ($esCuit) {
                    $query->orWhere('cuit', 'like', Like::contiene($digitos));
                }
            });
        });
    }

    /** Filtra por estado (activos o inactivos); vacío o desconocido no filtra. */
    public function scopeConEstado(Builder $query, ?string $estado): Builder
    {
        return match ($estado) {
            'activos'   => $query->where('activo', true),
            'inactivos' => $query->where('activo', false),
            default     => $query,
        };
    }

    /** Filtra por canal de pedido; uno que no está en CANALES no filtra. */
    public function scopeConCanal(Builder $query, ?string $canal): Builder
    {
        return $query->when(
            array_key_exists((string) $canal, self::CANALES),
            fn (Builder $query) => $query->where('canal_pedido', $canal),
        );
    }
}