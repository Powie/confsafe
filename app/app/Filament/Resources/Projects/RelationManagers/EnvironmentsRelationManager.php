<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Enums\TransferMode;
use App\Filament\Resources\Projects\TransferNotification;
use App\Import\ObjectTransfer;
use App\Models\Environment;
use App\Models\Project;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;

/**
 * Environments of a project. Editing requires the "update" ability on the project.
 */
class EnvironmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'environments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Environments');
    }

    public function isReadOnly(): bool
    {
        return ! $this->canManage();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('Name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->label(__('Slug'))
                    ->helperText(__('Used in object addresses. Lowercase letters and digits, at most 16 characters. Cannot be changed later.'))
                    ->required()
                    ->regex(Project::SLUG_PATTERN)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('project_id', $this->getOwnerRecord()->getKey()))
                    ->disabledOn('edit'),
                Textarea::make('description')
                    ->label(__('Description'))
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name')),
                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->fontFamily('mono'),
                TextColumn::make('description')
                    ->label(__('Description'))
                    ->limit(60)
                    ->placeholder(__('None'))
                    ->toggleable(),
                IconColumn::make('is_default')
                    ->label(__('Default'))
                    ->boolean(),
                TextColumn::make('config_objects_count')
                    ->label(__('Objects'))
                    ->counts('configObjects'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->authorize(fn (): bool => $this->canManage()),
            ])
            ->recordActions([
                Action::make('makeDefault')
                    ->label(__('Make default'))
                    ->icon(Heroicon::OutlinedStar)
                    ->hidden(fn (Environment $record): bool => $record->is_default)
                    ->authorize('update')
                    ->action(fn (Environment $record) => $record->update(['is_default' => true])),
                $this->copyAction(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    /**
     * Copy all objects of an environment into another existing or new environment.
     */
    private function copyAction(): Action
    {
        $projectId = $this->getOwnerRecord()->getKey();

        return Action::make('copy')
            ->label(__('Copy'))
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->authorize('update')
            ->modalHeading(fn (Environment $record): string => __('Copy environment :name', ['name' => $record->name]))
            ->modalDescription(__('Copies all objects with their current content. Tokens are not copied; new objects start with version 1.'))
            ->modalSubmitActionLabel(__('Copy'))
            ->schema(fn (Environment $record): array => [
                Select::make('target_id')
                    ->label(__('Target environment'))
                    ->options(Environment::query()->where('project_id', $projectId)->whereKeyNot($record->getKey())->orderBy('slug')->pluck('name', 'id')->all())
                    ->placeholder(__('New environment'))
                    ->live(),
                TextInput::make('new_name')
                    ->label(__('Name'))
                    ->required()
                    ->maxLength(255)
                    ->visible(fn (Get $get): bool => blank($get('target_id'))),
                TextInput::make('new_slug')
                    ->label(__('Slug'))
                    ->helperText(__('Used in object addresses. Lowercase letters and digits, at most 16 characters. Cannot be changed later.'))
                    ->required()
                    ->regex(Project::SLUG_PATTERN)
                    ->unique(table: 'environments', column: 'slug', modifyRuleUsing: fn (Unique $rule) => $rule->where('project_id', $projectId))
                    ->visible(fn (Get $get): bool => blank($get('target_id'))),
                Radio::make('mode')
                    ->label(__('Existing objects'))
                    ->options(TransferMode::class)
                    ->default(TransferMode::OnlyNew)
                    ->required(),
            ])
            ->action(function (Environment $record, array $data) use ($projectId): void {
                $target = filled($data['target_id'] ?? null)
                    ? Environment::query()->where('project_id', $projectId)->whereKeyNot($record->getKey())->findOrFail($data['target_id'])
                    : Environment::create(['project_id' => $projectId, 'name' => $data['new_name'], 'slug' => $data['new_slug']]);
                $user = Auth::user();

                $result = app(ObjectTransfer::class)->copyEnvironment(
                    $record,
                    $target,
                    $data['mode'] instanceof TransferMode ? $data['mode'] : TransferMode::from($data['mode']),
                    $user instanceof User ? $user : null,
                );

                TransferNotification::send(__('Copied to :name', ['name' => $target->name]), $result);
                $this->dispatch('objects-changed');
            });
    }

    protected function canManage(): bool
    {
        return auth()->user()?->can('update', $this->getOwnerRecord()) ?? false;
    }
}
