<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el alta y la edición de un rol. Nombre y ámbito no son obligatorios en un rol de sistema,
 * porque esos campos no viajan. Los permisos son obligatorios sólo en un rol de gestión: uno sin
 * permisos recibiría 403 en cada pantalla. Uno de tienda, como el rol Cliente, puede no tener ninguno.
 */
class RolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // la ruta ya exige el permiso rol.editar
    }

    public function rules(): array
    {
        $rol = $this->route('rol');

        return [
            'nombre' => [
                Rule::requiredIf(fn () => ! $rol?->es_sistema),
                'string', 'max:50',
                Rule::unique('roles', 'nombre')->ignore($rol?->id),
            ],
            'descripcion' => ['nullable', 'string', 'max:150'],
            'ambito'      => [
                Rule::requiredIf(fn () => ! $rol?->es_sistema),
                Rule::in(['gestion', 'tienda']),
            ],
            // Un rol de gestión sin permisos no puede hacer nada: entra al
            // sistema y recibe 403 en cada pantalla. Los de tienda sí pueden
            // no tener ninguno; el rol Cliente es exactamente ese caso.
            'permisos' => [
                Rule::requiredIf(fn () => $this->ambitoEfectivo() === 'gestion'),
                'array',
            ],
            'permisos.*' => ['integer', 'exists:permisos,id'],
        ];
    }

    /** El ámbito de los roles de sistema no viaja en el formulario: está deshabilitado. */
    private function ambitoEfectivo(): string
    {
        $rol = $this->route('rol');

        return $rol?->es_sistema
            ? $rol->ambito
            : (string) $this->input('ambito', 'gestion');
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El rol necesita un nombre.',
            'nombre.unique'   => 'Ya existe un rol con ese nombre.',
            'ambito.in'       => 'El ámbito debe ser gestión o tienda.',
            'permisos.*.exists' => 'Se envió un permiso que no existe.',
            'permisos.required' => 'Un rol de gestión necesita al menos un permiso.',
        ];
    }
}