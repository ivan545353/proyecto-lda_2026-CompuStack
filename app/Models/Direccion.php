<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dirección habitual de un cliente, para envíos. Se va con el cliente y se administra con `cliente.editar`.
 * Un envío la copia, no la referencia. DireccionService garantiza que haya exactamente una predeterminada.
 */
class Direccion extends Model
{
    use HasFactory;

    /** Las 24 jurisdicciones del país: lista cerrada para validar y para armar el selector. */
    public const PROVINCIAS = [
        'Buenos Aires',
        'Ciudad Autónoma de Buenos Aires',
        'Catamarca',
        'Chaco',
        'Chubut',
        'Córdoba',
        'Corrientes',
        'Entre Ríos',
        'Formosa',
        'Jujuy',
        'La Pampa',
        'La Rioja',
        'Mendoza',
        'Misiones',
        'Neuquén',
        'Río Negro',
        'Salta',
        'San Juan',
        'San Luis',
        'Santa Cruz',
        'Santa Fe',
        'Santiago del Estero',
        'Tierra del Fuego',
        'Tucumán',
    ];

    protected $table = 'direcciones';

    protected $fillable = [
        'cliente_id', 'calle', 'numero', 'piso_depto',
        'codigo_postal', 'localidad', 'provincia', 'es_predeterminada',
    ];

    protected function casts(): array
    {
        return ['es_predeterminada' => 'boolean'];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /** La dirección en una línea, igual en el listado, el formulario y la confirmación de la baja. */
    public function resumen(): string
    {
        $calle = trim("{$this->calle} {$this->numero}");

        if (filled($this->piso_depto)) {
            $calle .= ", {$this->piso_depto}";
        }

        return "{$calle} — {$this->localidad}, {$this->provincia} ({$this->codigo_postal})";
    }
}