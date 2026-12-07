<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Organization;
use App\Models\Project;
use App\Support\CurrentOrganization;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        CurrentOrganization::follow($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->moveAction(),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * Move the project to another organization. Its addresses take the new
     * organization's prefix, so targets with a project of the same slug are not offered.
     */
    private function moveAction(): Action
    {
        return Action::make('move')
            ->label(__('Move to organization'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->authorize('move')
            ->modalDescription(__('The owners of the target organization will manage this project. Object addresses change to the prefix of the target organization.'))
            ->schema([
                Select::make('organization_id')
                    ->label(__('Organization'))
                    ->options(fn (Project $record): array => Organization::query()
                        ->whereKeyNot($record->organization_id)
                        ->whereDoesntHave('projects', fn ($projects) => $projects->where('slug', $record->slug))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->required(),
            ])
            ->action(function (Project $record, array $data): void {
                $record->update(['organization_id' => $data['organization_id']]);
                CurrentOrganization::follow($record->refresh());
            });
    }
}
