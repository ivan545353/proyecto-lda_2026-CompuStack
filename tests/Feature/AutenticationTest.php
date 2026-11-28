<?php

use App\Http\Middleware\AutenticarConCredencial;
use App\Models\Rol;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
});

test('un usuario de gestion puede iniciar sesion', function () {
    $usuario = User::factory()->conRol('Vendedor')->create();

    // Entra por la API, con la credencial en la cookie.
    ingresoAdministracion($this, $usuario->email, 'password')->assertOk();

    $this->get(route('inicio'))->assertRedirect(route('panel'));
    $this->assertAuthenticatedAs($usuario);
});

test('rechaza credenciales incorrectas sin revelar cual fallo', function () {
    $usuario = User::factory()->create();

    // El mismo mensaje que para un correo que no existe.
    ingresoAdministracion($this, $usuario->email, 'incorrecta')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'El correo o la contraseña no son correctos.'], 'errores');
    ingresoAdministracion($this, 'nadie@sistema.local', 'incorrecta')
        ->assertJsonValidationErrors(['email' => 'El correo o la contraseña no son correctos.'], 'errores');

    $this->assertGuest();
});

test('un usuario inactivo no puede iniciar sesion', function () {
    $usuario = User::factory()->inactivo()->create();

    ingresoAdministracion($this, $usuario->email, 'password')->assertJsonValidationErrors('email', 'errores');

    $this->assertGuest();
});

test('un usuario de ambito tienda no entra al sistema de gestion', function () {
    // El ámbito se lee de la tabla roles, no del nombre del rol.
    $cliente = User::factory()->conRol('Cliente')->create();

    // La sesión es común: la API le emite su credencial, pero con ella no se entra a la
    // administración. Lo decide el servidor en cada pantalla (AutenticarConCredencial).
    ingresoAdministracion($this, $cliente->email, 'password')->assertOk();

    $this->get(route('inicio'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('deshabilitar un usuario lo desconecta en el proximo request', function () {
    // La cuenta se revalida en cada pedido: deshabilitar a alguien lo desconecta enseguida.
    $usuario = User::factory()->conRol('Vendedor')->create();

    $this->actingAs($usuario)->get(route('panel'))->assertOk();

    $usuario->update(['activo' => false]);

    $this->get(route('panel'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('el login limita los intentos', function () {
    $usuario = User::factory()->create();

    foreach (range(1, 5) as $intento) {
        ingresoAdministracion($this, $usuario->email, 'incorrecta');
    }

    ingresoAdministracion($this, $usuario->email, 'incorrecta')->assertStatus(429);
});

test('cada ingreso emite una credencial nueva, y una elegida por el cliente no sirve', function () {
    // Contra la fijación de sesión: la credencial la genera el servidor en cada ingreso, y nunca
    // se acepta una que traiga el cliente.
    $usuario = User::factory()->conRol('Vendedor')->create();

    $primera = ingresoAdministracion($this, $usuario->email, 'password')->json('datos.credencial');
    $segunda = ingresoAdministracion($this, $usuario->email, 'password')->json('datos.credencial');

    expect($segunda)->not->toBe($primera);

    app('auth')->forgetGuards();
    $this->withUnencryptedCookie(AutenticarConCredencial::COOKIE, '1|elegida-por-el-cliente')
        ->get(route('panel'))
        ->assertRedirect(route('login'));
    $this->assertGuest();
});

test('un invitado es redirigido al login', function () {
    $this->get(route('panel'))->assertRedirect(route('login'));
});