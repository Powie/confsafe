<?php

namespace App\Filament\Resources\ConfigObjects;

use App\Enums\ObjectType;
use App\Enums\SecurityEventType;
use App\Models\ConfigObject;
use App\Models\ObjectVersion;
use App\Models\SecurityEvent;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Actions shared by the object view page and the version history. Each
 * action receives a resolver that turns the current record into the object
 * version it acts on. Revealing and downloading content is logged.
 */
class ObjectContentActions
{
    /**
     * Show text content in a modal; for sensitive types this is the only way to see it.
     *
     * @param  Closure(mixed): ?ObjectVersion  $resolveVersion
     */
    public static function reveal(Closure $resolveVersion): Action
    {
        return Action::make('reveal')
            ->label(fn (mixed $record): string => self::object($resolveVersion($record))?->type->isSensitive() ? __('Reveal') : __('Show'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->visible(fn (mixed $record): bool => ($version = $resolveVersion($record)) !== null
                && $version->configObject->type !== ObjectType::Binary
                && (Auth::user()?->can('viewContent', $version->configObject) ?? false))
            ->modalHeading(fn (mixed $record): string => self::heading($resolveVersion($record)))
            ->mountUsing(fn (mixed $record) => self::log(SecurityEventType::ObjectContentRevealed, $resolveVersion($record)))
            ->schema(fn (mixed $record): array => [
                TextEntry::make('content')
                    ->hiddenLabel()
                    ->state(fn (): string => $resolveVersion($record)?->plaintext() ?? '')
                    ->formatStateUsing(fn (string $state): HtmlString => self::preformatted($state))
                    ->copyable()
                    ->copyableState(fn (): string => $resolveVersion($record)?->plaintext() ?? ''),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'));
    }

    /**
     * @param  Closure(mixed): ?ObjectVersion  $resolveVersion
     */
    public static function download(Closure $resolveVersion): Action
    {
        return Action::make('download')
            ->label(__('Download'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn (mixed $record): bool => ($version = $resolveVersion($record)) !== null
                && ! in_array($version->configObject->type, [ObjectType::Parameter, ObjectType::Secret, ObjectType::ParameterList, ObjectType::SecretList], true)
                && (Auth::user()?->can('viewContent', $version->configObject) ?? false))
            ->action(function (mixed $record) use ($resolveVersion): ?StreamedResponse {
                $version = $resolveVersion($record);

                if ($version === null || ! Auth::user()?->can('viewContent', $version->configObject)) {
                    return null;
                }

                self::log(SecurityEventType::ObjectContentDownloaded, $version);

                return response()->streamDownload(
                    function () use ($version): void {
                        echo $version->plaintext();
                    },
                    $version->filename ?? $version->configObject->name,
                    ['Content-Type' => 'application/octet-stream'],
                );
            });
    }

    /**
     * Copy an older version's content into a new version.
     */
    public static function restore(ConfigObject $object): Action
    {
        return Action::make('restore')
            ->label(__('Restore'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->requiresConfirmation()
            ->modalDescription(fn (ObjectVersion $record): string => __('Creates version :next with the content of version :version.', [
                'next' => $object->current_version + 1,
                'version' => $record->version,
            ]))
            ->hidden(fn (ObjectVersion $record): bool => $record->version === $object->refresh()->current_version)
            ->authorize(fn (): bool => Auth::user()?->can('update', $object) ?? false)
            ->action(function (ObjectVersion $record) use ($object): void {
                $user = Auth::user();
                $version = $object->restoreVersion($record, $user instanceof User ? $user : null);

                Notification::make()
                    ->title(__('Version :version created', ['version' => $version->version]))
                    ->success()
                    ->send();
            });
    }

    private static function object(?ObjectVersion $version): ?ConfigObject
    {
        return $version?->configObject;
    }

    private static function heading(?ObjectVersion $version): string
    {
        return $version === null
            ? ''
            : __(':address (version :version)', ['address' => $version->configObject->address(), 'version' => $version->version]);
    }

    private static function preformatted(string $content): HtmlString
    {
        return new HtmlString('<pre style="white-space: pre-wrap; word-break: break-all; margin: 0; font-family: ui-monospace, monospace;">'.e($content).'</pre>');
    }

    private static function log(SecurityEventType $type, ?ObjectVersion $version): void
    {
        if ($version === null) {
            return;
        }

        ObjectVersion::markAccessed([$version]);

        SecurityEvent::recordByCurrentUser($type, [
            'project_id' => $version->configObject->project_id,
            'object_id' => $version->config_object_id,
            'version' => $version->version,
        ]);
    }
}
