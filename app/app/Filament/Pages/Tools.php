<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Help for working with CONFSAFE outside the admin UI, starting with the
 * environment variables the CLI reads.
 */
class Tools extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.tools';

    public static function getNavigationLabel(): string
    {
        return __('Tools');
    }

    public function getTitle(): string
    {
        return __('Tools');
    }

    /**
     * Shell snippets that set CONFSAFE_URL and CONFSAFE_TOKEN. The URL is the
     * one this page is served from; the token is a placeholder.
     *
     * @return array<int, array{label: string, code: string}>
     */
    public function environmentExamples(): array
    {
        $url = url('/');
        $token = config('confsafe.tokens.project_prefix').'YOUR_TOKEN';

        return [
            [
                'label' => __('Linux / macOS (bash, zsh)'),
                'code' => "export CONFSAFE_URL=\"{$url}\"\nexport CONFSAFE_TOKEN=\"{$token}\"",
            ],
            [
                'label' => __('Windows PowerShell'),
                'code' => "\$env:CONFSAFE_URL = \"{$url}\"\n\$env:CONFSAFE_TOKEN = \"{$token}\"",
            ],
        ];
    }
}
