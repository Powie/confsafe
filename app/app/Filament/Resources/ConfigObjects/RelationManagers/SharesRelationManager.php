<?php

namespace App\Filament\Resources\ConfigObjects\RelationManagers;

use App\Models\SecretShare;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * One-time links of an object, for those who may see its content.
 */
class SharesRelationManager extends RelationManager
{
    protected static string $relationship = 'shares';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Share links');
    }

    protected static function getModelLabel(): ?string
    {
        return __('Share link');
    }

    protected static function getPluralModelLabel(): ?string
    {
        return __('Share links');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Auth::user()?->can('viewContent', $ownerRecord) ?? false;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    #[On('shares-changed')]
    public function refreshShares(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('creator'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime(),
                TextColumn::make('creator.name')
                    ->label(__('Created by'))
                    ->placeholder('—'),
                TextColumn::make('version')
                    ->label(__('Version')),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (SecretShare $record): string => match (true) {
                        $record->consumed_at !== null => __('Viewed'),
                        $record->revoked_at !== null => __('Revoked'),
                        ! $record->expires_at->isFuture() => __('Expired'),
                        default => __('Open'),
                    })
                    ->color(fn (SecretShare $record): string => $record->isAvailable() ? 'warning' : 'gray'),
                TextColumn::make('expires_at')
                    ->label(__('Expires'))
                    ->dateTime(),
                TextColumn::make('consumed_at')
                    ->label(__('Viewed'))
                    ->dateTime()
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label(__('Revoke'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (SecretShare $record): bool => $record->isAvailable())
                    ->authorize(fn (): bool => Auth::user()?->can('viewContent', $this->getOwnerRecord()) ?? false)
                    ->action(fn (SecretShare $record) => $record->revoke()),
            ]);
    }
}
