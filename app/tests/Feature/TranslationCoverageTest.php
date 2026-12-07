<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

class TranslationCoverageTest extends TestCase
{
    /**
     * Every literal __('…') key used in app/ and resources/views must have a German translation.
     * Keys with a dot and no space (e.g. 'auth.failed') belong to PHP language files.
     */
    public function test_all_used_translation_keys_exist_in_german(): void
    {
        $translations = json_decode(File::get(lang_path('de.json')), true, flags: JSON_THROW_ON_ERROR);

        $missing = collect([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))])
            ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'php')
            ->flatMap(function (SplFileInfo $file): array {
                preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $matches);

                return array_map(fn (string $key): string => stripslashes($key), $matches[1]);
            })
            ->unique()
            ->reject(fn (string $key): bool => ! str_contains($key, ' ') && str_contains($key, '.'))
            ->reject(fn (string $key): bool => array_key_exists($key, $translations))
            ->values()
            ->all();

        $this->assertSame([], $missing, 'Missing German translations in lang/de.json');
    }

    public function test_german_translations_are_not_empty(): void
    {
        $translations = json_decode(File::get(lang_path('de.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([], array_keys(array_filter($translations, fn (string $value): bool => trim($value) === '')));
    }
}
