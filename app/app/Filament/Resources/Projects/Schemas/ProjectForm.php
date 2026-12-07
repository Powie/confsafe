<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Models\Organization;
use App\Models\Project;
use App\Support\CurrentOrganization;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        // New projects belong to the active organization; super admins move projects with a separate action.
                        TextEntry::make('organization')
                            ->label(__('Organization'))
                            ->state(fn (?Project $record): ?string => $record?->organization->name
                                ?? Organization::query()->whereKey(CurrentOrganization::id())->value('name'))
                            ->columnSpanFull(),
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label(__('Slug'))
                            ->helperText(__('Used in object addresses. Lowercase letters and digits, at most 16 characters. Cannot be changed later.'))
                            ->required()
                            ->regex(Project::SLUG_PATTERN)
                            // Unique per organization: the organization's slug prefixes every address.
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, ?Project $record): Unique => $rule
                                ->where('organization_id', $record?->organization_id ?? CurrentOrganization::id()))
                            // Changing the slug would break every pipeline that uses the project's addresses.
                            ->disabledOn('edit'),
                        Textarea::make('description')
                            ->label(__('Description'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
