<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Valida el formulario que abre la persona con el enlace (`POST /api/v1/contrasena/restablecer`,
 * público). No pide la contraseña actual: la prueba de identidad es el token, que el broker verifica
 * hasheado y con vencimiento. El `token` y el `email` vienen del enlace.
 */
class RestablecerPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // el token es la autorización, y lo valida el broker
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => [
                'required', 'confirmed',
                Password::min(8)->letters()->numbers(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required'  => 'Escribí la contraseña que querés usar.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
        ];
    }

    public function attributes(): array
    {
        return ['password' => 'contraseña', 'email' => 'correo'];
    }
}