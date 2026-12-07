<?php

namespace Database\Factories;

use App\Enums\ProjectRole;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'slug' => fake()->unique()->lexify('proj????'),
            'name' => fake()->words(2, true),
            'description' => null,
        ];
    }

    public function withMember(User $user, ProjectRole $role = ProjectRole::Reader): static
    {
        return $this->afterCreating(fn (Project $project) => $project->members()->attach($user, ['role' => $role]));
    }
}
