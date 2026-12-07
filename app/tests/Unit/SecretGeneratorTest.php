<?php

namespace Tests\Unit;

use App\Security\SecretGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SecretGeneratorTest extends TestCase
{
    public function test_secret_has_the_requested_length_and_every_selected_group(): void
    {
        $generator = new SecretGenerator;

        foreach ([8, 20, 48] as $length) {
            $secret = $generator->generate($length, ['lowercase', 'uppercase', 'digits', 'symbols']);

            $this->assertSame($length, strlen($secret));
            $this->assertMatchesRegularExpression('/[a-z]/', $secret);
            $this->assertMatchesRegularExpression('/[A-Z]/', $secret);
            $this->assertMatchesRegularExpression('/[0-9]/', $secret);
            $this->assertMatchesRegularExpression('/[^a-zA-Z0-9]/', $secret);
        }
    }

    public function test_only_selected_groups_are_used(): void
    {
        $secret = (new SecretGenerator)->generate(48, ['digits']);

        $this->assertMatchesRegularExpression('/^[0-9]{48}$/', $secret);
    }

    public function test_symbols_never_contain_quotes_backslashes_or_hashes(): void
    {
        $secret = (new SecretGenerator)->generate(48, ['symbols']);

        $this->assertDoesNotMatchRegularExpression('/["\'\\\\#`]/', $secret);
    }

    public function test_secrets_differ(): void
    {
        $generator = new SecretGenerator;

        $this->assertNotSame($generator->generate(32, ['lowercase']), $generator->generate(32, ['lowercase']));
    }

    /**
     * @return array<string, array{0: int, 1: list<string>}>
     */
    public static function invalidInput(): array
    {
        return [
            'too short' => [7, ['digits']],
            'too long' => [49, ['digits']],
            'no group' => [16, []],
            'unknown group' => [16, ['emoji']],
        ];
    }

    /**
     * @param  list<string>  $groups
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(int $length, array $groups): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SecretGenerator)->generate($length, $groups);
    }
}
