<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Account'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label(__('Email'))
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Select::make('role')
                            ->label(__('Role'))
                            ->options(UserRole::class)
                            ->default(UserRole::User)
                            ->required()
                            ->disabled(fn (?User $record): bool => self::isCurrentUser($record))
                            ->helperText(fn (?User $record): ?string => self::isCurrentUser($record) ? __('You cannot change your own role.') : null),
                        Toggle::make('is_active')
                            ->label(__('Active'))
                            ->default(true)
                            ->inline(false)
                            ->disabled(fn (?User $record): bool => self::isCurrentUser($record)),
                        Select::make('locale')
                            ->label(__('Language'))
                            ->options(config('confsafe.locales'))
                            ->placeholder(__('Browser language'))
                            ->in(array_keys(config('confsafe.locales'))),
                    ]),
                Section::make(__('Password'))
                    ->columnSpanFull()
                    ->description(fn (string $operation): string => $operation === 'create'
                        ? __('At least 16 characters.')
                        : __('Leave empty to keep the current password.'))
                    ->columns(2)
                    ->components([
                        TextInput::make('password')
                            ->label(__('Password'))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->rule(Password::defaults())
                            ->same('passwordConfirmation')
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        TextInput::make('passwordConfirmation')
                            ->label(__('Confirm password'))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (Get $get): bool => filled($get('password')))
                            ->dehydrated(false),
                    ]),
            ]);
    }

    private static function isCurrentUser(?User $record): bool
    {
        return $record !== null && $record->is(Auth::user());
    }
}
