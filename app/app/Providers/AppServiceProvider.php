<?php

namespace App\Providers;

use App\Models\User;
use App\Security\MasterKey;
use App\Support\SystemSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MasterKey::class, fn (): MasterKey => MasterKey::fromConfig(
            config('confsafe.master_key'),
            config('app.key'),
            config('confsafe.previous_master_keys'),
        ));

        // Scoped: long-running workers read changed settings with the next job.
        $this->app->scoped(SystemSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn (): Password => Password::min(16)->max(255));

        RateLimiter::for('api-token', fn (Request $request): Limit => Limit::perMinute(app(SystemSettings::class)->apiRateLimit())
            ->by('api-token:'.($request->attributes->get('api_token')?->getKey() ?? $request->ip())));

        // Share links are public; limit guessing and repeated attempts per IP.
        RateLimiter::for('secret-share', fn (Request $request): Limit => Limit::perMinute(20)->by('secret-share:'.$request->ip()));

        Passkeys::authorizeLoginUsing(fn (Request $request, PasskeyUser $user): bool => $user instanceof User && $user->is_active);

        // The /up health check fails while the master key is missing or invalid.
        Event::listen(DiagnosingHealth::class, fn () => $this->app->make(MasterKey::class));
    }
}
