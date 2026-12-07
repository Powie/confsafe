<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Version
    |--------------------------------------------------------------------------
    |
    | Shown in the panel footer. The image is built with the commit SHA; a
    | deployment sets the released version (e.g. 1.2.0) via CONFSAFE_VERSION.
    |
    */

    'version' => env('CONFSAFE_VERSION', 'dev'),

    /*
    |--------------------------------------------------------------------------
    | Source Code
    |--------------------------------------------------------------------------
    |
    | CONFSAFE is licensed under the AGPL-3.0-or-later. Its users must be able
    | to get the source of the version they use: if you run a modified
    | version, point CONFSAFE_SOURCE_URL to your own source code.
    |
    */

    'source_url' => env('CONFSAFE_SOURCE_URL', 'https://github.com/powie/confsafe'),

    /*
    |--------------------------------------------------------------------------
    | Master Key
    |--------------------------------------------------------------------------
    |
    | Encrypts secrets, keys and binary files at rest, in addition to the
    | database. Generate one with "php artisan confsafe:generate-master-key"
    | and store it separately from database backups. It must differ from
    | APP_KEY and must never be committed or written to the database.
    |
    */

    'master_key' => env('CONFSAFE_MASTER_KEY'),

    // Old master keys (comma-separated), only used for decryption while rotating.
    'previous_master_keys' => env('CONFSAFE_PREVIOUS_MASTER_KEYS'),

    /*
    |--------------------------------------------------------------------------
    | Interface Languages
    |--------------------------------------------------------------------------
    |
    | Languages users can choose in their profile, keyed by locale code. The
    | default comes from APP_LOCALE, missing translations fall back to
    | APP_FALLBACK_LOCALE.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | API Tokens
    |--------------------------------------------------------------------------
    |
    | Prefixes make tokens recognisable (e.g. by secret scanners). Requests
    | per minute are limited per token.
    |
    */

    'tokens' => [
        'user_prefix' => env('CONFSAFE_USER_TOKEN_PREFIX', 'cmu-'),
        'project_prefix' => env('CONFSAFE_PROJECT_TOKEN_PREFIX', 'cmp-'),
        'rate_limit' => (int) env('CONFSAFE_API_RATE_LIMIT', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Expiry Notices
    |--------------------------------------------------------------------------
    |
    | Days before valid_until at which project admins are notified by mail and
    | in the app. 0 means "has expired". Each notice is sent once per object.
    |
    */

    'expiry_notice_days' => [14, 1, 0],

    /*
    |--------------------------------------------------------------------------
    | Share Links
    |--------------------------------------------------------------------------
    |
    | Lifetimes (hours) offered for one-time secret links.
    |
    */

    'share_link_hours' => [1, 4, 24, 72, 168],

    'locales' => [
        'de' => 'Deutsch',
        'en' => 'English',
    ],

];
