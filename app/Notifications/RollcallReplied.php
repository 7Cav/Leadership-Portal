<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells a section's leaders that a trooper's reply on the week's roll call thread says they cannot attend or asks for
 * a make-up, the first time the reply reader reads it, for the header's bell. Stored only (the database channel). Sent
 * by the reply reader's alerts (`Commands\Attendance\RollcallReplyAlerts`), which words the message and its link to
 * the trooper's card on the roll call.
 */
class RollcallReplied extends Notification
{
    public function __construct(
        public readonly string $message,
        public readonly string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{kind: string, message: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'rollcall_reply',
            'message' => $this->message,
            'url' => $this->url,
        ];
    }
}
