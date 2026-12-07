<?php

namespace App\Filament\Resources\ConfigObjects\Schemas;

use App\Enums\ObjectType;
use App\Filament\Resources\ConfigObjects\ConfigObjectResource;
use App\Import\DotenvParser;
use App\Models\ConfigObject;
use App\Models\Environment;
use App\Models\User;
use App\Security\SecretGenerator;
use App\Support\CurrentOrganization;
use App\Support\SystemSettings;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Content is entered in one of three fields depending on the type:
 * content_value (secret, parameter), content_text (config file, key, lists)
 * or content_file (binary). The pages turn it into a new object version.
 */
class ConfigObjectForm
{
    /** Maximum size of text content in characters. */
    public const MAX_TEXT_LENGTH = 1_048_576;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Object'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        Select::make('project_id')
                            ->label(__('Project'))
                            ->options(fn (): array => self::user() ? CurrentOrganization::apply(ConfigObjectResource::editableProjects(self::user()))->pluck('name', 'id')->all() : [])
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('environment_id', null))
                            ->disabledOn('edit'),
                        Select::make('environment_id')
                            ->label(__('Environment'))
                            ->options(fn (Get $get): array => Environment::query()
                                ->where('project_id', $get('project_id'))
                                ->orderBy('slug')
                                ->pluck('name', 'id')
                                ->all())
                            ->placeholder(__('All environments (project-wide)'))
                            ->helperText(__('A value in an environment overrides the project-wide value with the same name.')),
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->helperText(__('Letters, digits, "_" and "-", at most 64 characters.'))
                            ->required()
                            ->regex(ConfigObject::NAME_PATTERN)
                            ->rule(fn (Get $get, ?ConfigObject $record): Closure => self::uniqueNameRule($get, $record))
                            ->rule(fn (Get $get, ?ConfigObject $record): Closure => self::storedListKeysRule($get, $record)),
                        Select::make('type')
                            ->label(__('Type'))
                            ->options(ObjectType::class)
                            ->required()
                            ->live()
                            ->disabledOn('edit'),
                        Textarea::make('description')
                            ->label(__('Description'))
                            ->rows(2)
                            ->columnSpanFull(),
                        DateTimePicker::make('valid_from')
                            ->label(__('Valid from'))
                            ->visible(fn (Get $get): bool => self::hasValidity($get)),
                        DateTimePicker::make('valid_until')
                            ->label(__('Valid until'))
                            ->after('valid_from')
                            ->visible(fn (Get $get): bool => self::hasValidity($get)),
                    ]),
                Section::make(__('Content'))
                    ->columnSpanFull()
                    ->description(fn (string $operation, Get $get): ?string => $operation === 'edit'
                        ? (self::type($get)?->isSensitive()
                            ? __('Leave empty to keep the current content. Saving new content creates a new version.')
                            : __('Changing the content creates a new version.'))
                        : null)
                    ->visible(fn (Get $get): bool => self::type($get) !== null)
                    ->components([
                        TextInput::make('content_value')
                            ->label(__('Value'))
                            ->password(fn (Get $get): bool => self::type($get) === ObjectType::Secret)
                            ->revealable(fn (Get $get): bool => self::type($get) === ObjectType::Secret)
                            ->autocomplete('off')
                            ->maxLength(self::MAX_TEXT_LENGTH)
                            ->required(fn (string $operation, Get $get): bool => $operation === 'create' && self::type($get) === ObjectType::Secret)
                            ->suffixAction(self::generateSecretAction())
                            ->visible(fn (Get $get): bool => in_array(self::type($get), [ObjectType::Secret, ObjectType::Parameter], true)),
                        Textarea::make('content_text')
                            ->label(__('Content'))
                            ->helperText(fn (Get $get): ?string => self::type($get)?->isList() ? __('One KEY=VALUE per line, in .env syntax.') : null)
                            ->rows(14)
                            ->extraInputAttributes(['style' => 'font-family: ui-monospace, monospace;', 'spellcheck' => 'false'])
                            ->maxLength(self::MAX_TEXT_LENGTH)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->rule(fn (Get $get): Closure => self::listContentRule($get))
                            ->visible(fn (Get $get): bool => (self::type($get)?->isMultiline() ?? false) && self::type($get) !== ObjectType::ConfigFile),
                        CodeEditor::make('content_text')
                            ->label(__('Content'))
                            ->wrap()
                            ->rule('max:'.self::MAX_TEXT_LENGTH)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->visible(fn (Get $get): bool => self::type($get) === ObjectType::ConfigFile),
                        FileUpload::make('content_file')
                            ->label(__('File'))
                            ->helperText(fn (SystemSettings $settings): string => __('At most :size MB.', ['size' => round($settings->maxFileKilobytes() / 1024, 1)]))
                            ->storeFiles(false)
                            ->maxSize(fn (SystemSettings $settings): int => $settings->maxFileKilobytes())
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->visible(fn (Get $get): bool => self::type($get) === ObjectType::Binary),
                    ]),
            ]);
    }

    private static function generateSecretAction(): Action
    {
        return Action::make('generateSecret')
            ->label(__('Generate'))
            ->tooltip(__('Generate a random secret'))
            ->icon(Heroicon::OutlinedSparkles)
            ->visible(fn (Get $get): bool => self::type($get) === ObjectType::Secret)
            ->modalHeading(__('Generate secret'))
            ->modalSubmitActionLabel(__('Use secret'))
            ->schema([
                TextInput::make('length')
                    ->label(__('Length'))
                    ->integer()
                    ->minValue(SecretGenerator::MIN_LENGTH)
                    ->maxValue(SecretGenerator::MAX_LENGTH)
                    ->default(32)
                    ->required(),
                CheckboxList::make('groups')
                    ->label(__('Characters'))
                    ->options([
                        'lowercase' => __('Lowercase letters (a-z)'),
                        'uppercase' => __('Uppercase letters (A-Z)'),
                        'digits' => __('Digits (0-9)'),
                        'symbols' => __('Special characters'),
                    ])
                    ->default(array_keys(SecretGenerator::GROUPS))
                    ->required()
                    ->minItems(1),
            ])
            ->action(function (array $data, Set $set): void {
                $set('content_value', app(SecretGenerator::class)->generate((int) $data['length'], $data['groups']));
            });
    }

    private static function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    private static function type(Get $get): ?ObjectType
    {
        $type = $get('type');

        return $type instanceof ObjectType ? $type : ObjectType::tryFrom((string) $type);
    }

    private static function hasValidity(Get $get): bool
    {
        return self::type($get)?->hasValidity() ?? false;
    }

    /**
     * List content must parse cleanly, and every "NAME_KEY" must stay a valid
     * object name so it can be used as a placeholder.
     */
    private static function listContentRule(Get $get): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get): void {
            if (! (self::type($get)?->isList() ?? false) || blank($value)) {
                return;
            }

            $result = app(DotenvParser::class)->parse((string) $value);

            if ($result['errors'] !== []) {
                $fail(__('Line :line: :message', $result['errors'][0]));

                return;
            }

            if ($result['duplicates'] !== []) {
                $fail(__('Duplicate keys: :keys', ['keys' => implode(', ', $result['duplicates'])]));

                return;
            }

            if ($result['values'] === []) {
                $fail(__('Enter at least one KEY=VALUE line.'));

                return;
            }

            $tooLong = array_filter(
                array_keys($result['values']),
                fn (string $key): bool => ! preg_match(ConfigObject::NAME_PATTERN, $get('name').'_'.$key),
            );

            if ($tooLong !== []) {
                $fail(__('Name and key together must not exceed 64 characters: :keys', ['keys' => implode(', ', $tooLong)]));
            }
        };
    }

    /**
     * Renaming a list object without new content must keep the stored keys
     * valid as "NAME_KEY"; new content is checked by {@see listContentRule()}.
     */
    private static function storedListKeysRule(Get $get, ?ConfigObject $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            if ($record === null || ! $record->type->isList() || filled($get('content_text')) || $record->latestVersion === null) {
                return;
            }

            $tooLong = array_filter(
                array_keys(ConfigObject::listEntries($record->latestVersion->plaintext())),
                fn (string $key): bool => ! preg_match(ConfigObject::NAME_PATTERN, $value.'_'.$key),
            );

            if ($tooLong !== []) {
                $fail(__('Name and key together must not exceed 64 characters: :keys', ['keys' => implode(', ', $tooLong)]));
            }
        };
    }

    private static function uniqueNameRule(Get $get, ?ConfigObject $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            $exists = ConfigObject::query()
                ->where('project_id', $record?->project_id ?? $get('project_id'))
                ->where('environment_id', $get('environment_id') ?: null)
                ->where('name', $value)
                ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                ->exists();

            if ($exists) {
                $fail(__('An object with this name already exists here.'));
            }
        };
    }
}
