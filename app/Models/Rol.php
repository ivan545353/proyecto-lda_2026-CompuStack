<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
/**
 * Rol: el cargo de una persona y, con él, lo que puede hacer. `ambito` (gestion | tienda) decide a qué
 * aplicación entra el usuario y si le corresponde fila en `empleados` o en `clientes`. `es_sistema`
 * protege los roles base: sin esa bandera, alguien podría borrar el rol Administrador.
 */
class Rol extends Model
{
    use HasFactory;

    protected $table = 'roles';

    protected $fillable = ['nombre', 'descripcion', 'ambito', 'es_sistema'];

    protected function casts(): array
    {
        return ['es_sistema' => 'boolean'];
    }

    /** Los permisos del rol, vía rol_permiso. */
    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'rol_permiso', 'rol_id', 'permiso_id');
    }

    /** Los que tienen este rol. */
    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class, 'rol_id');
    }

    /** ¿El ámbito es de gestión? */
    public function esDeGestion(): bool
    {
        return $this->ambito === 'gestion';
    }
}
