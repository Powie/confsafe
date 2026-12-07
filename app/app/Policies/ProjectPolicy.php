<?php

namespace App\Policies;

use App\Enums\ProjectRole;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\CurrentOrganization;

/**
 * Super admins and owners of a project's organization may do everything;
 * project admins manage their projects; readers may only look. Environments and members are
 * managed with the "update" ability of their project.
 */
class ProjectPolicy
{
    /**
     * Everyone may open the list; it only contains accessible projects.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return $user->administers($project) || $project->roleFor($user) !== null;
    }

    /**
     * Projects are created in the active organization, which the user must manage.
     */
    public function create(User $user): bool
    {
        $organizationId = CurrentOrganization::id($user);

        return $organizationId !== null && Organization::query()->ownedBy($user)->whereKey($organizationId)->exists();
    }

    /**
     * Moving a project to another organization changes who administers it.
     */
    public function move(User $user, Project $project): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Project $project): bool
    {
        return $user->administers($project) || $project->roleFor($user) === ProjectRole::Admin;
    }

    /**
     * Projects can only be deleted once they contain no objects.
     */
    public function delete(User $user, Project $project): bool
    {
        return $user->administers($project) && ! $project->configObjects()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
