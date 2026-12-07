<?php

namespace App\Filament\Resources\ConfigObjects\Tables;

use App\Enums\ObjectType;
use App\Filament\Resources\ConfigObjects\Pages\ListConfigObjects;
use App\Models\ConfigObject;
use App\Models\Project;
use App\Models\User;
use App\Support\CurrentOrganization;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ConfigObjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('project', fn (Builder $projects) => self::forCurrentOrganization($table, $projects)))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('project.slug')
                    ->label(__('Project'))
                    ->fontFamily('mono')
                    ->sortable(),
                TextColumn::make('environment.slug')
                    ->label(__('Environment'))
                    ->fontFamily('mono')
                    ->placeholder(__('project-wide')),
                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge(),
                TextColumn::make('current_version')
                    ->label(__('Version'))
                    ->sortable(),
                TextColumn::make('valid_until')
                    ->label(__('Valid until'))
                    ->dateTime()
                    ->placeholder('—')
                    ->color(fn (ConfigObject $record): ?string => $record->isValidAt() ? null : 'danger')
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('project')
                    ->label(__('Project'))
                    ->relationship('project', 'name', fn (Builder $query) => self::forCurrentOrganization($table, self::user() ? $query->accessibleBy(self::user()) : $query))
                    ->searchable()
                    ->preload(),
                SelectFilter::make('environment')
                    ->label(__('Environment'))
                    ->relationship('environment', 'name', fn (Builder $query) => $query->whereHas(
                        'project',
                        fn (Builder $projects) => self::forCurrentOrganization($table, self::user() ? $projects->accessibleBy(self::user()) : $projects),
                    ))
                    ->searchable()
                    ->preload(),
                SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options(ObjectType::class),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(3)
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    /**
     * The organization switcher narrows the object list, but not the objects
     * shown on a project page, which belong to that project anyway.
     *
     * @param  Builder<Project>  $projects
     * @return Builder<Project>
     */
    private static function forCurrentOrganization(Table $table, Builder $projects): Builder
    {
        return $table->getLivewire() instanceof ListConfigObjects ? CurrentOrganization::apply($projects) : $projects;
    }

    private static function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
