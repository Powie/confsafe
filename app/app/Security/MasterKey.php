<?php

namespace App\Security;

use Illuminate\Encryption\Encrypter;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * The master key used to encrypt secret object content at rest. Previous
 * keys are accepted for decryption only, which allows rotating the key
 * without downtime (see "php artisan confsafe:reencrypt").
 */
final class MasterKey
{
    public const CIPHER = 'aes-256-gcm';

    private const PREFIX = 'base64:';

    /**
     * @param  list<string>  $previousKeys
     */
    private function __construct(
        #[SensitiveParameter] private readonly string $key,
        #[SensitiveParameter] private readonly array $previousKeys = [],
    ) {}

    /**
     * Parse and validate the configured key and optional previous keys
     * ("base64:" followed by 32 random bytes each, previous keys comma-separated).
     *
     * @throws InvalidArgumentException when a key is missing, malformed or equals APP_KEY.
     */
    public static function fromConfig(
        #[SensitiveParameter] ?string $configured,
        #[SensitiveParameter] ?string $appKey = null,
        #[SensitiveParameter] ?string $previous = null,
    ): self {
        if (blank($configured)) {
            throw new InvalidArgumentException('CONFSAFE_MASTER_KEY is not set. Generate one with "php artisan confsafe:generate-master-key".');
        }

        $key = self::decode($configured, 'CONFSAFE_MASTER_KEY');

        if ($appKey !== null && hash_equals($configured, $appKey)) {
            throw new InvalidArgumentException('CONFSAFE_MASTER_KEY must differ from APP_KEY.');
        }

        $previousKeys = collect(explode(',', (string) $previous))
            ->map(fn (string $value): string => trim($value))
            ->filter()
            ->map(fn (string $value): string => self::decode($value, 'CONFSAFE_PREVIOUS_MASTER_KEYS'))
            ->reject(fn (string $value): bool => hash_equals($value, $key))
            ->values()
            ->all();

        return new self($key, $previousKeys);
    }

    public static function generate(): string
    {
        return self::PREFIX.base64_encode(Encrypter::generateKey(self::CIPHER));
    }

    /**
     * Encrypts with the current key and decrypts with the current or a previous key.
     */
    public function encrypter(): Encrypter
    {
        return (new Encrypter($this->key, self::CIPHER))->previousKeys($this->previousKeys);
    }

    public function hasPreviousKeys(): bool
    {
        return $this->previousKeys !== [];
    }

    private static function decode(#[SensitiveParameter] string $value, string $name): string
    {
        if (! str_starts_with($value, self::PREFIX)) {
            throw new InvalidArgumentException("{$name} must start with \"base64:\".");
        }

        $key = base64_decode(substr($value, strlen(self::PREFIX)), true);

        if ($key === false || ! Encrypter::supported($key, self::CIPHER)) {
            throw new InvalidArgumentException("{$name} must contain exactly 32 base64-encoded bytes.");
        }

        return $key;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['key' => '[redacted]', 'previous_keys' => count($this->previousKeys).' [redacted]'];
    }
}
