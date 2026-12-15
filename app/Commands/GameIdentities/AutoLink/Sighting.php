<?php

namespace App\Commands\GameIdentities\AutoLink;

use DateTimeImmutable;

/**
 * One player seen in one session on a game's training server (#1002): the session it belongs to (a captured practice, or
 * a server's day), when that session was, and the name and ID the server reported. `$isGameId` is false for an ID that is
 * a service's own number for the player (a BattleMetrics player number), which is never linked.
 */
final readonly class Sighting
{
    public function __construct(
        public string $session,
        public DateTimeImmutable $at,
        public string $name,
        public string $platformId,
        public bool $isGameId = true,
    ) {}
}
