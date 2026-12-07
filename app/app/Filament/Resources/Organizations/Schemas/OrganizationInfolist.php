<?php

namespace App\Filament\Resources\Organizations\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrganizationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextEntry::make('name')
                            ->label(__('Name')),
                        TextEntry::make('slug')
                            ->label(__('Slug')),
                        TextEntry::make('owners.name')
                            ->label(__('Owners'))
                            ->badge()
                            ->placeholder(__('None')),
                        TextEntry::make('description')
                            ->label(__('Description'))
                            ->placeholder(__('None'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
