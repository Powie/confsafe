<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ObjectType: string implements HasColor, HasLabel
{
    case Secret = 'secret';
    case Parameter = 'parameter';
    case ConfigFile = 'config_file';
    case Key = 'key';
    case Binary = 'binary';
    case ParameterList = 'parameter_list';
    case SecretList = 'secret_list';

    /**
     * Content of these types is encrypted with the master key and hidden from readers.
     */
    public function isSensitive(): bool
    {
        return in_array($this, [self::Secret, self::Key, self::Binary, self::SecretList], true);
    }

    /**
     * Several KEY=VALUE pairs in .env format, kept together in one object.
     */
    public function isList(): bool
    {
        return in_array($this, [self::ParameterList, self::SecretList], true);
    }

    /**
     * Objects of these types can have a validity period.
     */
    public function hasValidity(): bool
    {
        return in_array($this, [self::Secret, self::Key, self::SecretList], true);
    }

    /**
     * Multi-line text edited in a textarea (as opposed to a single value or a file upload).
     */
    public function isMultiline(): bool
    {
        return in_array($this, [self::ConfigFile, self::Key, self::ParameterList, self::SecretList], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Secret => __('Secret'),
            self::Parameter => __('Parameter'),
            self::ConfigFile => __('Config file'),
            self::Key => __('Key'),
            self::Binary => __('Binary file'),
            self::ParameterList => __('Parameter list'),
            self::SecretList => __('Secret list'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Secret, self::Key, self::Binary, self::SecretList => 'danger',
            self::Parameter, self::ParameterList => 'gray',
            self::ConfigFile => 'info',
        };
    }
}
