<?php

namespace App\Observers;

use App\Enums\SecurityEventType;
use App\Models\ApiToken;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\ObjectVersion;
use App\Models\Organization;
use App\Models\OrganizationOwnership;
use App\Models\Project;
use App\Models\ProjectMembership;
use App\Models\SecretShare;
use App\Models\SecurityEvent;
use Illuminate\Database\Eloquent\Model;

/**
 * Records changes to organizations, owners, projects, environments,
 * memberships, objects and object versions in the security log. Content is
 * never logged, only identifiers and the names of changed attributes.
 */
class ProjectAuditObserver
{
    public function created(Model $model): void
    {
        match (true) {
            $model instanceof Organization => $this->log(SecurityEventType::OrganizationCreated, $model),
            $model instanceof OrganizationOwnership => $this->log(SecurityEventType::OwnerAdded, $model),
            $model instanceof Project => $this->log(SecurityEventType::ProjectCreated, $model),
            $model instanceof Environment => $this->log(SecurityEventType::EnvironmentCreated, $model),
            $model instanceof ProjectMembership => $this->log(SecurityEventType::MemberAdded, $model, ['role' => $model->role?->value]),
            $model instanceof ConfigObject => $this->log(SecurityEventType::ObjectCreated, $model, ['type' => $model->type->value]),
            $model instanceof ObjectVersion => $this->log(SecurityEventType::ObjectVersionCreated, $model, array_filter([
                'version' => $model->version,
                'restored_from_version' => $model->restored_from_version,
            ])),
            $model instanceof SecretShare => $this->log(SecurityEventType::ShareCreated, $model, [
                'version' => $model->version,
                'expires_at' => $model->expires_at->toIso8601String(),
            ]),
            $model instanceof ApiToken => $this->log(SecurityEventType::TokenCreated, $model, [
                'type' => $model->isUserToken() ? 'user' : 'project',
                'expires_at' => $model->expires_at?->toIso8601String(),
            ]),
            default => null,
        };
    }

    public function updated(Model $model): void
    {
        $changed = array_values(array_diff(array_keys($model->getChanges()), ['updated_at', 'current_version']));

        if ($changed === []) {
            return;
        }

        match (true) {
            $model instanceof Organization => $this->log(SecurityEventType::OrganizationUpdated, $model, array_filter([
                'changed' => $changed,
                // The key is part of every address, so keep both values for tracing broken pipelines.
                'slug_from' => $model->wasChanged('slug') ? $model->getOriginal('slug') : null,
                'slug_to' => $model->wasChanged('slug') ? $model->slug : null,
            ])),
            $model instanceof Project => $this->log(SecurityEventType::ProjectUpdated, $model, ['changed' => $changed]),
            $model instanceof Environment => $this->log(SecurityEventType::EnvironmentUpdated, $model, ['changed' => $changed]),
            $model instanceof ProjectMembership => $this->log(SecurityEventType::MemberRoleChanged, $model, ['role' => $model->role?->value]),
            $model instanceof ConfigObject => $this->log(SecurityEventType::ObjectUpdated, $model, ['changed' => $changed]),
            $model instanceof ApiToken && $model->wasChanged('revoked_at') => $this->log(SecurityEventType::TokenRevoked, $model),
            $model instanceof SecretShare && $model->wasChanged('revoked_at') => $this->log(SecurityEventType::ShareRevoked, $model),
            default => null,
        };
    }

    public function deleted(Model $model): void
    {
        match (true) {
            $model instanceof Organization => $this->log(SecurityEventType::OrganizationDeleted, $model, ['name' => $model->name]),
            $model instanceof OrganizationOwnership => $this->log(SecurityEventType::OwnerRemoved, $model),
            $model instanceof Project => $this->log(SecurityEventType::ProjectDeleted, $model, ['slug' => $model->slug]),
            $model instanceof Environment => $this->log(SecurityEventType::EnvironmentDeleted, $model, ['slug' => $model->slug]),
            $model instanceof ProjectMembership => $this->log(SecurityEventType::MemberRemoved, $model),
            $model instanceof ConfigObject => $this->log(SecurityEventType::ObjectDeleted, $model, ['name' => $model->name]),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(SecurityEventType $type, Model $model, array $context = []): void
    {
        SecurityEvent::recordByCurrentUser($type, [...self::identify($model), ...$context]);
    }

    /**
     * @return array<string, int|string|null>
     */
    public static function identify(Model $model): array
    {
        return match (true) {
            $model instanceof Organization => ['organization_id' => $model->getKey()],
            $model instanceof OrganizationOwnership => ['organization_id' => $model->organization_id, 'owner_user_id' => $model->user_id],
            $model instanceof Project => ['organization_id' => $model->organization_id, 'project_id' => $model->getKey()],
            $model instanceof Environment => ['project_id' => $model->project_id, 'environment_id' => $model->getKey()],
            $model instanceof ProjectMembership => ['project_id' => $model->project_id, 'member_user_id' => $model->user_id],
            $model instanceof ConfigObject => [
                'project_id' => $model->project_id,
                'environment_id' => $model->environment_id,
                'object_id' => $model->getKey(),
            ],
            $model instanceof SecretShare => [
                'project_id' => $model->configObject?->project_id,
                'object_id' => $model->config_object_id,
                'share_id' => $model->getKey(),
            ],
            $model instanceof ApiToken => [
                'project_id' => $model->project_id,
                'environment_id' => $model->environment_id,
                'token_id' => $model->getKey(),
                'token_name' => $model->name,
                'token_user_id' => $model->user_id,
            ],
            $model instanceof ObjectVersion => [
                'project_id' => $model->configObject?->project_id,
                'object_id' => $model->config_object_id,
            ],
            default => [],
        };
    }
}
