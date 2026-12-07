<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SecurityEventType: string implements HasLabel
{
    case LoginSucceeded = 'login_succeeded';
    case LoginFailed = 'login_failed';
    case LoginLockedOut = 'login_locked_out';
    case Logout = 'logout';
    case PasswordReset = 'password_reset';
    case PasskeyRegistered = 'passkey_registered';
    case PasskeyDeleted = 'passkey_deleted';
    case OauthAccountLinked = 'oauth_account_linked';
    case OauthLoginRejected = 'oauth_login_rejected';
    case UserCreated = 'user_created';
    case UserUpdated = 'user_updated';
    case UserDeleted = 'user_deleted';
    case OrganizationCreated = 'organization_created';
    case OrganizationUpdated = 'organization_updated';
    case OrganizationDeleted = 'organization_deleted';
    case OwnerAdded = 'owner_added';
    case OwnerRemoved = 'owner_removed';
    case ProjectCreated = 'project_created';
    case ProjectUpdated = 'project_updated';
    case ProjectDeleted = 'project_deleted';
    case EnvironmentCreated = 'environment_created';
    case EnvironmentUpdated = 'environment_updated';
    case EnvironmentDeleted = 'environment_deleted';
    case MemberAdded = 'member_added';
    case MemberRoleChanged = 'member_role_changed';
    case MemberRemoved = 'member_removed';
    case ObjectCreated = 'object_created';
    case ObjectUpdated = 'object_updated';
    case ObjectDeleted = 'object_deleted';
    case ObjectVersionCreated = 'object_version_created';
    case ObjectContentRevealed = 'object_content_revealed';
    case ObjectContentDownloaded = 'object_content_downloaded';
    case TokenCreated = 'token_created';
    case TokenRevoked = 'token_revoked';
    case DotenvImported = 'dotenv_imported';
    case EnvironmentCopied = 'environment_copied';
    case ShareCreated = 'share_created';
    case ShareViewed = 'share_viewed';
    case ShareRevoked = 'share_revoked';
    case ContentReencrypted = 'content_reencrypted';
    case SettingsUpdated = 'settings_updated';

    public function getLabel(): string
    {
        return match ($this) {
            self::ContentReencrypted => __('Content re-encrypted'),
            self::SettingsUpdated => __('Settings updated'),
            self::ShareCreated => __('Share link created'),
            self::ShareViewed => __('Share link viewed'),
            self::ShareRevoked => __('Share link revoked'),
            self::DotenvImported => __('.env file imported'),
            self::EnvironmentCopied => __('Environment copied'),
            self::TokenCreated => __('API token created'),
            self::TokenRevoked => __('API token revoked'),
            self::OrganizationCreated => __('Organization created'),
            self::OrganizationUpdated => __('Organization updated'),
            self::OrganizationDeleted => __('Organization deleted'),
            self::OwnerAdded => __('Owner added'),
            self::OwnerRemoved => __('Owner removed'),
            self::ProjectCreated => __('Project created'),
            self::ProjectUpdated => __('Project updated'),
            self::ProjectDeleted => __('Project deleted'),
            self::EnvironmentCreated => __('Environment created'),
            self::EnvironmentUpdated => __('Environment updated'),
            self::EnvironmentDeleted => __('Environment deleted'),
            self::MemberAdded => __('Member added'),
            self::MemberRoleChanged => __('Member role changed'),
            self::MemberRemoved => __('Member removed'),
            self::ObjectCreated => __('Object created'),
            self::ObjectUpdated => __('Object updated'),
            self::ObjectDeleted => __('Object deleted'),
            self::ObjectVersionCreated => __('Object version created'),
            self::ObjectContentRevealed => __('Object content revealed'),
            self::ObjectContentDownloaded => __('Object content downloaded'),
            self::LoginSucceeded => __('Login succeeded'),
            self::LoginFailed => __('Login failed'),
            self::LoginLockedOut => __('Login locked out'),
            self::Logout => __('Logout'),
            self::PasswordReset => __('Password reset'),
            self::PasskeyRegistered => __('Passkey registered'),
            self::PasskeyDeleted => __('Passkey deleted'),
            self::OauthAccountLinked => __('OAuth account linked'),
            self::OauthLoginRejected => __('OAuth login rejected'),
            self::UserCreated => __('User created'),
            self::UserUpdated => __('User updated'),
            self::UserDeleted => __('User deleted'),
        };
    }
}
