<?php

namespace Database\Factories;

use App\Models\ConfigObject;
use App\Models\SecretShare;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Prefer SecretShare::issue() in tests that need a working link.
 *
 * @extends Factory<SecretShare>
 */
class SecretShareFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'config_object_id' => ConfigObject::factory(),
            'version' => 1,
            'token_hash' => SecretShare::hash(Str::random(40)),
            'expires_at' => now()->addDay(),
        ];
    }
}
