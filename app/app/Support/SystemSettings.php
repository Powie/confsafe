<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * System-wide settings that super admins change in the panel. Settings that
 * were never saved fall back to the defaults from config/confsafe.php.
 * Secrets such as the master key are deliberately not part of this.
 */
class SystemSettings
{
    private const CACHE_KEY = 'confsafe:settings';

    /** Upper limit for binary uploads in kilobytes (PHP upload_max_filesize of the image). */
    public const MAX_FILE_KILOBYTES_LIMIT = 8192;

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    /**
     * @return array{expiry_notice_days: list<int>, token_default_days: ?int, token_max_days: ?int, api_rate_limit: int, max_file_kilobytes: int, share_link_max_hours: int}
     */
    public function defaults(): array
    {
        return [
            'expiry_notice_days' => array_map(intval(...), config('confsafe.expiry_notice_days')),
            'token_default_days' => 365,
            'token_max_days' => null,
            'api_rate_limit' => (int) config('confsafe.tokens.rate_limit'),
            'max_file_kilobytes' => 5120,
            'share_link_max_hours' => max(config('confsafe.share_link_hours')),
        ];
    }

    /**
     * @return array{expiry_notice_days: list<int>, token_default_days: ?int, token_max_days: ?int, api_rate_limit: int, max_file_kilobytes: int, share_link_max_hours: int}
     */
    public function all(): array
    {
        return array_replace($this->defaults(), array_intersect_key($this->stored(), $this->defaults()));
    }

    /**
     * Store the given settings and return the keys whose value changed.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    public function update(array $values): array
    {
        $current = $this->all();
        $changed = [];

        foreach (array_intersect_key($values, $this->defaults()) as $key => $value) {
            if ($current[$key] !== $value) {
                $changed[] = $key;
            }

            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(self::CACHE_KEY);
        $this->stored = null;

        return $changed;
    }

    /**
     * Days before valid_until at which notices are sent, largest first. Empty: no notices.
     *
     * @return list<int>
     */
    public function expiryNoticeDays(): array
    {
        $days = array_values(array_unique($this->all()['expiry_notice_days']));
        rsort($days);

        return $days;
    }

    /** Days until a new token expires by default; null: no expiry preset. */
    public function tokenDefaultDays(): ?int
    {
        return $this->all()['token_default_days'];
    }

    /** Longest allowed token lifetime in days; null: tokens may never expire. */
    public function tokenMaxDays(): ?int
    {
        return $this->all()['token_max_days'];
    }

    /** API requests per minute and token. */
    public function apiRateLimit(): int
    {
        return $this->all()['api_rate_limit'];
    }

    public function maxFileKilobytes(): int
    {
        return $this->all()['max_file_kilobytes'];
    }

    /**
     * Durations offered for one-time links, up to the configured maximum.
     *
     * @return list<int>
     */
    public function shareLinkHours(): array
    {
        $max = $this->all()['share_link_max_hours'];

        return array_values(array_filter(config('confsafe.share_link_hours'), fn (int $hours): bool => $hours <= $max));
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        return $this->stored ??= Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => Setting::query()->pluck('value', 'key')->all(),
        );
    }
}
