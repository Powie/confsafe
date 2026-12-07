<?php

namespace App\Policies;

use App\Models\Environment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Environments follow their project: members may view, those who may update
 * the project may manage them. Environments with objects cannot be deleted.
 */
class EnvironmentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Environment $environment): bool
    {
        return Gate::forUser($user)->allows('view', $environment->project);
    }

    /**
     * Creation is authorized against the project in the relation manager.
     */
    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Environment $environment): bool
    {
        return Gate::forUser($user)->allows('update', $environment->project);
    }

    public function delete(User $user, Environment $environment): bool
    {
        return $this->update($user, $environment) && ! $environment->configObjects()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
