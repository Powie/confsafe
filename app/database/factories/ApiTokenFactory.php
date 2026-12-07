<?php

namespace Database\Factories;

use App\Models\ApiToken;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Prefer ApiToken::issue() in tests that need the plaintext.
 *
 * @extends Factory<ApiToken>
 */
class ApiTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->lexify('tok?????'),
            'project_id' => Project::factory(),
            'token_hash' => ApiToken::hash(Str::random(52)),
            'hint' => 'cmp-…test',
        ];
    }
}
