<?php

namespace App\Policies;

use App\Models\ApiToken;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Tokens are managed by those who may update the project (project admins and
 * organization owners); readers never see tokens. Users may always revoke their own
 * user tokens.
 */
class ApiTokenPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ApiToken $apiToken): bool
    {
        return $user->is($apiToken->user) || Gate::forUser($user)->allows('update', $apiToken->project);
    }

    public function createFor(User $user, Project $project): bool
    {
        return Gate::forUser($user)->allows('update', $project);
    }

    public function revoke(User $user, ApiToken $apiToken): bool
    {
        return ! $apiToken->isRevoked() && $this->view($user, $apiToken);
    }

    public function update(User $user, ApiToken $apiToken): bool
    {
        return false;
    }

    public function delete(User $user, ApiToken $apiToken): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
