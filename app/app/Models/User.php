<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Observers\UserObserver;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

#[ObservedBy(UserObserver::class)]
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasLocalePreference, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable;

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    /**
     * Language for notifications, also when they are sent from the queue.
     */
    public function preferredLocale(): string
    {
        return $this->locale ?? config('app.locale');
    }

    /**
     * @return BelongsToMany<Project, $this, ProjectMembership, 'membership'>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)
            ->using(ProjectMembership::class)
            ->as('membership')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Organizations this user is an owner of. Ownership only grants rights
     * while the user is a global admin, see ownsOrganization().
     *
     * @return BelongsToMany<Organization, $this, OrganizationOwnership, 'ownership'>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->using(OrganizationOwnership::class)
            ->as('ownership')
            ->withTimestamps();
    }

    public function ownsOrganization(Organization|int $organization): bool
    {
        return $this->isGlobalAdmin()
            && $this->organizations()->whereKey($organization instanceof Organization ? $organization->getKey() : $organization)->exists();
    }

    /**
     * Super admins and owners of the project's organization may do everything
     * with a project, independent of project memberships.
     */
    public function administers(Project $project): bool
    {
        return $this->isSuperAdmin() || $this->ownsOrganization($project->organization_id);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    /**
     * Global admins may own organizations. Super admins include this role.
     */
    public function isGlobalAdmin(): bool
    {
        return in_array($this->role, [UserRole::SuperAdmin, UserRole::GlobalAdmin], true);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }
}
