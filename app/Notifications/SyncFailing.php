<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells S6, in the header's bell, that one of the portal's syncs (roster, LOA, calendar...) has failed or finished with
 * problems several runs in a row, or that a run is clean again after S6 was told. Stored only (the database channel).
 * Sent by `Commands\Syncs\SyncFailureAlerts`, which words the message; the link opens the page that lists the runs.
 */
class SyncFailing extends Notification
{
    public function __construct(
        public readonly string $message,
        public readonly string $url,
        public readonly bool $recovered = false,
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
            'kind' => $this->recovered ? 'sync_recovered' : 'sync_failing',
            'message' => $this->message,
            'url' => $this->url,
        ];
    }
}
