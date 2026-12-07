<?php

namespace Database\Factories;

use App\Enums\ObjectType;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConfigObject>
 */
class ConfigObjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'environment_id' => null,
            'name' => strtoupper(fake()->unique()->lexify('VAR_????')),
            'type' => ObjectType::Parameter,
        ];
    }

    public function type(ObjectType $type): static
    {
        return $this->state(fn (array $attributes) => ['type' => $type]);
    }

    public function forEnvironment(Environment $environment): static
    {
        return $this->state(fn (array $attributes) => [
            'project_id' => $environment->project_id,
            'environment_id' => $environment->getKey(),
        ]);
    }

    public function withContent(string $content): static
    {
        return $this->afterCreating(fn (ConfigObject $object) => $object->addVersion($content));
    }
}
