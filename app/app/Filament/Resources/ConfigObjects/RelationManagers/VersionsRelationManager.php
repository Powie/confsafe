<?php

namespace App\Filament\Resources\ConfigObjects\RelationManagers;

use App\Filament\Resources\ConfigObjects\ObjectContentActions;
use App\Models\ConfigObject;
use App\Models\ObjectVersion;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;

/**
 * Version history. Versions are immutable; the only write action is restoring
 * an older version, which creates a new one.
 */
class VersionsRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Versions');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        /** @var ConfigObject $object */
        $object = $this->getOwnerRecord();

        return $table
            ->recordTitleAttribute('version')
            ->modifyQueryUsing(fn ($query) => $query->with(['creator', 'configObject.project', 'configObject.environment']))
            ->defaultSort('version', 'desc')
            ->columns([
                TextColumn::make('version')
                    ->label(__('Version'))
                    ->badge()
                    ->color(fn (ObjectVersion $record): string => $record->version === $object->current_version ? 'success' : 'gray'),
                TextColumn::make('size')
                    ->label(__('Size'))
                    ->formatStateUsing(fn (int $state): string => Number::fileSize($state)),
                TextColumn::make('filename')
                    ->label(__('File'))
                    ->placeholder('—'),
                TextColumn::make('restored_from_version')
                    ->label(__('Restored from'))
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '' : __('Version :version', ['version' => $state]))
                    ->placeholder('—'),
                TextColumn::make('creator.name')
                    ->label(__('Created by'))
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime(),
                TextColumn::make('last_accessed_at')
                    ->label(__('Last accessed'))
                    ->since()
                    ->placeholder(__('Never')),
            ])
            ->recordActions([
                ObjectContentActions::reveal(fn (ObjectVersion $record) => $record),
                ObjectContentActions::download(fn (ObjectVersion $record) => $record),
                ObjectContentActions::restore($object),
            ]);
    }
}
