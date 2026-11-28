<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Paginado;
use App\Http\Api\Recurso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CategoriaFiltroRequest;
use App\Http\Requests\Api\CategoriaRequest;
use App\Http\Requests\Api\PadresPosiblesRequest;
use App\Http\Resources\Api\CategoriaFichaGestionResource;
use App\Http\Resources\Api\CategoriaGestionResource;
use App\Http\Resources\Api\CategoriaResource;
use App\Impresion\ImpresionFirmada;
use App\Impresion\ListadoCategorias;
use App\Models\Categoria;
use App\Services\CategoriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/** Endpoints de categorías: el árbol de la tienda y la administración del catálogo. */
class CategoriaController extends Controller
{
    // Tres niveles: la ruta del padre de una nieta llega a la raíz sin una consulta por fila.
    private const RAMA = 'padre.padre.padre';

    public function __construct(private CategoriaService $service)
    {
    }

    /** El árbol visible de la tienda o, con `forma=lista`, el listado paginado de la administración. */
    public function index(CategoriaFiltroRequest $request, ListadoCategorias $listado): JsonResponse
    {
        if (! $request->esLista()) {
            return Paginado::respuesta(
                Categoria::arbolEnTienda($request->pagina(), $request->porPagina()),
                CategoriaResource::class,
                [],
            );
        }

        $pagina = $listado->consulta($request->validated())
            ->when($request->boolean('con_hijas'), fn ($consulta) => $consulta->has('hijas'))
            ->orderBy('id')
            ->with(self::RAMA)
            ->withCount(['hijas', 'productos'])
            ->paginate($request->porPagina(), ['*'], 'pagina', $request->pagina());

        return Paginado::respuesta($pagina, CategoriaGestionResource::class, $request->criterios());
    }

    /** El enlace firmado para imprimir el listado en PDF o CSV. */
    public function impresion(CategoriaFiltroRequest $request, ImpresionFirmada $impresion): JsonResponse
    {
        $filtros = array_diff_key($request->validated(), array_flip(['forma', 'con_hijas']));

        return Recurso::respuesta(new JsonResource(
            $impresion->enlace('categorias', $filtros, $request->query(), $request->user()),
        ));
    }

    /** Las categorías que se pueden elegir como padre, paginadas. */
    public function padresPosibles(PadresPosiblesRequest $request): JsonResponse
    {
        $categoria = $request->filled('categoria') ? Categoria::findOrFail($request->integer('categoria')) : null;
        $todas     = $this->service->padresPosibles($categoria);
        $porPagina = $request->porPagina();

        $pagina = new LengthAwarePaginator(
            $todas->forPage($request->pagina(), $porPagina)->values(),
            $todas->count(),
            $porPagina,
            $request->pagina(),
        );

        return Paginado::respuesta($pagina, CategoriaGestionResource::class, ['categoria' => $categoria?->id]);
    }

    /** Una categoría con su ruta y la cantidad de subcategorías y productos. */
    public function show(Categoria $categoria): JsonResponse
    {
        return Recurso::respuesta(new CategoriaFichaGestionResource(
            $categoria->load(self::RAMA)->loadCount(['hijas', 'productos']),
        ));
    }

    /** Crea una categoría (201). */
    public function store(CategoriaRequest $request): JsonResponse
    {
        $categoria = $this->service->crear($this->datos($request));

        return Recurso::respuesta(
            new CategoriaGestionResource($categoria->load(self::RAMA)),
            201,
            "Categoría «{$categoria->nombre}» creada.",
        );
    }

    /** Actualiza una categoría; el mensaje dice qué pasó con su contenido si se desactivó. */
    public function update(CategoriaRequest $request, Categoria $categoria): JsonResponse
    {
        // Se cuenta ANTES: después del update, la rama ya cambió.
        $contenido   = $categoria->contenidoActivo();
        $enCascada   = $request->boolean('desactivar_contenido') && ! $request->boolean('activo');
        $seDesactiva = $categoria->activo && ! $request->boolean('activo');

        $categoria = $this->service->actualizar($categoria, $this->datos($request), $enCascada);

        return Recurso::respuesta(
            new CategoriaGestionResource($categoria->load(self::RAMA)),
            200,
            $this->mensaje($categoria, $contenido, $seDesactiva, $enCascada),
        );
    }

    /** Borra o desactiva la categoría y dice cuál de las dos; `parent_id` es el grupo al que vuelve la pantalla. */
    public function destroy(Categoria $categoria): JsonResponse
    {
        $id      = $categoria->id;
        $nombre  = $categoria->nombre;
        $padreId = $categoria->parent_id;
        $seBorro = $this->service->eliminar($categoria);

        return Recurso::respuesta(
            new JsonResource(['id' => $id, 'eliminada' => $seBorro, 'parent_id' => $padreId]),
            200,
            $seBorro
                ? "Categoría «{$nombre}» eliminada."
                : "«{$nombre}» tiene subcategorías o productos asociados: se desactivó en lugar de eliminarse.",
        );
    }

    /** @return array{parent_id: ?int, nombre: string, orden: int, activo: bool} */
    private function datos(CategoriaRequest $request): array
    {
        return [
            'parent_id' => $request->filled('parent_id') ? $request->integer('parent_id') : null,
            'nombre'    => (string) $request->validated('nombre'),
            'orden'     => $request->integer('orden', 0),
            'activo'    => $request->boolean('activo'),
        ];
    }

    /** El mensaje de la edición, con lo que pasó con el contenido de la categoría. */
    private function mensaje(Categoria $categoria, array $contenido, bool $seDesactiva, bool $enCascada): string
    {
        $base = "Categoría «{$categoria->nombre}» actualizada.";

        if (! $seDesactiva) {
            return $base;
        }

        $partes = array_filter([
            $contenido['subcategorias'] > 0
                ? $contenido['subcategorias'].' '.($contenido['subcategorias'] === 1 ? 'subcategoría' : 'subcategorías')
                : null,
            $contenido['productos'] > 0
                ? $contenido['productos'].' '.($contenido['productos'] === 1 ? 'producto' : 'productos')
                : null,
        ]);

        if ($partes === []) {
            return "«{$categoria->nombre}» se desactivó. Ya no se va a ofrecer para cargar productos nuevos.";
        }

        $listado = implode(' y ', $partes);

        return $enCascada
            ? "«{$categoria->nombre}» se desactivó junto con {$listado}."
            : "«{$categoria->nombre}» se desactivó. {$listado} siguen activos y a la venta; la categoría ya no se va a ofrecer para cargar productos nuevos.";
    }
}
