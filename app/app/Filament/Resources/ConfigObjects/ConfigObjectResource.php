<?php

namespace App\Filament\Resources\ConfigObjects;

use App\Filament\Resources\ConfigObjects\Pages\CreateConfigObject;
use App\Filament\Resources\ConfigObjects\Pages\EditConfigObject;
use App\Filament\Resources\ConfigObjects\Pages\ListConfigObjects;
use App\Filament\Resources\ConfigObjects\Pages\ViewConfigObject;
use App\Filament\Resources\ConfigObjects\RelationManagers\SharesRelationManager;
use App\Filament\Resources\ConfigObjects\RelationManagers\VersionsRelationManager;
use App\Filament\Resources\ConfigObjects\Schemas\ConfigObjectForm;
use App\Filament\Resources\ConfigObjects\Schemas\ConfigObjectInfolist;
use App\Filament\Resources\ConfigObjects\Tables\ConfigObjectsTable;
use App\Models\ConfigObject;
use App\Models\Project;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ConfigObjectResource extends Resource
{
    protected static ?string $model = ConfigObject::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $slug = 'objects';

    public static function getModelLabel(): string
    {
        return __('Object');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Objects');
    }

    /**
     * Only objects of projects the user can access.
     *
     * @return Builder<ConfigObject>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = Auth::user();

        return parent::getEloquentQuery()
            ->with(['project.organization', 'environment'])
            ->when($user instanceof User, fn (Builder $query) => $query->whereHas(
                'project',
                fn (Builder $projects) => $projects->accessibleBy($user),
            ));
    }

    /**
     * Projects in which the user may create and edit objects.
     *
     * @return Builder<Project>
     */
    public static function editableProjects(User $user): Builder
    {
        return Project::query()
            ->administeredBy($user)
            ->orderBy('name');
    }

    public static function form(Schema $schema): Schema
    {
        return ConfigObjectForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ConfigObjectInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ConfigObjectsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            VersionsRelationManager::class,
            SharesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConfigObjects::route('/'),
            'create' => CreateConfigObject::route('/create'),
            'view' => ViewConfigObject::route('/{record}'),
            'edit' => EditConfigObject::route('/{record}/edit'),
        ];
    }
}
