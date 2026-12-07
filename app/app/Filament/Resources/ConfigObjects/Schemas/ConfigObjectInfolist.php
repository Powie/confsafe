<?php

namespace App\Filament\Resources\ConfigObjects\Schemas;

use App\Enums\ObjectType;
use App\Models\ConfigObject;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;

class ConfigObjectInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Object'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->components([
                        TextEntry::make('address')
                            ->label(__('Address'))
                            ->state(fn (ConfigObject $record): string => $record->address())
                            ->fontFamily('mono')
                            ->copyable()
                            ->columnSpan(2),
                        TextEntry::make('type')
                            ->label(__('Type'))
                            ->badge(),
                        TextEntry::make('project.name')
                            ->label(__('Project')),
                        TextEntry::make('environment.name')
                            ->label(__('Environment'))
                            ->placeholder(__('All environments (project-wide)')),
                        TextEntry::make('current_version')
                            ->label(__('Version')),
                        TextEntry::make('validity')
                            ->label(__('Validity'))
                            ->state(fn (ConfigObject $record): string => self::validity($record))
                            ->badge()
                            ->color(fn (ConfigObject $record): string => $record->isValidAt() ? 'success' : 'danger'),
                        TextEntry::make('valid_from')
                            ->label(__('Valid from'))
                            ->dateTime()
                            ->placeholder('—'),
                        TextEntry::make('valid_until')
                            ->label(__('Valid until'))
                            ->dateTime()
                            ->placeholder('—'),
                        TextEntry::make('description')
                            ->label(__('Description'))
                            ->placeholder(__('None'))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Content'))
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('content')
                            ->hiddenLabel()
                            ->state(fn (ConfigObject $record): HtmlString|string => self::content($record))
                            ->copyable(fn (ConfigObject $record): bool => self::showsContent($record))
                            ->copyableState(fn (ConfigObject $record): ?string => self::showsContent($record) ? $record->latestVersion?->plaintext() : null),
                    ]),
            ]);
    }

    private static function validity(ConfigObject $record): string
    {
        return match (true) {
            $record->valid_from !== null && $record->valid_from->isFuture() => __('Not yet valid'),
            $record->valid_until !== null && ! $record->valid_until->isFuture() => __('Expired'),
            default => __('Valid'),
        };
    }

    /**
     * Non-sensitive text is shown inline; sensitive content only via the reveal action.
     */
    private static function showsContent(ConfigObject $record): bool
    {
        return ! $record->type->isSensitive()
            && (Auth::user()?->can('viewContent', $record) ?? false);
    }

    private static function content(ConfigObject $record): HtmlString|string
    {
        $version = $record->latestVersion;

        if ($version === null) {
            return __('No content yet.');
        }

        if ($record->type === ObjectType::Binary) {
            return __('Binary file :filename (:size)', [
                'filename' => $version->filename ?? $record->name,
                'size' => Number::fileSize($version->size),
            ]);
        }

        if (! self::showsContent($record)) {
            return __('Hidden. Use ":action" to show the content.', ['action' => __('Reveal')]);
        }

        return new HtmlString('<pre style="white-space: pre-wrap; word-break: break-all; margin: 0; font-family: ui-monospace, monospace;">'.e($version->plaintext()).'</pre>');
    }
}
