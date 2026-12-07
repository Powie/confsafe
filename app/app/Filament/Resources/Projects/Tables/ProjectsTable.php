<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Support\CurrentOrganization;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => CurrentOrganization::apply($query))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('environments_count')
                    ->label(__('Environments'))
                    ->counts('environments')
                    ->sortable(),
                TextColumn::make('config_objects_count')
                    ->label(__('Objects'))
                    ->counts('configObjects')
                    ->sortable(),
                TextColumn::make('members_count')
                    ->label(__('Members'))
                    ->counts('members')
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
