<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

/**
 * Only super admins create organizations and assign owners. Owners (global
 * admins) may look at their organizations and manage the projects in them.
 */
class OrganizationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isGlobalAdmin();
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->isSuperAdmin() || $user->ownsOrganization($organization);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Organizations can only be deleted once they contain no projects.
     */
    public function delete(User $user, Organization $organization): bool
    {
        return $user->isSuperAdmin() && ! $organization->projects()->exists();
    }

    /**
     * Danger zone: delete the organization including all projects and objects.
     */
    public function deleteWithProjects(User $user, Organization $organization): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Danger zone: change the short key that prefixes every address.
     */
    public function changeSlug(User $user, Organization $organization): bool
    {
        return $user->isSuperAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
