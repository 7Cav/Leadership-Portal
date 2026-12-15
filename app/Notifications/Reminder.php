<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A reminder in the header's bell before something is late: reports due on the deadline day, or a roll call not posted
 * the day before practice. Stored only (the database channel). `key` names the week (and unit) it is about, so the
 * sender gives each person one reminder per thing per week. Sent by `portal:send-reminders`, which words it.
 */
class Reminder extends Notification
{
    public const KIND = 'reminder';

    public function __construct(
        public readonly string $key,
        public readonly string $message,
        public readonly string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{kind: string, key: string, message: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => self::KIND,
            'key' => $this->key,
            'message' => $this->message,
            'url' => $this->url,
        ];
    }
}
