<?php

namespace App\Import;

use App\Models\ConfigObject;

/**
 * Parses .env content into name/value pairs.
 *
 * Supported: KEY=VALUE, an optional "export " prefix, comment and empty lines,
 * single quotes (literal), double quotes (\n, \t, \", \\ escapes, may span
 * lines) and inline comments after unquoted values (" # ..."). The last of
 * several equal keys wins. Invalid lines are skipped and reported.
 */
class DotenvParser
{
    /**
     * @return array{values: array<string, string>, errors: list<array{line: int, message: string}>, duplicates: list<string>}
     */
    public function parse(string $content): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $content);
        $values = [];
        $errors = [];
        $duplicates = [];

        for ($index = 0; $index < count($lines); $index++) {
            $lineNumber = $index + 1;
            $line = trim($lines[$index]);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }

            $separator = strpos($line, '=');

            if ($separator === false) {
                $errors[] = ['line' => $lineNumber, 'message' => __('Missing "=".')];

                continue;
            }

            $name = trim(substr($line, 0, $separator));
            $rawValue = ltrim(substr($line, $separator + 1));

            if (! preg_match(ConfigObject::NAME_PATTERN, $name)) {
                $errors[] = ['line' => $lineNumber, 'message' => __('Invalid name ":name".', ['name' => mb_strimwidth($name, 0, 70, '…')])];

                continue;
            }

            $value = match ($rawValue[0] ?? '') {
                "'" => $this->singleQuoted($rawValue),
                '"' => $this->doubleQuoted($rawValue, $lines, $index),
                default => $this->unquoted($rawValue),
            };

            if ($value === null) {
                $errors[] = ['line' => $lineNumber, 'message' => __('Unterminated quoted value.')];

                continue;
            }

            if (array_key_exists($name, $values)) {
                $duplicates[] = $name;
            }

            $values[$name] = $value;
        }

        return ['values' => $values, 'errors' => $errors, 'duplicates' => array_values(array_unique($duplicates))];
    }

    private function singleQuoted(string $raw): ?string
    {
        $end = strpos($raw, "'", 1);

        return $end === false ? null : substr($raw, 1, $end - 1);
    }

    /**
     * Reads until the closing quote, continuing on following lines if needed.
     *
     * @param  list<string>  $lines
     */
    private function doubleQuoted(string $raw, array $lines, int &$index): ?string
    {
        $buffer = substr($raw, 1);
        $value = '';

        while (true) {
            for ($i = 0; $i < strlen($buffer); $i++) {
                $char = $buffer[$i];

                if ($char === '\\' && $i + 1 < strlen($buffer)) {
                    $value .= match ($buffer[++$i]) {
                        'n' => "\n",
                        't' => "\t",
                        'r' => "\r",
                        '"' => '"',
                        '\\' => '\\',
                        default => '\\'.$buffer[$i],
                    };

                    continue;
                }

                if ($char === '"') {
                    return $value;
                }

                $value .= $char;
            }

            if (! isset($lines[$index + 1])) {
                return null;
            }

            $index++;
            $value .= "\n";
            $buffer = $lines[$index];
        }
    }

    private function unquoted(string $raw): string
    {
        $comment = strpos($raw, ' #');

        return rtrim($comment === false ? $raw : substr($raw, 0, $comment));
    }
}
