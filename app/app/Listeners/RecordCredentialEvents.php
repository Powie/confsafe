<?php

namespace App\Listeners;

use App\Enums\SecurityEventType;
use App\Models\SecurityEvent;
use App\Models\User;
use DutchCodingCompany\FilamentSocialite\Events\RegistrationNotEnabled;
use DutchCodingCompany\FilamentSocialite\Events\SocialiteUserConnected;
use DutchCodingCompany\FilamentSocialite\Events\UserNotAllowed;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;

/**
 * Writes passkey and OAuth account events to the security log. Credential
 * material and OAuth tokens are never recorded. Registered through Laravel's
 * listener discovery (handle* methods).
 */
class RecordCredentialEvents
{
    public function handlePasskeyRegistered(PasskeyRegistered $event): void
    {
        SecurityEvent::record(SecurityEventType::PasskeyRegistered, $this->user($event->user), context: [
            'passkey_id' => $event->passkey->getKey(),
            'name' => $event->passkey->name,
        ]);
    }

    public function handlePasskeyDeleted(PasskeyDeleted $event): void
    {
        SecurityEvent::record(SecurityEventType::PasskeyDeleted, $this->user($event->user), context: [
            'passkey_id' => $event->passkey->getKey(),
            'name' => $event->passkey->name,
        ]);
    }

    public function handleSocialiteUserConnected(SocialiteUserConnected $event): void
    {
        SecurityEvent::record(SecurityEventType::OauthAccountLinked, $this->user($event->socialiteUser->getUser()), context: [
            'provider' => $event->provider,
            'provider_user_id' => (string) $event->oauthUser->getId(),
        ]);
    }

    public function handleUserNotAllowed(UserNotAllowed $event): void
    {
        SecurityEvent::record(SecurityEventType::OauthLoginRejected, email: $event->oauthUser->getEmail(), context: [
            'provider' => request()->route('provider'),
            'reason' => 'no active account',
        ]);
    }

    public function handleRegistrationNotEnabled(RegistrationNotEnabled $event): void
    {
        SecurityEvent::record(SecurityEventType::OauthLoginRejected, email: $event->oauthUser->getEmail(), context: [
            'provider' => $event->provider,
            'reason' => 'registration disabled',
        ]);
    }

    private function user(mixed $user): ?User
    {
        return $user instanceof User ? $user : null;
    }
}
