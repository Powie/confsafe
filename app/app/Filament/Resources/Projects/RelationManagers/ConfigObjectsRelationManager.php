<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Filament\Resources\ConfigObjects\ConfigObjectResource;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Objects of the project, using the object resource's table. New objects are
 * created on the object create page, which handles content and versions.
 */
class ConfigObjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'configObjects';

    protected static ?string $relatedResource = ConfigObjectResource::class;

    /**
     * Re-render after imports and environment copies, which run in other components.
     */
    #[On('objects-changed')]
    public function refreshObjects(): void {}

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Objects');
    }

    public function table(Table $table): Table
    {
        return $table
            ->headerActions([
                Action::make('createObject')
                    ->label(__('New object'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => auth()->user()?->can('update', $this->getOwnerRecord()) ?? false)
                    ->url(fn (): string => ConfigObjectResource::getUrl('create', ['project' => $this->getOwnerRecord()->getKey()])),
            ]);
    }
}
