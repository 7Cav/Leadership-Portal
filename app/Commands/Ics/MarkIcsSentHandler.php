<?php

namespace App\Commands\Ics;

use App\Authorization\ScopeResolver;
use App\Models\IcsRecord;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\ActingFor;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekLabel;
use Carbon\CarbonImmutable;

/**
 * Marks a trooper as sent their section's ICS, or takes the mark off, as one audited action (`ics.marked_sent` or
 * `ics.unmarked`, AD-16, no reason), B/2-7 feedback. Who may: anyone whose write scope holds the section, as for its
 * roll call. A mark needs the trooper to be in the section now; taking one off does not, so a mistake can be undone
 * after a move. Marking again, or taking off a mark that is not there, writes and logs nothing; marking a trooper
 * another leader already marked is refused with who did (07DEC26), as their page may not have shown it yet.
 */
class MarkIcsSentHandler
{
    public const MARKED = 'ics.marked_sent';

    public const UNMARKED = 'ics.unmarked';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly IcsRepository $ics,
        private readonly AuditEnvelope $audit,
        private readonly ActingFor $acting,
    ) {}

    /**
     * @throws IcsForbiddenException when the section is outside the actor's write scope, or does not exist.
     * @throws InvalidIcsException when the unit is not a section, or a mark is for a trooper not in it.
     */
    public function handle(User $actor, MarkIcsSent $command): ?IcsRecord
    {
        $section = $this->units->find($command->sectionId);

        if ($section === null || ! $this->scope->writeScope($actor)->contains($section->id)) {
            throw new IcsForbiddenException($command->sectionId);
        }

        if ($section->type !== UnitType::Section) {
            throw InvalidIcsException::notASection();
        }

        $current = $this->ics->findRecord($command->trooperId, $section->id);

        if (! $command->sent) {
            return $current === null ? null : $this->audit->record(
                actorId: $actor->id,
                action: self::UNMARKED,
                reason: null,
                reasonRequired: false,
                mutation: fn () => $this->ics->unmark($command->trooperId, $section->id),
            );
        }

        if ($this->troopers->idsPlacedIn($section->id, [$command->trooperId])->isEmpty()) {
            throw InvalidIcsException::notInSection();
        }

        [$by] = $this->acting->attribute($actor->id);

        if ($current !== null) {
            // A second leader marking it after the first (07DEC26): told who did, so they do not send a second PM.
            if ($current->sent_by !== $by) {
                throw InvalidIcsException::alreadySent($this->nameOf($current->sentBy), WeekLabel::date($current->sent_at).' '.WeekLabel::zulu($current->sent_at));
            }

            return $current;
        }

        return $this->audit->record(
            actorId: $actor->id,
            action: self::MARKED,
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->ics->markSent($command->trooperId, $section->id, CarbonImmutable::now(), $by),
        );
    }

    /** The leader's roster name, such as "SGT Vasquez.R", else their forum username. */
    private function nameOf(?User $leader): ?string
    {
        if ($leader === null) {
            return null;
        }

        $trooper = $leader->cav_id === null ? null : $this->troopers->byCavId([(int) $leader->cav_id])->first();

        return $trooper?->display_name ?? $leader->username;
    }
}
