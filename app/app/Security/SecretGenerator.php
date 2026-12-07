<?php

namespace App\Security;

use InvalidArgumentException;

/**
 * Generates random secrets with a cryptographically secure RNG. Every
 * selected character group is guaranteed to appear at least once.
 */
class SecretGenerator
{
    public const MIN_LENGTH = 8;

    public const MAX_LENGTH = 48;

    /**
     * Character groups. Symbols avoid quotes, backslash and "#" so values stay
     * safe in .env files and do not collide with ##NAME## placeholders.
     *
     * @var array<string, string>
     */
    public const GROUPS = [
        'lowercase' => 'abcdefghijklmnopqrstuvwxyz',
        'uppercase' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
        'digits' => '0123456789',
        'symbols' => '!$%&()*+,-./:;<=>?@[]^_{|}~',
    ];

    /**
     * @param  list<string>  $groups  Keys of GROUPS
     */
    public function generate(int $length, array $groups): string
    {
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf('Length must be between %d and %d.', self::MIN_LENGTH, self::MAX_LENGTH));
        }

        $groups = array_values(array_unique($groups));

        if ($groups === [] || array_diff($groups, array_keys(self::GROUPS)) !== []) {
            throw new InvalidArgumentException('Select at least one valid character group.');
        }

        $alphabet = implode('', array_map(fn (string $group): string => self::GROUPS[$group], $groups));

        // One character from each selected group, the rest from the combined alphabet.
        $characters = array_map(fn (string $group): string => self::pick(self::GROUPS[$group]), $groups);

        while (count($characters) < $length) {
            $characters[] = self::pick($alphabet);
        }

        // Fisher-Yates shuffle with random_int so the guaranteed characters are not predictable.
        for ($i = count($characters) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$characters[$i], $characters[$j]] = [$characters[$j], $characters[$i]];
        }

        return implode('', $characters);
    }

    private static function pick(string $alphabet): string
    {
        return $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
}
