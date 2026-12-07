<?php

namespace App\Filament\Resources\Projects\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProjectInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->columns(3)
                    ->components([
                        TextEntry::make('name')
                            ->label(__('Name')),
                        TextEntry::make('slug')
                            ->label(__('Slug'))
                            ->fontFamily('mono')
                            ->copyable(),
                        TextEntry::make('organization.name')
                            ->label(__('Organization')),
                        TextEntry::make('defaultEnvironment.slug')
                            ->label(__('Default environment'))
                            ->placeholder(__('None')),
                        TextEntry::make('description')
                            ->label(__('Description'))
                            ->placeholder(__('None'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
