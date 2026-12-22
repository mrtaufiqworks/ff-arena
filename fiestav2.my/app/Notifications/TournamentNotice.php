<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Generic, localised tournament notice. Parameters must never contain raw
 * MyKad numbers or sensitive documents (spec §30).
 */
class TournamentNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 1800];

    public function __construct(public string $key, public array $params = []) {}

    public function via(object $notifiable): array
    {
        return $notifiable->hasVerifiedEmail() ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $notifiable->locale ?? 'en';

        return (new MailMessage)
            ->subject(__("notices.{$this->key}.subject", $this->params, $locale))
            ->greeting(__('notices.greeting', [], $locale))
            ->line(__("notices.{$this->key}.body", $this->params, $locale))
            ->action(__('notices.open_portal', [], $locale), url('/portal'))
            ->salutation(__('notices.salutation', [], $locale));
    }

    public function toArray(object $notifiable): array
    {
        return ['key' => $this->key, 'params' => $this->params];
    }
}
