<?php

namespace App\Models;

use App\Observers\ProjectAuditObserver;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Groups projects. Owners (global admins) manage all projects of their
 * organizations; only super admins create organizations and assign owners.
 */
#[ObservedBy(ProjectAuditObserver::class)]
#[Fillable(['name', 'slug', 'description', 'created_by'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    /** Short key that prefixes every address: org.project[.environment].name */
    public const SLUG_PATTERN = '/^[a-z0-9]{1,5}$/';

    /**
     * Delete the organization with all of its projects. Objects are deleted one
     * by one so every deletion is recorded in the security log; versions,
     * shares, environments, memberships and tokens go with them.
     */
    public function deleteWithProjects(): void
    {
        DB::transaction(function (): void {
            foreach ($this->projects()->with('configObjects')->get() as $project) {
                $project->configObjects->each->delete();
                $project->delete();
            }

            $this->delete();
        });
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class)->orderBy('name');
    }

    /**
     * @return BelongsToMany<User, $this, OrganizationOwnership, 'ownership'>
     */
    public function owners(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(OrganizationOwnership::class)
            ->as('ownership')
            ->withTimestamps();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Organizations the user manages: all for super admins, otherwise those a
     * global admin owns.
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if (! $user->isGlobalAdmin()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('owners', fn (Builder $owners) => $owners->whereKey($user->getKey()));
    }

    /**
     * Organizations the user can see: those they manage plus those of projects
     * they are a member of.
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->when($user->isGlobalAdmin(), fn (Builder $query) => $query
                ->orWhereHas('owners', fn (Builder $owners) => $owners->whereKey($user->getKey())))
            ->orWhereHas('projects.members', fn (Builder $members) => $members->whereKey($user->getKey())));
    }
}
