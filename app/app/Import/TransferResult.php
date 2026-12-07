<?php

namespace App\Import;

/**
 * Outcome of an import or environment copy, by object name.
 */
class TransferResult
{
    /** @var list<string> */
    public array $created = [];

    /** @var list<string> */
    public array $updated = [];

    /** @var list<string> */
    public array $unchanged = [];

    /** @var array<string, string> name => reason */
    public array $skipped = [];

    /** @var list<array{line: int, message: string}> */
    public array $errors = [];

    /**
     * Counts for logging and notifications.
     *
     * @return array{created: int, updated: int, unchanged: int, skipped: int, errors: int}
     */
    public function counts(): array
    {
        return [
            'created' => count($this->created),
            'updated' => count($this->updated),
            'unchanged' => count($this->unchanged),
            'skipped' => count($this->skipped),
            'errors' => count($this->errors),
        ];
    }

    public function summary(): string
    {
        $lines = [__(':created added, :updated updated, :unchanged unchanged, :skipped skipped.', $this->counts())];

        foreach ($this->skipped as $name => $reason) {
            $lines[] = "{$name}: {$reason}";
        }

        foreach ($this->errors as $error) {
            $lines[] = __('Line :line: :message', $error);
        }

        return implode("\n", $lines);
    }
}
