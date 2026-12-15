<?php

namespace App\Commands\GameIdentities;

use App\Commands\Guests\RecordedGuest;

/**
 * What {@see LinkUnmatchedPlayerHandler} did. `marked` counts the attended mark the link gave a trooper on the
 * practice's own rollcall (0 for a guest, and when a leader's mark stood). `guest` is set when the trooper came from
 * outside the section: the guest entry the link added (or found, already added by hand) at the practice, with what
 * became of their make-up. `notGuest` says, in a sentence for the leader, why a trooper from outside was linked but
 * not listed as a guest (too short a time on the server, a locked or confirmed week, already listed another way).
 * `guestAdded` is true only when this link made the guest entry, so its Undo takes away only an entry it made.
 */
final readonly class UnmatchedLinkResult
{
    public function __construct(
        public int $marked,
        public bool $outside = false,
        public ?RecordedGuest $guest = null,
        public ?string $notGuest = null,
        public bool $guestAdded = false,
    ) {}
}
