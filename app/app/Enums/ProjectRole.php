<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Role of a user within a single project.
 */
enum ProjectRole: string implements HasLabel
{
    /** May edit the project, its environments, members and objects. */
    case Admin = 'admin';

    /** May read parameters and config files; never sees secrets, keys, binaries or tokens. */
    case Reader = 'reader';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => __('Project admin'),
            self::Reader => __('Reader'),
        };
    }
}
