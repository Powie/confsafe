<?php

namespace App\Console\Commands;

use App\Enums\ObjectType;
use App\Enums\ProjectRole;
use App\Enums\UserRole;
use App\Models\ConfigObject;
use App\Models\User;
use App\Notifications\ObjectExpiring;
use App\Support\SystemSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

#[Signature('confsafe:notify-expiring')]
#[Description('Notify project admins about secrets and keys that expire soon or have just expired')]
class NotifyExpiringObjects extends Command
{
    /** Expired objects older than this are not announced anymore (e.g. on first run). */
    private const EXPIRED_LOOKBACK_DAYS = 7;

    public function handle(): int
    {
        $thresholds = collect(app(SystemSettings::class)->expiryNoticeDays());
        $sent = 0;

        if ($thresholds->isEmpty()) {
            $this->info('Expiry notices are switched off.');

            return self::SUCCESS;
        }

        ConfigObject::query()
            ->with(['project.organization', 'environment'])
            ->whereIn('type', array_filter(ObjectType::cases(), fn (ObjectType $type): bool => $type->hasValidity()))
            ->whereNotNull('valid_until')
            ->whereBetween('valid_until', [now()->subDays(self::EXPIRED_LOOKBACK_DAYS), now()->addDays($thresholds->first())])
            ->each(function (ConfigObject $object) use ($thresholds, &$sent): void {
                $threshold = $this->dueThreshold($object, $thresholds->all());

                if ($threshold === null) {
                    return;
                }

                $recipients = $this->recipients($object);

                if ($recipients->isNotEmpty()) {
                    Notification::send($recipients, new ObjectExpiring($object));
                    $sent += $recipients->count();
                }

                $object->forceFill([
                    'expiry_notified_until' => $object->valid_until,
                    'expiry_notified_days' => $threshold,
                ])->saveQuietly();
            });

        $this->info("Sent {$sent} expiry notification(s).");

        return self::SUCCESS;
    }

    /**
     * The threshold whose notice is due now, or null if it was already sent.
     *
     * @param  list<int>  $thresholds  Descending, e.g. [14, 1, 0]
     */
    private function dueThreshold(ConfigObject $object, array $thresholds): ?int
    {
        $secondsLeft = now()->diffInSeconds($object->valid_until, false);
        $daysLeft = $secondsLeft <= 0 ? 0 : (int) ceil($secondsLeft / 86400);

        // The smallest threshold that has been reached.
        $reached = collect($thresholds)->filter(fn (int $days): bool => $daysLeft <= $days)->min();

        if ($reached === null) {
            return null;
        }

        // A changed valid_until starts the notices over.
        $alreadyNotified = $object->expiry_notified_until?->equalTo($object->valid_until)
            ? $object->expiry_notified_days
            : null;

        return $alreadyNotified !== null && $alreadyNotified <= $reached ? null : $reached;
    }

    /**
     * Active project admins; if the project has none, the active owners of its
     * organization; if there are none either, all active super admins.
     *
     * @return Collection<int, User>
     */
    private function recipients(ConfigObject $object): Collection
    {
        $admins = $object->project->members()
            ->where('is_active', true)
            ->wherePivot('role', ProjectRole::Admin->value)
            ->get();

        if ($admins->isNotEmpty()) {
            return $admins;
        }

        $owners = $object->project->organization->owners()
            ->where('is_active', true)
            ->where('role', UserRole::GlobalAdmin->value)
            ->get();

        return $owners->isNotEmpty()
            ? $owners
            : User::query()->where('is_active', true)->where('role', UserRole::SuperAdmin->value)->get();
    }
}
