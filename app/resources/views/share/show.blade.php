<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Shared secret') }} - {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <style>
        :root { color-scheme: light dark; --bg: #f9fafb; --card: #fff; --text: #111827; --muted: #6b7280; --border: #e5e7eb; --accent: #f59e0b; --code: #f3f4f6; }
        @media (prefers-color-scheme: dark) { :root { --bg: #09090b; --card: #18181b; --text: #f4f4f5; --muted: #a1a1aa; --border: #27272a; --code: #27272a; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--bg); color: var(--text); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { width: 100%; max-width: 560px; background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 32px; }
        .logo { display: block; height: 40px; margin: 0 auto 16px; }
        .logo-dark { display: none; }
        @media (prefers-color-scheme: dark) { .logo-light { display: none; } .logo-dark { display: block; } }
        h1 { font-size: 20px; margin: 0 0 8px; text-align: center; }
        p { color: var(--muted); margin: 0 0 16px; text-align: center; }
        pre { background: var(--code); border-radius: 8px; padding: 12px; margin: 0 0 16px; white-space: pre-wrap; word-break: break-all; font: 14px/1.5 ui-monospace, monospace; }
        button { display: block; width: 100%; border: 0; border-radius: 8px; padding: 10px 16px; font: inherit; font-weight: 600; cursor: pointer; background: var(--accent); color: #111827; }
        button.secondary { background: transparent; color: var(--text); border: 1px solid var(--border); }
    </style>
</head>
<body>
<main>
    <img class="logo logo-light" src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}">
    <img class="logo logo-dark" src="{{ asset('images/logo-dark.png') }}" alt="{{ config('app.name') }}">

    @if ($state === 'ready')
        <h1>{{ __('A secret was shared with you') }}</h1>
        <p>{{ __('It can be viewed only once. After revealing it, this link stops working.') }}</p>
        <form method="post">
            @csrf
            <button type="submit">{{ __('Reveal secret') }}</button>
        </form>
    @elseif ($state === 'revealed')
        <h1>{{ __('Shared secret') }}</h1>
        <p>{{ __('Copy it now. This link has been used and cannot be opened again.') }}</p>
        <pre id="secret">{{ $content }}</pre>
        <button type="button" class="secondary" onclick="navigator.clipboard.writeText(document.getElementById('secret').textContent); this.textContent = @js(__('Copied'))">{{ __('Copy') }}</button>
    @else
        <h1>{{ __('Link not available') }}</h1>
        <p>{{ __('This link has already been used, has expired or was revoked.') }}</p>
    @endif
</main>
</body>
</html>
