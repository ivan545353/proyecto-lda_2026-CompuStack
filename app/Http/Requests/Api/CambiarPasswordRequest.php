<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Valida el cambio de contraseña propia (`PUT /api/v1/yo/contrasena`). Pide la contraseña actual aunque
 * la sesión esté abierta: estar autenticado prueba que alguien abrió esa sesión, no que sea el dueño de
 * la cuenta. `current_password` la verifica contra la cuenta de la credencial.
 */
class CambiarPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Sin permiso a propósito: cambiar la propia contraseña es de toda cuenta. Con un
        // permiso, un rol al que se le olvidara asignárselo dejaría a su gente sin poder cambiarla.
        return true;
    }

    public function rules(): array
    {
        return [
            // `bail` para que un error acá no venga acompañado del de `different`,
            // que sólo confundiría.
            'password_actual' => ['bail', 'required', 'current_password'],

            'password' => [
                'required', 'confirmed',
                Password::min(8)->letters()->numbers(),
                // Guardar la misma contraseña es una operación que el usuario
                // cree que hizo algo. Se rechaza y se le dice por qué.
                'different:password_actual',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'password_actual.required'        => 'Escribí tu contraseña actual.',
            'password_actual.current_password'=> 'Esa no es tu contraseña actual.',
            'password.required'  => 'Escribí la contraseña nueva.',
            'password.confirmed' => 'Las dos contraseñas nuevas no coinciden.',
            'password.different' => 'La contraseña nueva tiene que ser distinta de la actual.',
        ];
    }

    public function attributes(): array
    {
        return [
            'password_actual' => 'contraseña actual',
            'password'        => 'contraseña nueva',
        ];
    }
}