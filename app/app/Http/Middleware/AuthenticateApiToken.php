<?php

namespace App\Http\Middleware;

use App\Http\Api\ApiError;
use App\Http\Api\ApiException;
use App\Models\ApiAccessLog;
use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates API requests with a bearer token and logs rejected attempts.
 * The resolved token is available as $request->attributes->get('api_token').
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainText = $request->bearerToken();

        if (blank($plainText)) {
            throw $this->reject($request, ApiError::Unauthenticated);
        }

        $token = ApiToken::findByPlainText($plainText);

        if ($token === null) {
            throw $this->reject($request, ApiError::InvalidToken);
        }

        $error = match (true) {
            $token->isRevoked() => ApiError::TokenRevoked,
            $token->isExpired() => ApiError::TokenExpired,
            ! $token->ownerMayUseApi() => ApiError::Forbidden,
            default => null,
        };

        if ($error !== null) {
            throw $this->reject($request, $error, $token);
        }

        $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        $request->attributes->set('api_token', $token);

        return $next($request);
    }

    private function reject(Request $request, ApiError $error, ?ApiToken $token = null): ApiException
    {
        ApiAccessLog::create([
            'api_token_id' => $token?->getKey(),
            'project_id' => $token?->project_id,
            'action' => 'authenticate',
            'status' => $error->status(),
            'error' => $error->value,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return new ApiException($error);
    }
}
