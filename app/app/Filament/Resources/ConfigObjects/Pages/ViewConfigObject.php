<?php

namespace App\Filament\Resources\ConfigObjects\Pages;

use App\Enums\ObjectType;
use App\Filament\Resources\ConfigObjects\ConfigObjectResource;
use App\Filament\Resources\ConfigObjects\ObjectContentActions;
use App\Models\ConfigObject;
use App\Models\SecretShare;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\SystemSettings;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewConfigObject extends ViewRecord
{
    protected static string $resource = ConfigObjectResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        CurrentOrganization::follow($this->getRecord()->project);
    }

    protected function getHeaderActions(): array
    {
        return [
            ObjectContentActions::reveal(fn (ConfigObject $record) => $record->latestVersion),
            ObjectContentActions::download(fn (ConfigObject $record) => $record->latestVersion),
            $this->shareAction(),
            EditAction::make(),
            DeleteAction::make()
                ->modalDescription(__('The object and all of its versions will be deleted permanently.')),
        ];
    }

    /**
     * Create a one-time link to the current content.
     */
    private function shareAction(): Action
    {
        return Action::make('share')
            ->label(__('Share'))
            ->icon(Heroicon::OutlinedLink)
            ->color('gray')
            ->visible(fn (ConfigObject $record): bool => $record->type !== ObjectType::Binary && $record->latestVersion !== null)
            ->authorize('viewContent')
            ->modalHeading(__('Create one-time link'))
            ->modalDescription(__('Anyone with the link can view the current content once. The link stops working after the first view or when it expires.'))
            ->modalSubmitActionLabel(__('Create link'))
            ->schema([
                Select::make('hours')
                    ->label(__('Valid for'))
                    ->options(fn (SystemSettings $settings): array => collect($settings->shareLinkHours())->mapWithKeys(fn (int $hours): array => [
                        $hours => trans_choice(':count hour|:count hours', $hours, ['count' => $hours]),
                    ])->all())
                    ->default(fn (SystemSettings $settings): int => collect($settings->shareLinkHours())->filter(fn (int $hours): bool => $hours <= 24)->last() ?? $settings->shareLinkHours()[0])
                    ->required(),
            ])
            ->action(function (ConfigObject $record, array $data): void {
                $hours = (int) $data['hours'];
                abort_unless(in_array($hours, app(SystemSettings::class)->shareLinkHours(), true), 422);

                $user = Auth::user();
                [, $token] = SecretShare::issue($record->latestVersion, $hours, $user instanceof User ? $user : null);

                $this->replaceMountedAction('shareLink', ['url' => route('share.show', $token)]);
                $this->dispatch('shares-changed');
            });
    }

    /**
     * Shows a freshly created link once; mounted by the share action.
     */
    public function shareLinkAction(): Action
    {
        return Action::make('shareLink')
            ->modalHeading(__('Copy the link now'))
            ->modalDescription(__('It is shown only once and cannot be displayed again.'))
            ->schema(fn (array $arguments): array => [
                TextEntry::make('url')
                    ->hiddenLabel()
                    ->state($arguments['url'] ?? '')
                    ->fontFamily('mono')
                    ->copyable(),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Done'));
    }
}
