<?php

namespace App\Http\Requests\Api;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Valida el alta y la edición del personal. En la edición, el rol y la contraseña están prohibidos:
 * el rol es una acción aparte. En el alta, el rol tiene que ser de gestión: una cuenta de la tienda no
 * se crea desde acá. Rechaza, no corrige. `activo` llega como booleano y es obligatorio.
 */
class PersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_if($this->usuario() && ! $this->usuario()->esDeGestion(), 404);

        return true;   // la ruta exige usuario.crear o usuario.editar
    }

    /** La persona que se edita, o null en el alta. */
    private function usuario(): ?User
    {
        return $this->route('usuario');
    }

    /** Normaliza el formato del correo. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->input('email'))
                ? Str::lower(trim($this->input('email')))
                : $this->input('email'),
        ]);
    }

    public function rules(): array
    {
        $usuario = $this->usuario();
        $esAlta  = $usuario === null;

        $reglas = [
            'nombre'   => ['required', 'string', 'min:2', 'max:100'],
            'apellido' => ['required', 'string', 'min:2', 'max:100'],
            'email'    => [
                'required', 'string', 'email', 'max:150',
                Rule::unique('users', 'email')->ignore($usuario?->id),
            ],
            'activo'   => [
                'required', 'boolean',
                // Desactivar la propia cuenta es autoexpulsarse: la cuenta se revalida en cada pedido.
                Rule::prohibitedIf(fn () => $usuario !== null
                    && $usuario->is($this->user())
                    && ! $this->boolean('activo')),
            ],
        ];

        if ($esAlta) {
            // El ->where('ambito', 'gestion') es lo que impide crear una cuenta
            // de la tienda desde la pantalla del personal.
            $reglas['rol_id']   = [
                'required', 'integer',
                Rule::exists('roles', 'id')->where('ambito', 'gestion'),
            ];
            $reglas['password'] = ['required', 'confirmed', Password::min(8)->letters()->numbers()];
        } else {
            // El rol se cambia en otra pantalla, con otro permiso. Prohibido, el intento se ve en
            // vez de ignorarse en silencio.
            $reglas['rol_id']   = ['prohibited'];
            $reglas['password'] = ['prohibited'];
        }

        // El rol es siempre de gestión, así que el satélite es siempre
        // `empleados`. Ya no hace falta decidirlo leyendo el ámbito.
        return array_merge($reglas, [
            'empleado'        => ['required', 'array'],
            'empleado.legajo' => [
                'required', 'string', 'max:20',
                Rule::unique('empleados', 'legajo')->ignore($usuario?->empleado?->id),
            ],
            'empleado.dni' => [
                'required', 'digits_between:6,9',
                Rule::unique('empleados', 'dni')->ignore($usuario?->empleado?->id),
            ],
            'empleado.telefono' => ['nullable', 'string', 'max:30'],

            'empleado.fecha_ingreso' => [
                'required', 'date',
                'after_or_equal:1950-01-01',
                'before_or_equal:today',
            ],

            // En el alta no existe: nadie incorpora a alguien que ya se fue.
            'empleado.fecha_baja' => $esAlta
                ? ['prohibited']
                : ['nullable', 'date', 'after_or_equal:empleado.fecha_ingreso', 'before_or_equal:today'],
        ]);
    }

    public function messages(): array
    {
        return [
            'email.unique'    => 'Ya hay una cuenta con ese correo.',
            'rol_id.required' => 'Elegí un rol para la persona.',
            'rol_id.exists'   => 'Ese rol no existe o no es un rol del personal.',
            'rol_id.prohibited'   => 'El rol no se cambia desde esta pantalla. Usá la acción «Cambiar rol».',
            'password.prohibited' => 'La contraseña no se cambia desde esta pantalla.',
            'password.confirmed'  => 'Las dos contraseñas no coinciden.',

            'empleado.legajo.required' => 'El legajo es obligatorio.',
            'empleado.legajo.unique'   => 'Ese legajo ya está asignado a otra persona.',
            'empleado.dni.digits_between' => 'El DNI se escribe sin puntos, entre 6 y 9 dígitos.',
            'empleado.dni.unique'         => 'Ya hay un empleado registrado con ese DNI.',
            'empleado.fecha_ingreso.before_or_equal' => 'La fecha de ingreso no puede ser futura.',
            'empleado.fecha_baja.after_or_equal'     => 'La fecha de baja no puede ser anterior al ingreso.',
            'empleado.fecha_baja.before_or_equal'    => 'La fecha de baja no puede ser futura.',
            'empleado.fecha_baja.prohibited'         => 'No se puede dar de alta a alguien que ya no trabaja acá.',

            'activo.prohibited' => 'No podés quitarte el acceso a vos mismo. Pedíselo a otra persona con permiso para editar usuarios.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nombre'   => 'nombre',
            'apellido' => 'apellido',
            'email'    => 'correo',
            'password' => 'contraseña',
            'rol_id'   => 'rol',
            'activo'   => 'acceso al sistema',

            'empleado.legajo'        => 'legajo',
            'empleado.dni'           => 'DNI',
            'empleado.telefono'      => 'teléfono',
            'empleado.fecha_ingreso' => 'fecha de ingreso',
            'empleado.fecha_baja'    => 'fecha de baja',
        ];
    }
}