<?php

namespace App\Http\Controllers;

use App\Enums\SecurityEventType;
use App\Models\SecretShare;
use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public pages for one-time links. Opening the link (GET) only shows a
 * button; the content is revealed and the link consumed with a POST, so
 * link previews in chat tools cannot use up the link.
 */
class SecretShareController extends Controller
{
    public function show(string $token): Response
    {
        $share = SecretShare::findByToken($token);

        return $this->page($share?->isAvailable() ? 'ready' : 'unavailable', share: $share);
    }

    public function reveal(Request $request, string $token): Response
    {
        $share = SecretShare::findByToken($token);
        $content = $share?->consume($request->ip());

        if ($content === null) {
            return $this->page('unavailable', status: 410);
        }

        SecurityEvent::record(SecurityEventType::ShareViewed, context: [
            'project_id' => $share->configObject?->project_id,
            'object_id' => $share->config_object_id,
            'share_id' => $share->getKey(),
            'version' => $share->version,
        ]);

        return $this->page('revealed', $content, $share);
    }

    private function page(string $state, ?string $content = null, ?SecretShare $share = null, int $status = 200): Response
    {
        return response()
            ->view('share.show', [
                'state' => $state,
                'content' => $content,
                'expiresAt' => $share?->expires_at,
            ], $status)
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
