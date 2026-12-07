<?php

namespace App\Import;

use App\Enums\ObjectType;
use App\Enums\SecurityEventType;
use App\Enums\TransferMode;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\Project;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Imports .env files and copies environments. Existing objects keep their
 * type; new content becomes a new version only if it differs. Tokens are
 * never copied, and copied objects start with version 1.
 */
class ObjectTransfer
{
    public function __construct(private readonly DotenvParser $parser) {}

    /**
     * Import a .env file into the project (environment null) or one environment.
     */
    public function importDotenv(
        Project $project,
        ?Environment $environment,
        #[SensitiveParameter] string $content,
        ObjectType $type,
        TransferMode $mode,
        ?User $user,
    ): TransferResult {
        $parsed = $this->parser->parse($content);
        $result = new TransferResult;
        $result->errors = $parsed['errors'];

        DB::transaction(function () use ($project, $environment, $parsed, $type, $mode, $user, $result): void {
            foreach ($parsed['values'] as $name => $value) {
                $this->apply($project, $environment, $name, $type, $value, $mode, $user, $result);
            }
        });

        SecurityEvent::recordByCurrentUser(SecurityEventType::DotenvImported, [
            'project_id' => $project->getKey(),
            'environment_id' => $environment?->getKey(),
            'type' => $type->value,
            'mode' => $mode->value,
            ...$result->counts(),
        ]);

        return $result;
    }

    /**
     * Copy the objects of one environment into another environment of the same project.
     */
    public function copyEnvironment(Environment $source, Environment $target, TransferMode $mode, ?User $user): TransferResult
    {
        $result = new TransferResult;

        if ($source->project_id !== $target->project_id || $source->is($target)) {
            throw new \InvalidArgumentException('Source and target must be different environments of the same project.');
        }

        DB::transaction(function () use ($source, $target, $mode, $user, $result): void {
            $objects = $source->configObjects()->with('latestVersion')->orderBy('name')->get();

            foreach ($objects as $object) {
                if ($object->latestVersion === null) {
                    $result->skipped[$object->name] = __('no content');

                    continue;
                }

                $this->apply(
                    $source->project,
                    $target,
                    $object->name,
                    $object->type,
                    $object->latestVersion->setRelation('configObject', $object)->plaintext(),
                    $mode,
                    $user,
                    $result,
                    [
                        'description' => $object->description,
                        'valid_from' => $object->valid_from,
                        'valid_until' => $object->valid_until,
                    ],
                    $object->latestVersion->filename,
                );
            }
        });

        SecurityEvent::recordByCurrentUser(SecurityEventType::EnvironmentCopied, [
            'project_id' => $source->project_id,
            'source_environment_id' => $source->getKey(),
            'environment_id' => $target->getKey(),
            'mode' => $mode->value,
            ...$result->counts(),
        ]);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $attributes  Extra attributes for new or updated objects
     */
    private function apply(
        Project $project,
        ?Environment $environment,
        string $name,
        ObjectType $type,
        #[SensitiveParameter] string $content,
        TransferMode $mode,
        ?User $user,
        TransferResult $result,
        array $attributes = [],
        ?string $filename = null,
    ): void {
        $existing = ConfigObject::query()
            ->where('project_id', $project->getKey())
            ->where('environment_id', $environment?->getKey())
            ->where('name', $name)
            ->first();

        if ($existing === null) {
            if (! $mode->createsMissing()) {
                $result->skipped[$name] = __('does not exist');

                return;
            }

            $object = ConfigObject::create([
                ...$attributes,
                'project_id' => $project->getKey(),
                'environment_id' => $environment?->getKey(),
                'name' => $name,
                'type' => $type,
                'created_by' => $user?->getKey(),
            ]);
            $object->addVersion($content, $user, $filename);
            $result->created[] = $name;

            return;
        }

        if (! $mode->updatesExisting()) {
            $result->skipped[$name] = __('already exists');

            return;
        }

        if ($existing->type !== $type) {
            $result->skipped[$name] = __('exists with type :type', ['type' => $existing->type->getLabel()]);

            return;
        }

        if ($attributes !== []) {
            $existing->update($attributes);
        }

        if ($existing->latestVersion?->plaintext() === $content) {
            $result->unchanged[] = $name;

            return;
        }

        $existing->addVersion($content, $user, $filename);
        $result->updated[] = $name;
    }
}
