<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Enums\ObjectType;
use App\Enums\TransferMode;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\TransferNotification;
use App\Import\ObjectTransfer;
use App\Models\Project;
use App\Models\User;
use App\Support\CurrentOrganization;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ViewProject extends ViewRecord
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
            $this->importDotenvAction(),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }

    private function importDotenvAction(): Action
    {
        return Action::make('importDotenv')
            ->label(__('Import .env'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->authorize('update')
            ->modalHeading(__('Import .env file'))
            ->modalDescription(__('Creates one object per KEY=VALUE line. Comments, empty lines and invalid lines are skipped.'))
            ->modalSubmitActionLabel(__('Import'))
            ->schema([
                Select::make('environment_id')
                    ->label(__('Target'))
                    ->options(fn (Project $record): array => $record->environments()->pluck('name', 'id')->all())
                    ->placeholder(__('All environments (project-wide)')),
                Radio::make('type')
                    ->label(__('Import as'))
                    ->options([
                        ObjectType::Parameter->value => ObjectType::Parameter->getLabel(),
                        ObjectType::Secret->value => ObjectType::Secret->getLabel(),
                    ])
                    ->default(ObjectType::Parameter->value)
                    ->inline()
                    ->required(),
                Radio::make('mode')
                    ->label(__('Existing objects'))
                    ->options(TransferMode::class)
                    ->default(TransferMode::OnlyNew)
                    ->required(),
                FileUpload::make('file')
                    ->label(__('.env file'))
                    ->storeFiles(false)
                    ->maxSize(1024)
                    ->required(fn (Get $get): bool => blank($get('content'))),
                Textarea::make('content')
                    ->label(__('Or paste the content'))
                    ->rows(8)
                    ->extraInputAttributes(['style' => 'font-family: ui-monospace, monospace;', 'spellcheck' => 'false']),
            ])
            ->action(function (Project $record, array $data): void {
                $file = Arr::first(Arr::wrap($data['file'] ?? null));
                $content = $file instanceof TemporaryUploadedFile ? $file->get() : (string) ($data['content'] ?? '');
                $file instanceof TemporaryUploadedFile && $file->delete();

                $environment = filled($data['environment_id'] ?? null)
                    ? $record->environments()->whereKey($data['environment_id'])->firstOrFail()
                    : null;
                $user = Auth::user();

                $result = app(ObjectTransfer::class)->importDotenv(
                    $record,
                    $environment,
                    $content,
                    ObjectType::from($data['type']),
                    $data['mode'] instanceof TransferMode ? $data['mode'] : TransferMode::from($data['mode']),
                    $user instanceof User ? $user : null,
                );

                TransferNotification::send(__('Import finished'), $result);
                $this->dispatch('objects-changed');
            });
    }
}
