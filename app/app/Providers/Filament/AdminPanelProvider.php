<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Pages\EditProfile;
use App\Filament\Auth\Pages\ResetPassword;
use App\Filament\Widgets\ConfsafeStatsOverview;
use App\Http\Middleware\SetLocale;
use App\Livewire\OrganizationSwitcher;
use App\Models\User;
use DutchCodingCompany\FilamentSocialite\FilamentSocialitePlugin;
use DutchCodingCompany\FilamentSocialite\Models\SocialiteUser;
use DutchCodingCompany\FilamentSocialite\Provider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Tables\Table as FilamentTable;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\View\View;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Livewire\Livewire;
use MarcelWeidum\Passkeys\PasskeysPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        FilamentTable::configureUsing(fn (FilamentTable $table) => $table->persistInSession());
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('')
            ->login()
            ->passwordReset(resetAction: ResetPassword::class)
            ->profile(EditProfile::class, isSimple: false)
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->plugins([
                PasskeysPlugin::make(),
                $this->socialitePlugin(),
            ])
            ->favicon(asset('images/favicon.png'))
            ->brandLogo(asset('images/logo.png'))
            ->darkModeBrandLogo(asset('images/logo-dark.png'))
            ->brandLogoHeight('2.5rem')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                ConfsafeStatsOverview::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetLocale::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn (): string => Livewire::mount(OrganizationSwitcher::class),
            )
            ->renderHook(PanelsRenderHook::FOOTER, fn (): View => view('filament.footer'))
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn (): View => view('filament.footer'));
    }

    /**
     * GitLab/GitHub login for existing accounts only. Providers appear once their
     * client ID is configured. Accounts are never created through OAuth, and an
     * OAuth identity is linked to an existing user by (provider-verified) email.
     */
    private function socialitePlugin(): FilamentSocialitePlugin
    {
        $providers = collect([
            Provider::make('gitlab')->label('GitLab'),
            Provider::make('github')->label('GitHub'),
        ])->filter(fn (Provider $provider): bool => filled(config("services.{$provider->getName()}.client_id")));

        return FilamentSocialitePlugin::make()
            ->providers($providers->all())
            ->registration(fn (?Authenticatable $user): bool => $user instanceof User && $user->is_active)
            ->authorizeUserUsing(fn (SocialiteUserContract $oauthUser): bool => self::resolveOauthUser(
                (string) request()->route('provider'),
                $oauthUser,
            )?->is_active ?? false);
    }

    /**
     * The account an OAuth identity belongs to: an existing link first, else the account with the same email.
     */
    public static function resolveOauthUser(string $provider, SocialiteUserContract $oauthUser): ?User
    {
        $linked = SocialiteUser::findForProvider($provider, $oauthUser)?->getUser();

        if ($linked instanceof User) {
            return $linked;
        }

        return blank($oauthUser->getEmail()) ? null : User::where('email', $oauthUser->getEmail())->first();
    }
}
