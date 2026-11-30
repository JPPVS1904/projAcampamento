<?php

namespace Database\Factories;

use App\Enums\Sex;
use App\Models\MaritalStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $maritalStatusId = MaritalStatus::query()->inRandomOrder()->value('id');

        return [
            'cpf' => fake()->unique()->numerify('###########'),
            'name' => fake()->name(),
            'birthday' => fake()->dateTimeBetween('-55 years', '-18 years')->format('Y-m-d'),
            'sex' => fake()->randomElement(Sex::cases()),
            'phone' => fake()->numerify('669########'),
            'email' => fake()->unique()->safeEmail(),
            'is_counselor' => false,
            'is_admin' => false,
            'theme' => fake()->randomElement(['light', 'dark']),
            'photo' => '',
            'password' => static::$password ??= Hash::make('password'),
            'marital_status_id' => $maritalStatusId ?? MaritalStatus::factory(),
        ];
    }
}
