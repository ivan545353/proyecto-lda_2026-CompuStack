<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
/**
 * Permiso: una acción nombrada del negocio. `clave` sigue el formato modulo.accion —venta.anular,
 * compra.aprobar— y es la cadena que se pasa a Gate y a @can. `modulo` es sólo el agrupador visual de
 * la pantalla de asignación.
 */
class Permiso extends Model
{
    use HasFactory;

    protected $table = 'permisos';

    protected $fillable = ['clave', 'modulo', 'descripcion'];

    /** Los roles que lo tienen. */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_permiso', 'permiso_id', 'rol_id');
    }
}
