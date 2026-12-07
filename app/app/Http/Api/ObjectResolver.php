<?php

namespace App\Http\Api;

use App\Enums\ObjectType;
use App\Models\ApiToken;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\ObjectVersion;
use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * Resolves CLI addresses (organization.project[.environment].name) for an API token.
 *
 * Rules: the environment comes from the address or the env parameter (both
 * must agree), otherwise the project's default environment. An object in the
 * environment wins over a project-wide object with the same name.
 */
class ObjectResolver
{
    public function __construct(private readonly ApiToken $token) {}

    /**
     * @return array{0: Project, 1: ?Environment, 2: string}
     */
    public function parseAddress(string $address, ?string $env): array
    {
        $parts = explode('.', $address);

        if (count($parts) < 3 || count($parts) > 4 || in_array('', $parts, true)
            || ! preg_match(ConfigObject::NAME_PATTERN, end($parts))) {
            throw new ApiException(ApiError::InvalidAddress);
        }

        $addressEnv = count($parts) === 4 ? $parts[2] : null;

        if ($addressEnv !== null && filled($env) && $env !== $addressEnv) {
            throw new ApiException(ApiError::EnvironmentMismatch);
        }

        $project = $this->project($parts[0].'.'.$parts[1]);

        return [$project, $this->environment($project, $addressEnv ?? $env), end($parts)];
    }

    /**
     * The token's project for a qualified slug "organization.project".
     */
    public function project(string $qualifiedSlug): Project
    {
        $project = $this->token->project;

        // Tokens are bound to one project. Answer the same for unknown, foreign
        // and malformed projects so a token cannot probe which other projects exist.
        if ($project->organization->slug.'.'.$project->slug !== $qualifiedSlug) {
            throw new ApiException(ApiError::Forbidden);
        }

        return $project;
    }

    /**
     * The requested environment, or the project's default (null if the project has none).
     */
    public function environment(Project $project, ?string $slug): ?Environment
    {
        $environment = filled($slug)
            ? $project->environments()->where('slug', $slug)->first()
            : ($this->token->environment ?? $project->defaultEnvironment);

        if (filled($slug) && $environment === null) {
            throw new ApiException(ApiError::EnvironmentNotFound);
        }

        if (! $this->token->allowsEnvironment($environment)) {
            throw new ApiException(ApiError::Forbidden);
        }

        return $environment;
    }

    public function object(Project $project, ?Environment $environment, string $name): ConfigObject
    {
        $object = ConfigObject::query()
            ->where('project_id', $project->getKey())
            ->where('name', $name)
            ->where(fn ($query) => $query
                ->whereNull('environment_id')
                ->when($environment, fn ($query) => $query->orWhere('environment_id', $environment->getKey())))
            // Environment-specific objects first.
            ->orderByRaw('environment_id is null')
            ->first();

        if ($object === null) {
            throw new ApiException(ApiError::ObjectNotFound);
        }

        return $object->setRelation('project', $project)->setRelation('environment', $object->environment_id ? $environment : null);
    }

    public function assertValid(ConfigObject $object): void
    {
        if ($object->valid_from !== null && $object->valid_from->isFuture()) {
            throw new ApiException(ApiError::ObjectNotYetValid);
        }

        if ($object->valid_until !== null && ! $object->valid_until->isFuture()) {
            throw new ApiException(ApiError::ObjectExpired);
        }
    }

    public function version(ConfigObject $object, ?string $requested): ObjectVersion
    {
        if ($requested !== null && ! ctype_digit($requested)) {
            throw new ApiException(ApiError::InvalidVersion);
        }

        $version = $requested === null
            ? $object->latestVersion
            : $object->versions()->where('version', (int) $requested)->first();

        if ($version === null) {
            throw new ApiException(ApiError::VersionNotFound);
        }

        return $version->setRelation('configObject', $object);
    }

    /**
     * Current values of all valid secrets, parameters and list entries visible
     * in the environment. List entries are named "LIST_KEY". Environment values
     * override project-wide ones; on the same level a single object overrides a
     * list entry with the same name.
     *
     * @return array{values: Collection<string, string>, skipped: Collection<int, array{name: string, reason: string}>}
     */
    public function values(Project $project, ?Environment $environment): array
    {
        $objects = ConfigObject::query()
            ->with('latestVersion')
            ->where('project_id', $project->getKey())
            ->whereIn('type', [ObjectType::Secret, ObjectType::Parameter, ObjectType::ParameterList, ObjectType::SecretList])
            ->where(fn ($query) => $query
                ->whereNull('environment_id')
                ->when($environment, fn ($query) => $query->orWhere('environment_id', $environment->getKey())))
            ->orderByRaw('environment_id is not null')
            ->get()
            ->keyBy('name');

        $skipped = $objects
            ->reject(fn (ConfigObject $object): bool => $object->isValidAt() && $object->latestVersion !== null)
            ->map(fn (ConfigObject $object): array => [
                'name' => $object->name,
                'reason' => $object->latestVersion === null ? 'no_content' : ($object->valid_from?->isFuture() ? ApiError::ObjectNotYetValid->value : ApiError::ObjectExpired->value),
            ])
            ->values();

        $values = collect();

        $delivered = $objects->filter(fn (ConfigObject $object): bool => $object->isValidAt() && $object->latestVersion !== null);
        ObjectVersion::markAccessed($delivered->map(fn (ConfigObject $object): ObjectVersion => $object->latestVersion));

        $delivered
            // Later values win.
            ->sortBy(fn (ConfigObject $object): int => ($object->environment_id === null ? 0 : 2) + ($object->type->isList() ? 0 : 1))
            ->each(function (ConfigObject $object) use ($values): void {
                $content = $object->latestVersion->setRelation('configObject', $object)->plaintext();

                if (! $object->type->isList()) {
                    $values->put($object->name, $content);

                    return;
                }

                foreach (ConfigObject::listEntries($content) as $key => $value) {
                    $values->put($object->name.'_'.$key, $value);
                }
            });

        return ['values' => $values, 'skipped' => $skipped];
    }
}
