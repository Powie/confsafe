<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Enums\ProjectRole;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Project members and their project role. Managing requires the "update" ability on the project.
 */
class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Members');
    }

    /**
     * Visible to everyone who can view the project; the default would check
     * viewAny on users, which only super admins may do.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view', $ownerRecord) ?? false;
    }

    public function isReadOnly(): bool
    {
        return ! $this->canManage();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                self::roleField(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable(),
                TextColumn::make('email')
                    ->label(__('Email'))
                    ->searchable(),
                TextColumn::make('membership.role')
                    ->label(__('Role'))
                    ->badge(),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label(__('Add member'))
                    ->authorize(fn (): bool => $this->canManage())
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(fn (Builder $query) => $query->where('is_active', true))
                    ->recordSelectSearchColumns(['name', 'email'])
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        self::roleField(),
                    ]),
            ])
            ->recordActions([
                // Authorized against the project, not the UserPolicy (which only allows super admins).
                EditAction::make()
                    ->label(__('Change role'))
                    ->authorize(fn (): bool => $this->canManage()),
                DetachAction::make()
                    ->label(__('Remove'))
                    ->authorize(fn (): bool => $this->canManage()),
            ]);
    }

    private static function roleField(): Select
    {
        return Select::make('role')
            ->label(__('Role'))
            ->options(ProjectRole::class)
            ->default(ProjectRole::Reader)
            ->required();
    }

    protected function canManage(): bool
    {
        return auth()->user()?->can('update', $this->getOwnerRecord()) ?? false;
    }
}
