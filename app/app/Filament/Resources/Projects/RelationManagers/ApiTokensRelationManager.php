<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Models\ApiToken;
use App\Models\Environment;
use App\Models\Project;
use App\Models\User;
use App\Support\SystemSettings;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * API tokens of a project. Only those who may update the project see this
 * tab; readers have no API access. Tokens cannot be edited, only revoked.
 */
class ApiTokensRelationManager extends RelationManager
{
    protected static string $relationship = 'apiTokens';

    /**
     * Plaintext of a token created in this request cycle, shown once.
     */
    public ?string $issuedToken = null;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('API tokens');
    }

    protected static function getModelLabel(): ?string
    {
        return __('API token');
    }

    protected static function getPluralModelLabel(): ?string
    {
        return __('API tokens');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Auth::user()?->can('update', $ownerRecord) ?? false;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function dismissIssuedToken(): void
    {
        $this->issuedToken = null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'environment']))
            ->header(fn () => $this->issuedToken === null ? null : view('filament.issued-token', ['token' => $this->issuedToken]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('kind')
                    ->label(__('Type'))
                    ->state(fn (ApiToken $record): string => $record->isUserToken()
                        ? __('User token (:name)', ['name' => $record->user?->name])
                        : __('Project token')),
                TextColumn::make('environment.slug')
                    ->label(__('Environment'))
                    ->fontFamily('mono')
                    ->placeholder(__('all')),
                TextColumn::make('hint')
                    ->label(__('Token'))
                    ->fontFamily('mono'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (ApiToken $record): string => match (true) {
                        $record->isRevoked() => __('Revoked'),
                        $record->isExpired() => __('Expired'),
                        default => __('Active'),
                    })
                    ->color(fn (ApiToken $record): string => $record->isRevoked() || $record->isExpired() ? 'danger' : 'success'),
                TextColumn::make('expires_at')
                    ->label(__('Expires'))
                    ->dateTime()
                    ->placeholder(__('Never')),
                TextColumn::make('last_used_at')
                    ->label(__('Last used'))
                    ->since()
                    ->placeholder(__('Never')),
            ])
            ->filters([
                TernaryFilter::make('active')
                    ->label(__('Active'))
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('revoked_at')->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                        false: fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNotNull('revoked_at')->orWhere('expires_at', '<=', now())),
                    ),
            ])
            ->headerActions([
                $this->createTokenAction(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label(__('Revoke'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('Pipelines using this token lose access immediately. This cannot be undone.'))
                    ->authorize('revoke')
                    ->action(function (ApiToken $record): void {
                        $user = Auth::user();
                        $record->revoke($user instanceof User ? $user : null);
                    }),
            ]);
    }

    private function createTokenAction(): Action
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();

        return Action::make('createToken')
            ->label(__('New token'))
            ->icon(Heroicon::OutlinedPlus)
            ->authorize(fn (): bool => Auth::user()?->can('createFor', [ApiToken::class, $project]) ?? false)
            ->schema([
                TextInput::make('name')
                    ->label(__('Name'))
                    ->helperText(__('Lowercase letters and digits, at most 16 characters.'))
                    ->required()
                    ->regex(Project::SLUG_PATTERN)
                    ->unique(table: 'api_tokens', modifyRuleUsing: fn ($rule) => $rule->where('project_id', $project->getKey())),
                Select::make('kind')
                    ->label(__('Type'))
                    ->options([
                        'project' => __('Project token: belongs to the project, e.g. for CI pipelines'),
                        'user' => __('User token: belongs to you and stops working when you lose access'),
                    ])
                    ->default('project')
                    ->required(),
                Select::make('environment_id')
                    ->label(__('Environment'))
                    ->options(fn (): array => Environment::query()->where('project_id', $project->getKey())->orderBy('slug')->pluck('name', 'id')->all())
                    ->placeholder(__('All environments'))
                    ->helperText(__('An environment token can read project-wide objects and objects of this environment only.')),
                DateTimePicker::make('expires_at')
                    ->label(__('Expires'))
                    ->after('now')
                    ->default(fn (SystemSettings $settings): ?CarbonInterface => $settings->tokenDefaultDays() === null ? null : now()->addDays($settings->tokenDefaultDays())->startOfDay())
                    ->required(fn (SystemSettings $settings): bool => $settings->tokenMaxDays() !== null)
                    ->beforeOrEqual(fn (SystemSettings $settings): ?string => $settings->tokenMaxDays() === null ? null : now()->addDays($settings->tokenMaxDays())->endOfDay()->toDateTimeString())
                    ->helperText(fn (SystemSettings $settings): string => $settings->tokenMaxDays() === null
                        ? __('Leave empty for a token without expiry date.')
                        : __('Tokens expire after at most :days days.', ['days' => $settings->tokenMaxDays()])),
            ])
            ->action(function (array $data) use ($project): void {
                $user = Auth::user();

                [, $plainText] = ApiToken::issue([
                    'name' => $data['name'],
                    'project_id' => $project->getKey(),
                    'environment_id' => filled($data['environment_id']) && Environment::whereKey($data['environment_id'])->where('project_id', $project->getKey())->exists()
                        ? $data['environment_id']
                        : null,
                    'user_id' => $data['kind'] === 'user' ? $user->getKey() : null,
                    'expires_at' => $data['expires_at'] ?? null,
                    'created_by' => $user->getKey(),
                ]);

                $this->issuedToken = $plainText;
            });
    }
}
