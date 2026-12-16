<?php

namespace App\Commands\PlatoonFtxes;

use App\Authorization\ScopeResolver;
use App\Models\PlatoonFtx;
use App\Models\SectionPractice;
use App\Models\Unit;
use App\Models\User;
use App\Repositories\PlatoonFtxRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;

/**
 * Schedules a platoon FTX, or changes one, through the audited envelope (13DEC26; no reason, like a practice slot).
 *
 * A platoon FTX is posted in the platoon's forum, never on the 7Cav calendar, so the portal learns of it only here. The
 * game is the platoon's own (or the nearest unit's above it), fixed when it is saved. The sections ticked have their
 * practice in the FTX's Cav week replaced by it: the week is moved to the FTX's window, so the practice capture reads
 * the whole FTX and a trooper there for the presence minimum is marked present. A section unticked goes back to its
 * slot's hour.
 *
 * Refused before anything is written ({@see PlatoonFtxRules}): a platoon the actor does not command (or previews), a
 * unit that is not a platoon, one with no game, times that end before they start or run under
 * {@see PlatoonFtxRules::MIN_MINUTES} minutes or over {@see PlatoonFtxRules::MAX_HOURS} hours, a start before the week
 * floor or more than a year ahead, no name, a ticked unit that is not one of the platoon's sections, an FTX already read
 * from the servers, and any section whose practice can no longer change (report sent, practice read, replaced by
 * another FTX), whether it is being replaced or put back.
 */
class SavePlatoonFtxHandler
{
    public const SAVED = 'platoon_ftx.saved';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly PlatoonFtxRules $rules,
        private readonly PlatoonFtxRepository $ftxes,
        private readonly SectionPracticeRepository $practices,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws PlatoonFtxForbiddenException when the actor may not write the platoon's FTXs.
     * @throws InvalidPlatoonFtxException when it cannot be saved as given (see the class docblock).
     */
    public function handle(User $actor, SavePlatoonFtx $command): PlatoonFtx
    {
        $platoon = $this->platoon($actor, $command->platoonId);
        $existing = null;

        if ($command->ftxId !== null) {
            $existing = $this->ftxes->find($command->ftxId);

            if ($existing === null || $existing->platoon_id !== $platoon->id) {
                throw InvalidPlatoonFtxException::gone();
            }

            if ($this->ftxes->wasRead($existing)) {
                throw InvalidPlatoonFtxException::alreadyRead();
            }
        }

        $title = trim($command->title);
        $start = CarbonImmutable::instance($command->startsAt)->utc()->startOfMinute();
        $end = CarbonImmutable::instance($command->endsAt)->utc()->startOfMinute();
        $this->checkTimes($title, $start, $end);

        $gameId = $this->units->gameOf($platoon->id)?->gameId ?? throw InvalidPlatoonFtxException::noGame();
        $weekStart = WeekOf::start($start);
        $sections = $this->rules->sectionsOf($platoon)->keyBy('id');
        $ticked = array_values(array_unique(array_map('intval', $command->replacesSectionIds)));

        foreach ($ticked as $sectionId) {
            if (! $sections->has($sectionId)) {
                throw InvalidPlatoonFtxException::notInPlatoon();
            }
        }

        // Every practice that changes, replaced or put back, must still be open to change.
        $before = $existing?->replacedPractices ?? collect();
        $timesChanged = $existing !== null && ($existing->starts_at->getTimestamp() !== $start->getTimestamp() || $existing->ends_at->getTimestamp() !== $end->getTimestamp());
        $release = $before->filter(fn (SectionPractice $practice) => ! $practice->week_start->equalTo($weekStart) || ! in_array($practice->section_id, $ticked, true));

        foreach ($release as $practice) {
            $this->refuseIfLocked($sections->get($practice->section_id) ?? $this->units->find($practice->section_id), $practice->week_start, $practice, $existing);
        }

        $current = $this->practices->forSections($ticked, $weekStart);

        foreach ($ticked as $sectionId) {
            $practice = $current->get($sectionId);
            $already = $practice?->replaced_by_ftx_id !== null && $practice->replaced_by_ftx_id === $existing?->id;

            if (! $already || $timesChanged) {
                $this->refuseIfLocked($sections->get($sectionId), $weekStart, $practice, $existing);
            }
        }

        $values = [
            'platoon_id' => $platoon->id,
            'game_id' => $gameId,
            'title' => $title,
            'starts_at' => $start,
            'ends_at' => $end,
            'thread_url' => $command->threadUrl === null || trim($command->threadUrl) === '' ? null : trim($command->threadUrl),
            'updated_by' => $actor->id,
        ] + ($existing === null ? ['created_by' => $actor->id] : []);

        return $this->audit->record($actor->id, self::SAVED, null, false, function () use ($existing, $values, $ticked, $weekStart, $release) {
            $replace = array_map(fn (int $sectionId) => $this->practices->findOrCreate($sectionId, $weekStart)->id, $ticked);

            return $this->ftxes->save($existing, $values, $replace, $release->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
        });
    }

    private function platoon(User $actor, int $platoonId): Unit
    {
        $platoon = $this->scope->resolve($actor)->contains($platoonId) ? $this->units->find($platoonId) : null;

        if ($platoon === null || ! $this->scope->commandsUnit($actor, $platoon) || ! $this->scope->writeScope($actor)->contains($platoonId)) {
            throw PlatoonFtxForbiddenException::write();
        }

        if (! $this->rules->mayWrite($actor, $platoon)) {
            throw InvalidPlatoonFtxException::notAPlatoon();
        }

        return $platoon;
    }

    private function checkTimes(string $title, CarbonImmutable $start, CarbonImmutable $end): void
    {
        if ($title === '') {
            throw InvalidPlatoonFtxException::titleMissing();
        }

        if ($end <= $start) {
            throw InvalidPlatoonFtxException::badTimes();
        }

        $minutes = intdiv($end->getTimestamp() - $start->getTimestamp(), 60);

        if ($minutes < PlatoonFtxRules::MIN_MINUTES) {
            throw InvalidPlatoonFtxException::tooShort(PlatoonFtxRules::MIN_MINUTES);
        }

        if ($minutes > PlatoonFtxRules::MAX_HOURS * 60) {
            throw InvalidPlatoonFtxException::tooLong(PlatoonFtxRules::MAX_HOURS);
        }

        if (! PlatoonFtxRules::inRange($start)) {
            throw InvalidPlatoonFtxException::outOfRange();
        }
    }

    private function refuseIfLocked(?Unit $section, CarbonImmutable $weekStart, ?SectionPractice $practice, ?PlatoonFtx $ftx): void
    {
        if ($section === null) {
            return;
        }

        if (($why = $this->rules->sectionRefusal($section, $weekStart, $practice, $ftx)) !== null) {
            throw new InvalidPlatoonFtxException($why);
        }
    }
}
