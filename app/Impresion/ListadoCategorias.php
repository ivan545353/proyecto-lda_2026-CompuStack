<?php

namespace App\Impresion;

use App\Models\Categoria;
use Illuminate\Database\Eloquent\Builder;

/** El listado imprimible de categorías, con sus subcategorías y productos. */
final class ListadoCategorias extends Listado implements ImprimiblePorEnlace
{
    private const ESTADOS = ['activas' => 'Activas', 'inactivas' => 'Inactivas'];

    public function permiso(): string
    {
        return 'categoria.ver';
    }

    /** La consulta del listado, la misma para la pantalla y para imprimir. */
    public function consulta(array $filtros): Builder
    {
        $padre = $filtros['parent_id'] ?? null;

        return Categoria::query()
            ->buscar($filtros['q'] ?? null)
            ->dePadre($padre)
            ->conEstado($filtros['estado'] ?? null)
            // `orden` sólo ordena entre hermanas.
            ->when(filled($padre), fn ($consulta) => $consulta->orderBy('orden'))
            ->orderBy('nombre');
    }

    public function titulo(): string
    {
        return 'Categorías';
    }

    public function archivo(): string
    {
        return 'categorias';
    }

    protected function sustantivo(): array
    {
        return ['categoría', 'categorías'];
    }

    public function relaciones(): array
    {
        return ['padre.padre.padre'];
    }

    public function conteos(): array
    {
        return ['hijas', 'productos'];
    }

    public function columnas(): array
    {
        return [
            new Columna('nombre', 'Categoría', fn (Categoria $categoria) => $categoria->nombre),
            new Columna('dentro_de', 'Dentro de', fn (Categoria $categoria) => $categoria->padre?->ruta),
            new Columna('estado', 'Estado', fn (Categoria $categoria) => $categoria->activo ? 'Activa' : 'Inactiva'),
            new Columna('subcategorias', 'Subcategorías', fn (Categoria $categoria) => $categoria->hijas_count,
                Columna::ENTERO),
            new Columna('productos', 'Productos', fn (Categoria $categoria) => $categoria->productos_count,
                Columna::ENTERO),
        ];
    }

    public function filtrosAplicados(array $filtros): array
    {
        $padre = $filtros['parent_id'] ?? null;

        return array_filter([
            'Búsqueda' => $filtros['q'] ?? null,
            'Mostrar'  => match (true) {
                $padre === 'raiz'            => 'Sólo las categorías principales',
                ctype_digit((string) $padre) => 'Subcategorías de '
                    .(Categoria::with('padre.padre')->find((int) $padre)?->ruta ?? 'una categoría que no existe'),
                default                      => null,
            },
            'Estado'   => self::ESTADOS[$filtros['estado'] ?? ''] ?? null,
        ]);
    }
}