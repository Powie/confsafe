<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the interface language: the user's saved choice, then the browser's
 * preferred language, then APP_LOCALE.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($this->resolveLocale($request));

        return $next($request);
    }

    private function resolveLocale(Request $request): string
    {
        $supported = array_keys(config('confsafe.locales'));
        $user = $request->user();

        if ($user instanceof User && in_array($user->locale, $supported, true)) {
            return $user->locale;
        }

        $default = config('app.locale');

        if (! $request->headers->has('Accept-Language')) {
            return $default;
        }

        // The first entry is returned when nothing matches, so list the default first.
        $candidates = array_values(array_unique([$default, ...$supported]));

        return $request->getPreferredLanguage($candidates) ?? $default;
    }
}
