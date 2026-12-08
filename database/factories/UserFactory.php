<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Models\Governorate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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
        return [
            'name' => fake()->name(),
            // Faker's unique() resets with every test's fresh app, while suites that commit rows only purge in afterAll,
            // so a bare userName() can repeat inside one file and hit uq_users_username. The suffix makes a repeat negligible.
            'username' => substr(fake()->unique()->userName(), 0, 40).'.'.Str::lower(Str::random(6)),
            'email' => null,
            'is_active' => true,
            // Exempt by default so tests of unrelated features are not redirected to 2FA setup.
            'two_factor_exempt' => true,
            'must_change_password' => false,
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /** The one account of a governorate. Its role comes from the test kit, because the role needs its permission rows. */
    public function governorateAccount(Governorate|int|null $governorate = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'account_type' => AccountType::Governorate,
            'governorate_id' => $governorate ?? Governorate::factory(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function requiresTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => ['two_factor_exempt' => false]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes) => ['must_change_password' => true]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
