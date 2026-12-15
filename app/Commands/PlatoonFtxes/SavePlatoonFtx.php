<?php

namespace App\Commands\PlatoonFtxes;

use DateTimeInterface;

/**
 * Schedule a platoon FTX, or change one (`$ftxId`): its title, start and end (UTC), the forum thread when there is one,
 * and the sections of the platoon whose practice that Cav week it stands in for (13DEC26).
 */
final readonly class SavePlatoonFtx
{
    /**
     * @param  list<int>  $replacesSectionIds
     */
    public function __construct(
        public int $platoonId,
        public ?int $ftxId,
        public string $title,
        public DateTimeInterface $startsAt,
        public DateTimeInterface $endsAt,
        public ?string $threadUrl,
        public array $replacesSectionIds,
    ) {}
}
