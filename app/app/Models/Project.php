<?php

namespace App\Models;

use App\Enums\ProjectRole;
use App\Observers\ProjectAuditObserver;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy(ProjectAuditObserver::class)]
#[Fillable(['organization_id', 'slug', 'name', 'description', 'created_by'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * Slugs are part of object addresses: lowercase letters and digits, at most 16 characters.
     */
    public const SLUG_PATTERN = '/^[a-z0-9]{1,16}$/';

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return HasMany<Environment, $this>
     */
    public function environments(): HasMany
    {
        return $this->hasMany(Environment::class)->orderBy('slug');
    }

    /**
     * @return HasOne<Environment, $this>
     */
    public function defaultEnvironment(): HasOne
    {
        return $this->hasOne(Environment::class)->where('is_default', true);
    }

    /**
     * @return HasMany<ConfigObject, $this>
     */
    public function configObjects(): HasMany
    {
        return $this->hasMany(ConfigObject::class);
    }

    /**
     * @return BelongsToMany<User, $this, ProjectMembership, 'membership'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(ProjectMembership::class)
            ->as('membership')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<ApiToken, $this>
     */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /**
     * @return HasMany<ApiAccessLog, $this>
     */
    public function apiAccessLogs(): HasMany
    {
        return $this->hasMany(ApiAccessLog::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function roleFor(User $user): ?ProjectRole
    {
        $role = $this->members()->whereKey($user->getKey())->first()?->membership->role;

        return $role instanceof ProjectRole ? $role : null;
    }

    /**
     * Projects the user may see: all for super admins, otherwise their
     * memberships plus the projects of organizations they own.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeAccessibleBy(Builder $query, User $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->whereHas('members', fn (Builder $members) => $members->whereKey($user->getKey()))
            ->orWhereHas('organization', fn (Builder $organizations) => $organizations->ownedBy($user)));
    }

    /**
     * Projects the user may edit: all for super admins, otherwise those where
     * they are project admin plus the projects of organizations they own.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeAdministeredBy(Builder $query, User $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->whereHas('members', fn (Builder $members) => $members
                ->whereKey($user->getKey())
                ->where('project_user.role', ProjectRole::Admin->value))
            ->orWhereHas('organization', fn (Builder $organizations) => $organizations->ownedBy($user)));
    }
}
