<?php

namespace App\Rollcall;

use App\Models\ArtifactType;
use App\Models\Trooper;
use App\Repositories\TrooperPlacementRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * How each trooper of a section arrived there, so the ICS page sends the matching message (06DEC26): a new trooper, a
 * re-enlistment or an incoming transfer ({@see ArtifactType::ics()}). Read from what the portal records, in this order:
 *
 *  1. **re-enlistment**: the roster sync saw the trooper come back to a serving roster after leaving the Cav
 *     (`troopers.returned_at`), no more than a week before their placement here began (or at any time while placed
 *     here). Cav's roster says nothing of a return the portal did not see, so one from before 06DEC26 is not known;
 *  2. **incoming transfer**: the placement history has the trooper in another unit just before this one;
 *  3. **new trooper**: otherwise, a first placement, or one from before the portal kept placement history.
 *
 * `signal` names which of these decided it, so the page can say why.
 */
final class IcsArrivals
{
    /** How long before a placement began a return still counts as the reason for it. */
    public const RETURN_SLACK_DAYS = 7;

    public const SIGNAL_RETURNED = 'returned';

    public const SIGNAL_MOVED = 'moved';

    public const SIGNAL_PLACED = 'placed';

    public function __construct(
        private readonly TrooperPlacementRepository $placements,
    ) {}

    /**
     * @param  Collection<int, Trooper>  $troopers  the section's troopers
     * @return array<int, array{type: ArtifactType, at: ?CarbonImmutable, from: ?string, signal: string}> trooper id => how they arrived
     */
    public function in(int $sectionId, Collection $troopers): array
    {
        $arrivals = $this->placements->arrivalsIn($sectionId, $troopers->modelKeys());
        $result = [];

        foreach ($troopers as $trooper) {
            $since = $arrivals[$trooper->id]['since'] ?? null;
            $from = $arrivals[$trooper->id]['from'] ?? null;
            $returned = $trooper->returned_at;

            $result[$trooper->id] = match (true) {
                $returned !== null && ($since === null || $returned->greaterThanOrEqualTo($since->subDays(self::RETURN_SLACK_DAYS))) => [
                    'type' => ArtifactType::IcsReenlistment, 'at' => $returned, 'from' => null, 'signal' => self::SIGNAL_RETURNED,
                ],
                $from !== null => [
                    'type' => ArtifactType::IcsTransfer, 'at' => $since, 'from' => $from->callsign ?? $from->name, 'signal' => self::SIGNAL_MOVED,
                ],
                default => ['type' => ArtifactType::IcsNewTrooper, 'at' => $since, 'from' => null, 'signal' => self::SIGNAL_PLACED],
            };
        }

        return $result;
    }
}
