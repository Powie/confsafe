<?php

namespace Tests\Feature;

use App\Security\MasterKey;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasterKeyTest extends TestCase
{
    public function test_generated_key_encrypts_and_decrypts(): void
    {
        $encrypter = MasterKey::fromConfig(MasterKey::generate())->encrypter();

        $payload = $encrypter->encryptString('s3cret');

        $this->assertNotSame('s3cret', $payload);
        $this->assertSame('s3cret', $encrypter->decryptString($payload));
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function invalidKeys(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'without prefix' => [base64_encode(random_bytes(32))],
            'too short' => ['base64:'.base64_encode(random_bytes(16))],
            'not base64' => ['base64:not*valid*base64'],
        ];
    }

    #[DataProvider('invalidKeys')]
    public function test_invalid_keys_are_rejected(?string $key): void
    {
        $this->expectException(InvalidArgumentException::class);

        MasterKey::fromConfig($key);
    }

    public function test_key_must_differ_from_app_key(): void
    {
        $key = MasterKey::generate();

        $this->expectExceptionMessage('must differ from APP_KEY');

        MasterKey::fromConfig($key, $key);
    }

    public function test_debug_output_does_not_reveal_the_key(): void
    {
        $key = MasterKey::generate();

        $dump = print_r(MasterKey::fromConfig($key), true);

        $this->assertStringNotContainsString(substr($key, 7), $dump);
        $this->assertStringContainsString('[redacted]', $dump);
    }

    public function test_health_check_passes_with_a_valid_master_key(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_health_check_fails_without_master_key(): void
    {
        config(['confsafe.master_key' => null]);

        $this->get('/up')->assertServerError();
    }
}
