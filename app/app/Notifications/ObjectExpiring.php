<?php

namespace App\Notifications;

use App\Filament\Resources\ConfigObjects\ConfigObjectResource;
use App\Models\ConfigObject;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells project admins that a secret or key expires soon or has expired.
 * Contains the address and date only, never the content.
 */
class ObjectExpiring extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ConfigObject $object) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->body())
            ->action(__('Open object'), $this->url())
            ->line(__('Create a new version or extend the validity before pipelines start failing.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title())
            ->body($this->body())
            ->icon('heroicon-o-clock')
            ->iconColor($this->hasExpired() ? 'danger' : 'warning')
            ->actions([
                Action::make('open')
                    ->label(__('Open object'))
                    ->url($this->url())
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    private function hasExpired(): bool
    {
        return ! $this->object->valid_until->isFuture();
    }

    private function title(): string
    {
        return $this->hasExpired()
            ? __(':address has expired', ['address' => $this->object->address()])
            : __(':address expires soon', ['address' => $this->object->address()]);
    }

    private function body(): string
    {
        return __(':type ":address" is valid until :date.', [
            'type' => $this->object->type->getLabel(),
            'address' => $this->object->address(),
            'date' => $this->object->valid_until->isoFormat('LLL'),
        ]);
    }

    private function url(): string
    {
        return ConfigObjectResource::getUrl('view', ['record' => $this->object]);
    }
}
