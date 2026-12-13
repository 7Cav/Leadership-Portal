<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells a section's leader, in the header's bell, which of their troopers the game identity link matched to an in-game ID
 * on its own (#1002), so a wrong link is caught: the link opens Game identities, where each automatic link can be
 * undone. Stored only (the database channel). Sent once per run and section by the link Command, which words each line.
 */
class IdentitiesAutoLinked extends Notification
{
    /** @param  list<string>  $lines  one per link: "SGT Smith.J on Hell Let Loose: 76561198000000001" */
    public function __construct(
        public readonly string $section,
        public readonly array $lines,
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
        $count = count($this->lines);

        return [
            'kind' => 'identities_auto_linked',
            'message' => sprintf(
                '%d %s in %s %s linked to their game ID automatically: %s. Undo a wrong one on Game identities.',
                $count,
                $count === 1 ? 'trooper' : 'troopers',
                $this->section,
                $count === 1 ? 'was' : 'were',
                implode('; ', $this->lines),
            ),
            'url' => $this->url,
        ];
    }
}
