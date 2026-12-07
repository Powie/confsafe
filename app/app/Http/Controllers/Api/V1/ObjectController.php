<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ObjectType;
use App\Http\Api\ApiException;
use App\Http\Api\ObjectResolver;
use App\Http\Controllers\Controller;
use App\Models\ApiAccessLog;
use App\Models\ApiToken;
use App\Models\ConfigObject;
use App\Models\ObjectVersion;
use App\Models\Project;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only API for the CLI. Every request is written to the access log
 * with its result, never with content.
 */
class ObjectController extends Controller
{
    /**
     * GET /api/v1/token: what the current token may read.
     */
    public function token(Request $request): JsonResponse
    {
        $token = $this->apiToken($request);

        return $this->logged($request, 'token', null, function (array &$log) use ($token): JsonResponse {
            $log['project_id'] = $token->project_id;

            return response()->json([
                'name' => $token->name,
                'type' => $token->isUserToken() ? 'user' : 'project',
                'organization' => $token->project->organization->slug,
                'project' => $token->project->slug,
                'environment' => $token->environment?->slug,
                'default_environment' => $token->project->defaultEnvironment?->slug,
                'expires_at' => $token->expires_at?->toIso8601String(),
            ]);
        });
    }

    /**
     * GET /api/v1/objects/{address}?env=&version=
     */
    public function show(Request $request, string $address): JsonResponse
    {
        $resolver = new ObjectResolver($this->apiToken($request));

        return $this->logged($request, 'get', $address, function (array &$log) use ($request, $address, $resolver): JsonResponse {
            [$project, $environment, $name] = $resolver->parseAddress($address, $request->query('env'));
            $log['project_id'] = $project->getKey();

            $object = $resolver->object($project, $environment, $name);
            $log['config_object_id'] = $object->getKey();

            $resolver->assertValid($object);

            $version = $resolver->version($object, $request->query('version'));
            $log['version'] = $version->version;

            $presented = $this->present($object, $version, $environment?->slug);
            ObjectVersion::markAccessed([$version]);

            return response()->json($presented);
        });
    }

    /**
     * GET /api/v1/objects/{address}/versions: version metadata, no content.
     */
    public function versions(Request $request, string $address): JsonResponse
    {
        $resolver = new ObjectResolver($this->apiToken($request));

        return $this->logged($request, 'versions', $address, function (array &$log) use ($request, $address, $resolver): JsonResponse {
            [$project, $environment, $name] = $resolver->parseAddress($address, $request->query('env'));
            $log['project_id'] = $project->getKey();

            $object = $resolver->object($project, $environment, $name);
            $log['config_object_id'] = $object->getKey();

            return response()->json([
                'address' => $object->address(),
                'current_version' => $object->current_version,
                'versions' => $object->versions()->orderByDesc('version')->get()->map(fn (ObjectVersion $version): array => [
                    'version' => $version->version,
                    'size' => $version->size,
                    'filename' => $version->filename,
                    'restored_from_version' => $version->restored_from_version,
                    'created_at' => $version->created_at->toIso8601String(),
                    'last_accessed_at' => $version->last_accessed_at?->toIso8601String(),
                ]),
            ]);
        });
    }

    /**
     * GET /api/v1/projects/{organization.project}/values?env=: merged secrets and parameters for "confsafe parse".
     */
    public function values(Request $request, string $project): JsonResponse
    {
        $resolver = new ObjectResolver($this->apiToken($request));

        return $this->logged($request, 'values', $project, function (array &$log) use ($request, $project, $resolver): JsonResponse {
            $resolvedProject = $resolver->project($project);
            $log['project_id'] = $resolvedProject->getKey();

            $environment = $resolver->environment($resolvedProject, $request->query('env'));
            ['values' => $values, 'skipped' => $skipped] = $resolver->values($resolvedProject, $environment);

            return response()->json([
                'organization' => $resolvedProject->organization->slug,
                'project' => $resolvedProject->slug,
                'environment' => $environment?->slug,
                'values' => (object) $values->all(),
                'skipped' => $skipped,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ConfigObject $object, ObjectVersion $version, ?string $environment): array
    {
        $binary = $object->type === ObjectType::Binary;
        $content = $version->plaintext();

        $presented = [
            'address' => $object->address(),
            'organization' => $object->project->organization->slug,
            'project' => $object->project->slug,
            'environment' => $environment,
            'scope' => $object->environment_id === null ? 'project' : 'environment',
            'name' => $object->name,
            'type' => $object->type->value,
            'version' => $version->version,
            'current_version' => $object->current_version,
            'encoding' => $binary ? 'base64' : 'utf-8',
            'content' => $binary ? base64_encode($content) : $content,
            'filename' => $version->filename,
            'valid_from' => $object->valid_from?->toIso8601String(),
            'valid_until' => $object->valid_until?->toIso8601String(),
        ];

        if ($object->type->isList()) {
            $presented['values'] = (object) ConfigObject::listEntries($content);
        }

        return $presented;
    }

    private function apiToken(Request $request): ApiToken
    {
        return $request->attributes->get('api_token');
    }

    /**
     * Run the handler and log the request with its outcome.
     *
     * @param  Closure(array<string, mixed>&): JsonResponse  $handler
     */
    private function logged(Request $request, string $action, ?string $address, Closure $handler): JsonResponse
    {
        $log = [
            'api_token_id' => $this->apiToken($request)->getKey(),
            'project_id' => $this->apiToken($request)->project_id,
            'action' => $action,
            'address' => $address === null ? null : substr($address, 0, 255),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ];

        try {
            $response = $handler($log);
            ApiAccessLog::create([...$log, 'status' => $response->getStatusCode()]);

            return $response;
        } catch (ApiException $exception) {
            ApiAccessLog::create([...$log, 'status' => $exception->error->status(), 'error' => $exception->error->value]);

            throw $exception;
        }
    }
}
