<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells S6, in the header's bell, that one of a game's attendance feeds failed several reads in a row, or that it answers
 * again after S6 was told. Stored only (the database channel). Sent by `Commands\Capture\FeedFailureAlerts`, which words
 * the message; the link opens the Servers tab of Games and servers, where the feed's last reads are listed.
 */
class FeedFailing extends Notification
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
            'kind' => $this->recovered ? 'feed_recovered' : 'feed_failing',
            'message' => $this->message,
            'url' => $this->url,
        ];
    }
}
