<?php

namespace App\Policies;

use App\Models\ConfigObject;
use App\Models\Project;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Support\Facades\Gate;

/**
 * Object access follows the project: members may view, project admins and
 * organization owners may edit. Sensitive content (secrets, keys, binaries) is only
 * revealed to those who may edit.
 */
class ConfigObjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ConfigObject $configObject): bool
    {
        return Gate::forUser($user)->allows('view', $configObject->project);
    }

    /**
     * Whether the user may create objects in at least one project of the
     * active organization; the project itself is checked again when saving.
     */
    public function create(User $user): bool
    {
        $organizationId = CurrentOrganization::id($user);

        return $organizationId !== null
            && Project::query()->administeredBy($user)->where('organization_id', $organizationId)->exists();
    }

    public function update(User $user, ConfigObject $configObject): bool
    {
        return Gate::forUser($user)->allows('update', $configObject->project);
    }

    public function delete(User $user, ConfigObject $configObject): bool
    {
        return $this->update($user, $configObject);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function viewContent(User $user, ConfigObject $configObject): bool
    {
        return $configObject->type->isSensitive()
            ? $this->update($user, $configObject)
            : $this->view($user, $configObject);
    }
}
