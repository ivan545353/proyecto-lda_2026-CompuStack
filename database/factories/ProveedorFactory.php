<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Proveedor> */
class ProveedorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'razon_social' => fake()->company().' S.A.',

            // Once dígitos sin separadores, como se guarda en la base.
            'cuit'         => fake()->unique()->numerify('30#########'),

            'email'        => fake()->companyEmail(),
            'telefono'     => fake()->numerify('297-4######'),
            'contacto'     => fake('es_AR')->name(),

            // Canal fijo para que los tests sean deterministas; otro se pide con un estado.
            'canal_pedido' => 'manual',
            'portal_url'   => null,

            'plazo_entrega_dias' => fake()->numberBetween(2, 21),
            'activo'             => true,
        ];
    }

    public function porEmail(): static
    {
        return $this->state(fn () => [
            'canal_pedido' => 'email',
            'portal_url'   => null,
        ]);
    }

    /** El portal_url acompaña al canal: sin URL, ese canal no se puede operar. */
    public function porPortal(string $url = 'https://pedidos.proveedor.test'): static
    {
        return $this->state(fn () => [
            'canal_pedido' => 'portal_externo',
            'portal_url'   => $url,
        ]);
    }

    /** Proveedor dado de baja. La baja es lógica: nunca se borra si tiene productos. */
    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}