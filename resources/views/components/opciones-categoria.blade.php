{{-- Opciones de un <select> de categorías (data-buscable="jerarquia"). Las categorías llegan
     ordenadas por ruta y con padre.padre cargado. --}}
@props(['categorias', 'seleccionada' => null, 'prefijo' => ''])

@foreach ($categorias as $categoria)
    <option value="{{ $categoria->id }}" @selected((string) $seleccionada === (string) $categoria->id)
        data-data="{{ json_encode([
            'nombre' => $categoria->nombre,
            'nivel' => $categoria->nivelCargado(),
            'ruta' => $categoria->ruta,
            'inactiva' => !$categoria->activo,
        ]) }}">
        {{ $prefijo }}{{ $categoria->ruta }}{{ $categoria->activo ? '' : ' (inactiva)' }}</option>
@endforeach
