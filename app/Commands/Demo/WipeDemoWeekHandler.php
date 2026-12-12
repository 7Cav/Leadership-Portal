<?php

namespace App\Commands\Demo;

use App\Authorization\ScopeResolver;
use App\Commands\Guests\GuestAttendanceRefusedException;
use App\Commands\Guests\RemoveGuestAttendance;
use App\Commands\Guests\RemoveGuestAttendanceHandler;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\DemoWeekWipe;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * Demo mode's "Wipe demo changes" on a section's week: an Admin puts the week back as it was before demo mode went on,
 * so a live demo leaves nothing behind. Goes, when made or done at or after that moment: the section's report for the
 * week (a report sent during the demo goes back to a draft; one made during it is deleted), the practice's
 * confirmation, the guests added by hand (through {@see RemoveGuestAttendanceHandler}, which takes back their make-ups),
 * the marks, the replies read, the capture rows, the posted and created stamps, and the practice itself when it was
 * made during the demo. Anything older stays as it is, even when the demo changed it. One audit entry,
 * `demo-mode.week-wiped`, on the section, beside the guest removals' own entries.
 */
class WipeDemoWeekHandler
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly DemoMode $demoMode,
        private readonly UnitRepository $units,
        private readonly DemoWeekWipe $wipe,
        private readonly RemoveGuestAttendanceHandler $guests,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @return array{report: ?string, guests: int, marks: int, practiceRemoved: bool}
     *
     * @throws AuthorizationException when the actor is not an Admin
     * @throws InvalidArgumentException when demo mode is off or the unit is not a section
     */
    public function handle(User $actor, int $sectionId, CarbonImmutable $week): array
    {
        if (! $this->scope->isAdmin($actor)) {
            throw new AuthorizationException('Only an Admin can wipe demo changes.');
        }

        $since = $this->demoMode->since();

        if ($since === null) {
            throw new InvalidArgumentException('Demo mode is off, so there is nothing to wipe.');
        }

        $section = $this->units->find($sectionId);

        if ($section?->type !== UnitType::Section) {
            throw new InvalidArgumentException('Only a section\'s week can be wiped.');
        }

        $week = WeekOf::start($week);
        $reopened = $this->wipe->reopen($sectionId, $week, $since);
        $guests = $this->wipe->guestsAddedSince($sectionId, $week, $since);

        foreach ($guests as $trooperId) {
            try {
                $this->guests->handle($actor, new RemoveGuestAttendance($sectionId, $week, $trooperId));
            } catch (GuestAttendanceRefusedException) {
                // Confirmed before the demo: the entry still goes with the practice's rows below, its make-up stays.
            }
        }

        $wiped = $this->wipe->wipePractice($sectionId, $week, $since);
        $result = ['report' => $reopened['report'], 'guests' => count($guests), ...$wiped];

        $this->audit->recordEvent($actor->id, 'demo-mode.week-wiped', $section, [
            'Week of '.strtoupper($week->format('dMy')).': everything made since demo mode went on at '.strtoupper($since->format('dMy Hi')).'Z was removed.',
            "Report {$this->reportWords($result['report'])}, {$result['guests']} guests removed, {$result['marks']} marks removed".($result['practiceRemoved'] ? ', the roll call removed.' : '.'),
        ]);

        return $result;
    }

    private function reportWords(?string $report): string
    {
        return match ($report) {
            'deleted' => 'deleted',
            'unsent' => 'back to a draft',
            default => 'untouched',
        };
    }
}
