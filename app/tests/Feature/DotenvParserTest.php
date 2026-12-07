<?php

namespace Tests\Feature;

use App\Import\DotenvParser;
use Tests\TestCase;

class DotenvParserTest extends TestCase
{
    public function test_it_parses_common_dotenv_syntax(): void
    {
        $content = <<<'ENV'
            # Database
            APP_NAME=CONFSAFE
            export DB_HOST=localhost
            DB_PORT = 3306
            EMPTY=
            URL=https://example.test/path#anchor
            WITH_COMMENT=value # trailing comment
            SINGLE='literal $HOME \n stays'
            DOUBLE="line1\nline2 \"quoted\""
            MULTI="first
            second"
            APP_NAME=Override
            ENV;

        $result = (new DotenvParser)->parse($content);

        $this->assertSame([
            'APP_NAME' => 'Override',
            'DB_HOST' => 'localhost',
            'DB_PORT' => '3306',
            'EMPTY' => '',
            'URL' => 'https://example.test/path#anchor',
            'WITH_COMMENT' => 'value',
            'SINGLE' => 'literal $HOME \n stays',
            'DOUBLE' => "line1\nline2 \"quoted\"",
            'MULTI' => "first\nsecond",
        ], $result['values']);
        $this->assertSame(['APP_NAME'], $result['duplicates']);
        $this->assertSame([], $result['errors']);
    }

    public function test_invalid_lines_are_reported_with_line_numbers(): void
    {
        $result = (new DotenvParser)->parse("OK=1\nno equals sign\nBAD NAME=x\nUNCLOSED='abc\nALSO_OK=2");

        $this->assertSame(['OK' => '1', 'ALSO_OK' => '2'], $result['values']);
        $this->assertSame([2, 3, 4], array_column($result['errors'], 'line'));
    }

    public function test_windows_line_endings(): void
    {
        $this->assertSame(['A' => '1', 'B' => '2'], (new DotenvParser)->parse("A=1\r\nB=2\r\n")['values']);
    }
}
