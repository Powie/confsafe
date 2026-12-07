<?php

namespace App\Support;

use App\Security\MasterKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Read-only health information for the settings page. Scheduler and queue
 * report through heartbeats written by routes/console.php.
 */
class SystemStatus
{
    public const SCHEDULER_HEARTBEAT_KEY = 'confsafe:heartbeat:scheduler';

    public const QUEUE_HEARTBEAT_KEY = 'confsafe:heartbeat:queue';

    /** A heartbeat older than this many minutes counts as stopped. */
    private const SCHEDULER_STALE_MINUTES = 5;

    private const QUEUE_STALE_MINUTES = 15;

    /**
     * @return list<array{label: string, value: string, state: 'ok'|'warning'|'danger'|'info'}>
     */
    public function checks(): array
    {
        return [
            ['label' => __('Version'), 'value' => (string) config('confsafe.version'), 'state' => 'info'],
            $this->masterKey(),
            $this->heartbeat(__('Scheduler'), self::SCHEDULER_HEARTBEAT_KEY, self::SCHEDULER_STALE_MINUTES),
            $this->heartbeat(__('Queue worker'), self::QUEUE_HEARTBEAT_KEY, self::QUEUE_STALE_MINUTES),
            $this->queueBacklog(),
            ['label' => __('Mail'), 'value' => config('mail.default').' · '.config('mail.from.address'), 'state' => 'info'],
            ['label' => __('Database'), 'value' => DB::connection()->getDriverName(), 'state' => 'info'],
            ['label' => 'PHP / Laravel', 'value' => PHP_VERSION.' / '.app()->version(), 'state' => 'info'],
        ];
    }

    /**
     * @return array{label: string, value: string, state: 'ok'|'warning'|'danger'}
     */
    private function masterKey(): array
    {
        $label = __('Master key');

        try {
            $masterKey = app(MasterKey::class);
        } catch (Throwable) {
            return ['label' => $label, 'value' => __('Not configured or invalid'), 'state' => 'danger'];
        }

        return $masterKey->hasPreviousKeys()
            ? ['label' => $label, 'value' => __('Rotation not finished: run "php artisan confsafe:reencrypt", then remove the previous keys.'), 'state' => 'warning']
            : ['label' => $label, 'value' => __('Configured'), 'state' => 'ok'];
    }

    /**
     * @return array{label: string, value: string, state: 'ok'|'danger'}
     */
    private function heartbeat(string $label, string $key, int $staleMinutes): array
    {
        $timestamp = Cache::get($key);

        if ($timestamp === null) {
            return ['label' => $label, 'value' => __('No sign of life yet'), 'state' => 'danger'];
        }

        $seen = now()->setTimestamp((int) $timestamp);
        $value = __('Last run :time', ['time' => $seen->diffForHumans()]);

        return ['label' => $label, 'value' => $value, 'state' => $seen->diffInMinutes(now()) <= $staleMinutes ? 'ok' : 'danger'];
    }

    /**
     * @return array{label: string, value: string, state: 'ok'|'warning'|'info'}
     */
    private function queueBacklog(): array
    {
        $label = __('Queued / failed jobs');

        if (config('queue.default') !== 'database' || ! Schema::hasTable('jobs') || ! Schema::hasTable('failed_jobs')) {
            return ['label' => $label, 'value' => (string) config('queue.default'), 'state' => 'info'];
        }

        $pending = DB::table('jobs')->count();
        $failed = DB::table('failed_jobs')->count();

        return ['label' => $label, 'value' => $pending.' / '.$failed, 'state' => $failed > 0 ? 'warning' : 'ok'];
    }
}
