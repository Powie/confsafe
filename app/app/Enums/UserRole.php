<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Global role of a user. Project-specific roles (project admin, reader) are
 * assigned per project membership and are not part of this enum.
 */
enum UserRole: string implements HasLabel
{
    case SuperAdmin = 'super_admin';
    case GlobalAdmin = 'global_admin';
    case User = 'user';

    public function getLabel(): string
    {
        return match ($this) {
            self::SuperAdmin => __('Super Admin'),
            self::GlobalAdmin => __('Global Admin'),
            self::User => __('User'),
        };
    }
}
