<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * How .env imports and environment copies treat existing objects.
 */
enum TransferMode: string implements HasDescription, HasLabel
{
    case OnlyNew = 'only_new';
    case UpdateExisting = 'update_existing';
    case Overwrite = 'overwrite';

    public function createsMissing(): bool
    {
        return $this !== self::UpdateExisting;
    }

    public function updatesExisting(): bool
    {
        return $this !== self::OnlyNew;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::OnlyNew => __('Only add new'),
            self::UpdateExisting => __('Only update existing'),
            self::Overwrite => __('Add and overwrite all'),
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::OnlyNew => __('Existing objects stay unchanged.'),
            self::UpdateExisting => __('Only objects that already exist get a new version; nothing is added.'),
            self::Overwrite => __('Missing objects are added, existing ones get a new version.'),
        };
    }
}
