<?php

use App\Jobs\QueueHeartbeat;
use App\Support\SystemStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::command('confsafe:notify-expiring')->hourly()->withoutOverlapping();

// Removes expired share links (and their encrypted content).
Schedule::command('model:prune')->hourly();

// Heartbeats for the system status on the settings page.
Schedule::call(fn () => Cache::forever(SystemStatus::SCHEDULER_HEARTBEAT_KEY, now()->getTimestamp()))
    ->name('scheduler-heartbeat')
    ->everyMinute();
Schedule::job(new QueueHeartbeat)->everyFiveMinutes();
