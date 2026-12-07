@php
    $version = (string) config('confsafe.version');
    $version = preg_match('/^\d+\.\d+\.\d+/', $version) ? 'v'.$version : $version;
@endphp

<footer style="padding: 1.5rem 1rem; text-align: center; font-size: 0.75rem; opacity: 0.6;">
    CONFSAFE {{ $version }}
    &middot; &copy; powie.de
    &middot; <a href="https://confsafe.powie.de" target="_blank" rel="noopener" style="text-decoration: underline;">confsafe.powie.de</a>
    &middot; <a href="{{ config('confsafe.source_url') }}" target="_blank" rel="noopener" style="text-decoration: underline;">Source code</a> (AGPL-3.0)
</footer>
