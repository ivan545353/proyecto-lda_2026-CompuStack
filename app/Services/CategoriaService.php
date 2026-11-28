<?php

namespace App\Services;

use App\Models\Categoria;
use App\Support\Slug;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Collection;

/** Alta, edición y baja de categorías. */
class CategoriaService
{
    /** Crea la categoría con un slug único. */
    public function crear(array $datos): Categoria
    {
        return DB::transaction(fn () => Categoria::create([
            'parent_id' => $datos['parent_id'] ?? null,
            'nombre'    => $datos['nombre'],
            'slug'      => Slug::unicoPara(Categoria::class, $datos['nombre']),
            'orden'     => $datos['orden'],
            'activo'    => $datos['activo'],
        ]));
    }

    /**
     * Actualiza la categoría y la devuelve fresca. Con `$desactivarContenido`, si queda inactiva,
     * desactiva también su rama.
     */
    public function actualizar(Categoria $categoria, array $datos, bool $desactivarContenido = false): Categoria
    {
        return DB::transaction(function () use ($categoria, $datos, $desactivarContenido) {
            $cambioElNombre = $categoria->nombre !== $datos['nombre'];

            $categoria->update([
                'parent_id' => $datos['parent_id'] ?? null,
                'nombre'    => $datos['nombre'],
                'slug'      => $cambioElNombre
                    ? Slug::unicoPara(Categoria::class, $datos['nombre'], $categoria->id)
                    : $categoria->slug,
                'orden'     => $datos['orden'],
                'activo'    => $datos['activo'],
            ]);

            if ($desactivarContenido && ! $datos['activo']) {
                $this->desactivarRama($categoria);
            }

            return $categoria->fresh();
        });
    }

    /**
     * Borra la categoría, o la desactiva si tiene subcategorías o productos.
     *
     * @return bool  true si se borró la fila, false si sólo se desactivó
     */
    public function eliminar(Categoria $categoria): bool
    {
        if ($categoria->hijas()->exists() || $categoria->productos()->exists()) {
            $categoria->update(['activo' => false]);

            return false;
        }

        DB::transaction(fn () => $categoria->delete());

        return true;
    }

    /**
     * Las categorías que se pueden elegir como padre (null en el alta), ordenadas por ruta.
     * Excluye la propia, sus descendientes, las inactivas y las que pasarían la profundidad
     * máxima; el padre actual se ofrece aunque esté inactivo.
     *
     * @return Collection<int, Categoria>
     */
    public function padresPosibles(?Categoria $categoria = null): Collection
    {
        $excluir = $categoria ? [$categoria->id, ...$categoria->idsDescendientes()] : [];
        $altura  = $categoria?->alturaSubarbol() ?? 1;

        return Categoria::query()
            ->with('padre.padre')
            ->where(fn ($query) => $query
                ->where('activo', true)
                ->when($categoria?->parent_id, fn ($query, $padreActual) => $query->orWhere('id', $padreActual)))
            ->whereKeyNot($excluir)
            ->get()
            ->filter(fn (Categoria $opcion) => $opcion->nivelCargado() + $altura <= Categoria::PROFUNDIDAD_MAXIMA)
            ->sortBy('ruta', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** Desactiva la categoría, sus subcategorías y los productos de toda la rama. */
    private function desactivarRama(Categoria $categoria): void
    {
        $rama = [$categoria->id, ...$categoria->idsDescendientes()];

        Categoria::whereIn('id', $rama)->update(['activo' => false]);
        Producto::whereIn('categoria_id', $rama)->update(['activo' => false]);
    }
}