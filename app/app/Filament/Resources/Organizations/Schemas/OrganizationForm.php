<?php

namespace App\Filament\Resources\Organizations\Schemas;

use App\Enums\UserRole;
use App\Models\Organization;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class OrganizationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('slug')
                            ->label(__('Slug'))
                            ->helperText(__('Prefix of every object address. Lowercase letters and digits, at most 5 characters. Can only be changed in the danger zone.'))
                            ->required()
                            ->maxLength(5)
                            ->regex(Organization::SLUG_PATTERN)
                            ->unique(ignoreRecord: true)
                            // Changing the slug breaks every pipeline that uses the organization's addresses; see the danger zone.
                            ->disabledOn('edit'),
                        Select::make('owners')
                            ->label(__('Owners'))
                            ->helperText(__('Owners manage all projects of the organization. Only global admins can be owners.'))
                            ->relationship('owners', 'name', fn (Builder $query) => $query->where('role', UserRole::GlobalAdmin->value)->orderBy('name'))
                            ->multiple()
                            ->preload()
                            ->searchable(),
                        Textarea::make('description')
                            ->label(__('Description'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
