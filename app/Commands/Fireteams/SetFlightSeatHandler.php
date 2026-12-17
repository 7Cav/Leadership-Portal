<?php

namespace App\Commands\Fireteams;

use App\Authorization\ScopeResolver;
use App\Models\FlightSeat;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\FireteamRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\SectionFireteams;
use App\Support\Audit\AuditEnvelope;

/**
 * Sets a trooper's seat in their section's flights as one audited action (AD-16): `flight.seat_set`, or
 * `flight.seat_cleared` when the seat is taken away. Clearing a trooper who has no seat changes nothing and logs
 * nothing.
 *
 * Only a leader who commands the section may do it ({@see ScopeResolver::commandsUnit()}), as with fireteams; a staff
 * grant reads the roll call but does not change it. The section must group by flights ({@see SectionFireteams::usesFlights()}),
 * the trooper must be placed in it now, and the seat must be free. Unlike a fireteam, a flight needs no lead: any seat
 * of any flight may be filled first, and the SL and ASL take a seat like anyone else.
 */
class SetFlightSeatHandler
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly FireteamRepository $fireteams,
        private readonly AuditEnvelope $audit,
        private readonly SectionFireteams $sectionFireteams,
    ) {}

    /**
     * @return FlightSeat|null the row written or removed; null when there was nothing to remove.
     *
     * @throws FireteamForbiddenException when the actor does not command the section (or it does not exist).
     * @throws InvalidFireteamException when the change breaks one of the rules above.
     */
    public function handle(User $actor, SetFlightSeat $command): ?FlightSeat
    {
        $section = $this->units->find($command->sectionId);

        // A unit that does not exist is refused like one outside the actor's command, so ids cannot be probed (AD-8).
        if ($section === null || ! $this->scope->commandsUnit($actor, $section)) {
            throw new FireteamForbiddenException($command->sectionId);
        }

        if ($section->type !== UnitType::Section) {
            throw InvalidFireteamException::notASection($section->id);
        }

        if (! $this->sectionFireteams->usesFlights($section)) {
            throw InvalidFireteamException::noFlights();
        }

        $trooper = $this->troopers->placedIn($section->id)->firstWhere('id', $command->trooperId)
            ?? throw InvalidFireteamException::notPlaced($command->trooperId);

        if ($command->flight === null || $command->seat === null) {
            if ($this->fireteams->seatsIn($section->id)->get($trooper->id) === null) {
                return null;
            }

            try {
                return $this->audit->record(
                    actorId: $actor->id,
                    action: 'flight.seat_cleared',
                    reason: null,
                    reasonRequired: false,
                    mutation: fn () => $this->fireteams->unseat($section->id, $trooper->id) ?? throw new FireteamUnchangedException,
                );
            } catch (FireteamUnchangedException) {
                // A racing request cleared it first: the losing attempt rolled back without an entry.
                return null;
            }
        }

        if ($command->flight < 1 || $command->flight > FlightSeat::MAX_FLIGHTS || $command->seat < 1 || $command->seat > FlightSeat::SEATS) {
            throw InvalidFireteamException::noSuchSeat();
        }

        $label = FlightSeat::label($command->flight, $command->seat);
        $holder = $this->fireteams->seatsIn($section->id)
            ->first(fn (FlightSeat $row) => $row->flight === $command->flight && $row->seat === $command->seat);

        if ($holder !== null && $holder->trooper_id !== $trooper->id) {
            throw InvalidFireteamException::seatTaken($label);
        }

        return $this->audit->record(
            actorId: $actor->id,
            action: 'flight.seat_set',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->fireteams->seat($section->id, $trooper->id, $command->flight, $command->seat)
                ?? throw InvalidFireteamException::seatTaken($label),
        );
    }
}
