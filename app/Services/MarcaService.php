<?php

namespace App\Services;

use App\Models\Marca;
use App\Support\Slug;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Alta, edición y baja de marcas, con su logo. */
class MarcaService
{
    private const CARPETA = 'marcas';

    /** Crea la marca con un slug único y, si viene, guarda su logo. */
    public function crear(array $datos, ?UploadedFile $logo = null): Marca
    {
        $ruta = $logo?->store(self::CARPETA, 'public');

        try {
            return DB::transaction(fn () => Marca::create([
                'nombre' => $datos['nombre'],
                'slug'   => Slug::unicoPara(Marca::class, $datos['nombre']),
                'activo' => $datos['activo'],
                'logo'   => $ruta,
            ]));
        } catch (Throwable $e) {
            // La base rechazó el alta: el logo recién subido queda sin dueño.
            if ($ruta !== null) {
                Storage::disk('public')->delete($ruta);
            }

            throw $e;
        }
    }

    /**
     * Actualiza la marca (reemplaza o quita el logo) y la devuelve fresca. Con
     * `$desactivarProductos`, si queda inactiva, desactiva también sus productos.
     */
    public function actualizar(
        Marca $marca,
        array $datos,
        ?UploadedFile $logo = null,
        bool $quitarLogo = false,
        bool $desactivarProductos = false,
    ): Marca {
        $logoAnterior = $marca->logo;
        $rutaNueva    = $logo?->store(self::CARPETA, 'public');

        try {
            $actualizado = DB::transaction(function () use ($marca, $datos, $rutaNueva, $quitarLogo, $desactivarProductos) {
                $cambioElNombre = $marca->nombre !== $datos['nombre'];

                $marca->update([
                    'nombre' => $datos['nombre'],
                    // Regenerarlo sin que cambie el nombre correría el sufijo.
                    'slug'   => $cambioElNombre
                        ? Slug::unicoPara(Marca::class, $datos['nombre'], $marca->id)
                        : $marca->slug,
                    'activo' => $datos['activo'],
                    'logo'   => match (true) {
                        $rutaNueva !== null => $rutaNueva,
                        $quitarLogo         => null,
                        default             => $marca->logo,
                    },
                ]);

                if ($desactivarProductos && ! $datos['activo']) {
                    $marca->productos()->update(['activo' => false]);
                }

                return $marca->fresh();
            });
        } catch (Throwable $e) {
            // La base rechazó la actualización: el logo nuevo subido queda huérfano.
            if ($rutaNueva !== null) {
                Storage::disk('public')->delete($rutaNueva);
            }

            throw $e;
        }

        // Después del commit: si fallara, la fila apuntaría a un archivo ya borrado.
        if ($logoAnterior !== null && $logoAnterior !== $actualizado->logo) {
            Storage::disk('public')->delete($logoAnterior);
        }

        return $actualizado;
    }

    /**
     * Borra la marca y su logo, o la desactiva si tiene productos.
     *
     * @return bool  true si se borró la fila, false si sólo se desactivó
     */
    public function eliminar(Marca $marca): bool
    {
        if ($marca->productos()->exists()) {
            $marca->update(['activo' => false]);

            return false;
        }

        $logo = $marca->logo;

        DB::transaction(fn () => $marca->delete());

        if ($logo !== null) {
            Storage::disk('public')->delete($logo);
        }

        return true;
    }
}