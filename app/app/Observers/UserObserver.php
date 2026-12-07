<?php

namespace App\Observers;

use App\Enums\SecurityEventType;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Records user management changes in the security log. Only the names of
 * changed attributes are stored, never their values for credentials.
 */
class UserObserver
{
    /**
     * Attributes whose changes are routine and not worth an audit entry.
     *
     * @var list<string>
     */
    private const IGNORED_ATTRIBUTES = ['remember_token', 'last_login_at', 'updated_at'];

    public function created(User $user): void
    {
        SecurityEvent::record(SecurityEventType::UserCreated, $this->actor(), $user, context: [
            'email' => $user->email,
            'role' => $user->role->value,
        ]);
    }

    public function updated(User $user): void
    {
        $changed = array_values(array_diff(array_keys($user->getChanges()), self::IGNORED_ATTRIBUTES));

        if ($changed === []) {
            return;
        }

        $context = ['changed' => $changed];

        if ($user->wasChanged('role')) {
            $context['role'] = $user->role->value;
        }

        if ($user->wasChanged('is_active')) {
            $context['is_active'] = $user->is_active;
        }

        SecurityEvent::record(SecurityEventType::UserUpdated, $this->actor(), $user, context: $context);
    }

    public function deleted(User $user): void
    {
        SecurityEvent::record(SecurityEventType::UserDeleted, $this->actor(), context: [
            'deleted_user_id' => $user->getKey(),
            'deleted_user_email' => $user->email,
        ]);
    }

    private function actor(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
