<?php

namespace App\Filament\Resources\Projects;

use App\Import\TransferResult;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Shows the outcome of an import or environment copy. Only object names and
 * reasons are listed, never values.
 */
class TransferNotification
{
    public static function send(string $title, TransferResult $result): void
    {
        $problems = $result->counts()['skipped'] + $result->counts()['errors'];

        Notification::make()
            ->title($title)
            ->body(new HtmlString(nl2br(e($result->summary()))))
            ->color($problems > 0 ? 'warning' : 'success')
            ->icon($problems > 0 ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
            ->persistent($problems > 0)
            ->send();
    }
}
