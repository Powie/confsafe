<?php

namespace App\Filament\Pages;

use App\Enums\SecurityEventType;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\SystemSettings;
use App\Support\SystemStatus;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * System-wide settings and a system status, for super admins only.
 *
 * @property-read Schema $form
 */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 95;

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.pages.settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isSuperAdmin();
    }

    public static function getNavigationLabel(): string
    {
        return __('Settings');
    }

    public function getTitle(): string
    {
        return __('Settings');
    }

    public function mount(SystemSettings $settings): void
    {
        $this->form->fill($settings->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Expiry notices'))
                    ->description(__('Project admins are notified by mail and in the app before secrets, keys and secret lists expire.'))
                    ->components([
                        TagsInput::make('expiry_notice_days')
                            ->label(__('Days before expiry'))
                            ->helperText(__('0 means "has expired". Leave empty to send no notices.'))
                            ->placeholder(__('e.g. 14'))
                            ->splitKeys([',', ' ', 'Tab'])
                            ->nestedRecursiveRules(['integer', 'min:0', 'max:365']),
                    ]),
                Section::make(__('API tokens'))
                    ->columns(3)
                    ->components([
                        TextInput::make('token_default_days')
                            ->label(__('Default lifetime (days)'))
                            ->helperText(__('Preset when creating a token. Empty: no preset.'))
                            ->integer()
                            ->minValue(1)
                            ->maxValue(3650)
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                if (filled($value) && filled($get('token_max_days')) && (int) $value > (int) $get('token_max_days')) {
                                    $fail(__('The default lifetime must not exceed the maximum lifetime.'));
                                }
                            }),
                        TextInput::make('token_max_days')
                            ->label(__('Maximum lifetime (days)'))
                            ->helperText(__('Empty: tokens may be created without expiry date.'))
                            ->integer()
                            ->minValue(1)
                            ->maxValue(3650),
                        TextInput::make('api_rate_limit')
                            ->label(__('Requests per minute'))
                            ->helperText(__('Per token.'))
                            ->integer()
                            ->minValue(10)
                            ->maxValue(10000)
                            ->required(),
                    ]),
                Section::make(__('Limits'))
                    ->columns(2)
                    ->components([
                        TextInput::make('max_file_kilobytes')
                            ->label(__('Maximum file size (KB)'))
                            ->helperText(__('For binary files, at most :max KB.', ['max' => SystemSettings::MAX_FILE_KILOBYTES_LIMIT]))
                            ->integer()
                            ->minValue(64)
                            ->maxValue(SystemSettings::MAX_FILE_KILOBYTES_LIMIT)
                            ->required(),
                        Select::make('share_link_max_hours')
                            ->label(__('Longest validity of one-time links'))
                            ->options(collect(config('confsafe.share_link_hours'))->mapWithKeys(fn (int $hours): array => [
                                $hours => trans_choice(':count hour|:count hours', $hours, ['count' => $hours]),
                            ])->all())
                            ->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('Save'))->submit('save'),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(SystemSettings $settings): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();

        $changed = $settings->update([
            'expiry_notice_days' => array_values(array_unique(array_map(intval(...), $data['expiry_notice_days'] ?? []))),
            'token_default_days' => filled($data['token_default_days']) ? (int) $data['token_default_days'] : null,
            'token_max_days' => filled($data['token_max_days']) ? (int) $data['token_max_days'] : null,
            'api_rate_limit' => (int) $data['api_rate_limit'],
            'max_file_kilobytes' => (int) $data['max_file_kilobytes'],
            'share_link_max_hours' => (int) $data['share_link_max_hours'],
        ]);

        if ($changed !== []) {
            SecurityEvent::recordByCurrentUser(SecurityEventType::SettingsUpdated, ['changed' => $changed]);
        }

        $this->form->fill($settings->all());

        Notification::make()->success()->title(__('Settings saved'))->send();
    }

    /**
     * @return list<array{label: string, value: string, state: 'ok'|'warning'|'danger'|'info'}>
     */
    public function statusChecks(): array
    {
        return app(SystemStatus::class)->checks();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTestMail')
                ->label(__('Send test mail'))
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn (): string => __('A test mail is sent to :email.', ['email' => Auth::user()?->email]))
                ->action(function (): void {
                    $email = Auth::user()?->email;

                    try {
                        Mail::raw(__('This is a test mail from CONFSAFE. Mail delivery works.'), fn ($message) => $message
                            ->to($email)
                            ->subject(__('CONFSAFE test mail')));
                    } catch (Throwable $exception) {
                        report($exception);
                        Notification::make()->danger()->title(__('The test mail could not be sent.'))->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title(__('Test mail sent to :email.', ['email' => $email]))->send();
                }),
        ];
    }
}
