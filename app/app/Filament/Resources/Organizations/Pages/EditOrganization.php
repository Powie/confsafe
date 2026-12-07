<?php

namespace App\Filament\Resources\Organizations\Pages;

use App\Filament\Resources\Organizations\OrganizationResource;
use App\Models\ConfigObject;
use App\Models\Organization;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * @property Organization $record
 */
class EditOrganization extends EditRecord
{
    protected static string $resource = OrganizationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
            $this->getRelationManagersContentComponent(),
            $this->dangerZone(),
        ]);
    }

    /**
     * Actions that break existing addresses or delete data.
     */
    private function dangerZone(): Section
    {
        return Section::make(__('Danger zone'))
            ->description(__("These actions affect every pipeline that uses this organization's addresses."))
            ->icon(Heroicon::OutlinedExclamationTriangle)
            ->iconColor('danger')
            ->columnSpanFull()
            ->visible(fn (): bool => auth()->user()?->can('changeSlug', $this->record) || auth()->user()?->can('deleteWithProjects', $this->record))
            ->components([
                Actions::make([
                    $this->changeSlugAction(),
                    $this->deleteAction(),
                ])->key('danger-zone-actions'),
            ]);
    }

    private function changeSlugAction(): Action
    {
        return Action::make('changeSlug')
            ->label(__('Change key'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('warning')
            ->authorize('changeSlug')
            ->modalDescription(fn (): string => __('Every address of this organization changes from :old.… to the new key. Pipelines and CLI calls using the old addresses stop working.', ['old' => $this->record->slug]))
            ->schema([
                TextInput::make('slug')
                    ->label(__('New key'))
                    ->helperText(__('Lowercase letters and digits, at most 5 characters.'))
                    ->required()
                    ->maxLength(5)
                    ->regex(Organization::SLUG_PATTERN)
                    ->notIn(fn (): array => [$this->record->slug])
                    ->unique(Organization::class, 'slug', ignorable: fn (): Organization => $this->record),
            ])
            ->action(function (array $data): void {
                $this->record->update(['slug' => $data['slug']]);
                $this->refreshFormData(['slug']);

                Notification::make()->success()->title(__('Key changed to :slug', ['slug' => $data['slug']]))->send();
            });
    }

    private function deleteAction(): Action
    {
        return Action::make('deleteOrganization')
            ->label(__('Delete organization'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->authorize('deleteWithProjects')
            ->modalHeading(__('Delete organization'))
            ->modalDescription(fn (): string => __('Deletes the organization with :projects projects and :objects objects, including all versions, environments, members and API tokens. This cannot be undone.', [
                'projects' => $this->record->projects()->count(),
                'objects' => ConfigObject::query()->whereIn('project_id', $this->record->projects()->select('id'))->count(),
            ]))
            ->modalSubmitActionLabel(__('Delete organization'))
            ->schema([
                TextInput::make('confirmation')
                    ->label(fn (): string => __('Type the key :slug to confirm', ['slug' => $this->record->slug]))
                    ->required()
                    ->in(fn (): array => [$this->record->slug])
                    ->validationMessages(['in' => __('The key does not match.')]),
            ])
            ->action(function (): void {
                $name = $this->record->name;
                $this->record->deleteWithProjects();

                Notification::make()->success()->title(__('Organization :name deleted', ['name' => $name]))->send();

                $this->redirect(OrganizationResource::getUrl('index'));
            });
    }
}
