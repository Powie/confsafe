<?php

namespace App\Listeners;

use App\Enums\SecurityEventType;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Writes authentication events to the security log. Credentials are never
 * recorded, only the email address that was used. Registered through
 * Laravel's listener discovery (handle* methods).
 */
class RecordAuthenticationEvents
{
    public function handleLogin(Login $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;

        $user?->forceFill(['last_login_at' => now()])->saveQuietly();

        SecurityEvent::record(SecurityEventType::LoginSucceeded, $user, context: ['remember' => $event->remember]);
    }

    public function handleFailed(Failed $event): void
    {
        SecurityEvent::record(
            SecurityEventType::LoginFailed,
            $event->user instanceof User ? $event->user : null,
            email: is_string($event->credentials['email'] ?? null) ? $event->credentials['email'] : null,
        );
    }

    public function handleLockout(Lockout $event): void
    {
        SecurityEvent::record(SecurityEventType::LoginLockedOut, email: $event->request->string('email')->toString() ?: null);
    }

    public function handleLogout(Logout $event): void
    {
        SecurityEvent::record(SecurityEventType::Logout, $event->user instanceof User ? $event->user : null);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        SecurityEvent::record(SecurityEventType::PasswordReset, $event->user instanceof User ? $event->user : null);
    }
}
