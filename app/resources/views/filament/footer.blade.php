@php
    $version = (string) config('confsafe.version');
    $version = preg_match('/^\d+\.\d+\.\d+/', $version) ? 'v'.$version : $version;
    $sourceUrl = (string) config('confsafe.source_url');
    $sourceLabel = parse_url($sourceUrl, PHP_URL_HOST) === 'github.com' ? 'GitHub' : 'Source code';
@endphp

<footer style="padding: 1.5rem 1rem; text-align: center; font-size: 0.75rem; opacity: 0.6;">
    CONFSAFE {{ $version }}
    &middot; &copy; powie.de
    &middot; <a href="https://confsafe.powie.de" target="_blank" rel="noopener" style="text-decoration: underline;">confsafe.powie.de</a>
    &middot; <a href="{{ $sourceUrl }}" target="_blank" rel="noopener" style="text-decoration: underline;">{{ $sourceLabel }}</a> (AGPL-3.0)
</footer>
