<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Models\ApiAccessLog;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Read-only API access log of a project, for those who manage its tokens.
 */
class ApiAccessLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'apiAccessLogs';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('API access');
    }

    protected static function getModelLabel(): ?string
    {
        return __('API request');
    }

    protected static function getPluralModelLabel(): ?string
    {
        return __('API requests');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Auth::user()?->can('update', $ownerRecord) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('apiToken'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Time'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('apiToken.name')
                    ->label(__('Token'))
                    ->fontFamily('mono')
                    ->placeholder('—'),
                TextColumn::make('action')
                    ->label(__('Action'))
                    ->fontFamily('mono'),
                TextColumn::make('address')
                    ->label(__('Address'))
                    ->fontFamily('mono')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('version')
                    ->label(__('Version'))
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(fn (ApiAccessLog $record): string => $record->status < 400 ? 'success' : 'danger'),
                TextColumn::make('error')
                    ->label(__('Error'))
                    ->fontFamily('mono')
                    ->placeholder('—'),
                TextColumn::make('ip_address')
                    ->label(__('IP address'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('failed')
                    ->label(__('Failed requests only'))
                    ->query(fn (Builder $query) => $query->where('status', '>=', 400)),
            ]);
    }
}
