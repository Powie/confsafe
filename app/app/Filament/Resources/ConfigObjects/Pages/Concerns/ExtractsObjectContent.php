<?php

namespace App\Filament\Resources\ConfigObjects\Pages\Concerns;

use App\Enums\ObjectType;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Turns the type-specific content fields of the object form into the content
 * and filename of a new version.
 */
trait ExtractsObjectContent
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: ?string, 2: ?string} Form data without content fields, content (null if not provided), filename
     */
    protected function extractContent(array $data, ObjectType $type): array
    {
        $content = null;
        $filename = null;

        if ($type === ObjectType::Binary) {
            $file = Arr::first(Arr::wrap($data['content_file'] ?? null));

            if ($file instanceof TemporaryUploadedFile) {
                $content = $file->get();
                $filename = $file->getClientOriginalName();
                $file->delete();
            }
        } else {
            $value = $type->isMultiline() ? ($data['content_text'] ?? null) : ($data['content_value'] ?? null);
            $content = $value === null ? null : (string) $value;
        }

        unset($data['content_value'], $data['content_text'], $data['content_file']);

        if (! $type->hasValidity()) {
            $data['valid_from'] = null;
            $data['valid_until'] = null;
        }

        return [$data, $content, $filename];
    }
}
