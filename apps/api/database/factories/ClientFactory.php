<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Client>
 */
class ClientFactory extends Factory
{
    /**
     * Argentine first and last name pools used when es_AR faker locale
     * doesn't provide firstName()/lastName() — avoids random_int coupling.
     */
    private const ARG_FIRST_NAMES = [
        'Juan', 'María', 'Carlos', 'Lucía', 'Diego', 'Sofía',
        'Martín', 'Valentina', 'Federico', 'Camila', 'Tomás', 'Florencia',
    ];

    private const ARG_LAST_NAMES = [
        'Pérez', 'Rodríguez', 'González', 'Martínez', 'Fernández', 'López',
        'Gómez', 'Sánchez', 'Ramírez', 'Díaz', 'Romero', 'Álvarez',
    ];

    /**
     * Define the model's default state.
     *
     * Tests rely on shape (id, name, email, phone) — NOT on specific values.
     * Using es_AR locale for faker's randomElement + ARG phone format.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Build an Argentine-sounding name from our pool.
        // faker's name() in es_AR still returns English names in some faker versions,
        // so we compose explicitly from the static pools above.
        $name = fake()->randomElement(self::ARG_FIRST_NAMES)
            . ' '
            . fake()->randomElement(self::ARG_LAST_NAMES);

        // Argentine mobile format: +54 9 11 XXXX-XXXX.
        // faker's phoneNumber() is unreliable across locales, so we hard-code the pattern.
        $phone = '+54 9 11 '
            . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT)
            . '-'
            . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

        return [
            'name'  => $name,
            'email' => fake()->boolean(50) ? fake('es_AR')->unique()->safeEmail() : null,
            'phone' => fake()->boolean(50) ? $phone : null,
        ];
    }
}
