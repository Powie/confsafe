<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * The active organization, chosen in the sidebar switcher. Projects and
 * objects are always listed, created and edited inside it. It narrows what
 * is shown; access rights are decided by the policies alone.
 */
class CurrentOrganization
{
    public const SESSION_KEY = 'confsafe.organization_id';

    /**
     * Organizations the user can choose from, ordered by name.
     *
     * @return array<int, string>
     */
    public static function options(User $user): array
    {
        return Organization::query()->visibleTo($user)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * The active organization. Without a valid choice (first visit, or the
     * user lost access) the first visible organization becomes active. Null
     * only if the user cannot see any organization.
     */
    public static function id(?User $user = null): ?int
    {
        $user ??= Auth::user();

        if (! $user instanceof User) {
            return null;
        }

        $chosen = session(self::SESSION_KEY);
        $visible = Organization::query()->visibleTo($user);

        if (is_int($chosen) && (clone $visible)->whereKey($chosen)->exists()) {
            return $chosen;
        }

        $first = $visible->orderBy('name')->value('id');

        // The session belongs to the signed-in user, not to users checked by a policy.
        if ($user->is(Auth::user())) {
            self::set($first);
        }

        return $first;
    }

    public static function set(?int $id): void
    {
        $id === null ? session()->forget(self::SESSION_KEY) : session([self::SESSION_KEY => $id]);
    }

    /**
     * Make the organization of an opened record the active one, so the record
     * is always edited inside its organization.
     */
    public static function follow(Project $project): void
    {
        if (self::id() === $project->organization_id) {
            return;
        }

        $user = Auth::user();

        if (! $user instanceof User || ! array_key_exists($project->organization_id, self::options($user))) {
            return;
        }

        self::set($project->organization_id);

        Notification::make()
            ->title(__('Switched to organization :name', ['name' => $project->organization->name]))
            ->info()
            ->send();
    }

    /**
     * Restrict a project query to the active organization.
     *
     * @param  Builder<Project>  $projects
     * @return Builder<Project>
     */
    public static function apply(Builder $projects): Builder
    {
        $id = self::id();

        return $id === null
            ? $projects->whereRaw('1 = 0')
            : $projects->where('projects.organization_id', $id);
    }
}
