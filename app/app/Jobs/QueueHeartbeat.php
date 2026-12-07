<?php

namespace App\Jobs;

use App\Support\SystemStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Dispatched by the scheduler; when a worker runs it, the settings page knows
 * that the queue is processed.
 */
class QueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::forever(SystemStatus::QUEUE_HEARTBEAT_KEY, now()->getTimestamp());
    }
}
