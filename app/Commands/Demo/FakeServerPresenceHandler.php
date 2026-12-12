<?php

namespace App\Commands\Demo;

use App\Authorization\ScopeResolver;
use App\Commands\Capture\CaptureResult;
use App\Commands\Capture\CaptureSectionPractice;
use App\Commands\Capture\CaptureSectionPracticeHandler;
use App\Commands\Capture\PracticeTelemetry;
use App\Commands\Practices\PracticeSchedule;
use App\Integration\Crcon\Data\CrconPlayer;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\DemoPresenceLookup;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use App\Repositories\WeeklyReportRepository;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * Demo mode's made-up server read: an Admin lists who was "seen" at a section's practice and for how many minutes
 * ("Alpha.A 60, Staff.S 45"), and the capture runs on that list instead of the game server, at once. Everything after
 * the read is the real thing: matching by game identity, the marks, the automatic make-ups for troopers of other
 * sections, staff seen there, and what the staff report's server check reads. Only while demo mode is on, only for a
 * week whose report is not sent, and every named trooper needs an identity on the section's game, as a real read
 * would. Audited as `demo-mode.server-faked` on the practice; "Delete the made-up server read" ({@see DeleteDemoRecordHandler}) takes it back.
 */
class FakeServerPresenceHandler
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly DemoMode $demoMode,
        private readonly UnitRepository $units,
        private readonly SectionPracticeRepository $practices,
        private readonly WeeklyReportRepository $reports,
        private readonly PracticeTelemetry $telemetry,
        private readonly PracticeSchedule $schedule,
        private readonly DemoPresenceLookup $lookup,
        private readonly DemoPresence $presence,
        private readonly CaptureSectionPracticeHandler $capture,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws AuthorizationException when the actor is not an Admin
     * @throws InvalidArgumentException when demo mode is off, the week cannot be captured, or the list cannot be read
     */
    public function handle(User $actor, int $sectionId, CarbonImmutable $week, string $list): CaptureResult
    {
        if (! $this->scope->isAdmin($actor)) {
            throw new AuthorizationException('Only an Admin can make up a server read.');
        }

        if (! $this->demoMode->isOn()) {
            throw new InvalidArgumentException('Turn demo mode on in Settings > Demo data first.');
        }

        if ($this->units->find($sectionId)?->type !== UnitType::Section) {
            throw new InvalidArgumentException('Only a section\'s practice can be read.');
        }

        $week = WeekOf::start($week);

        if ($this->reports->isSentFor($sectionId, $week)) {
            throw new InvalidArgumentException('This week\'s report is sent, so its practice cannot be read again.');
        }

        $game = $this->telemetry->gameOf($sectionId) ?? throw new InvalidArgumentException('This section plays no game, so there is no server to read.');
        $entries = self::parse($list);
        $found = $this->lookup->find(array_keys($entries), $game->id);
        $players = [];
        $problems = [];

        foreach ($entries as $username => $minutes) {
            $trooper = $found[mb_strtolower($username)] ?? null;

            if ($trooper === null) {
                $problems[] = "{$username} is not on the roster";
            } elseif ($trooper['platformId'] === null) {
                $problems[] = "{$trooper['name']} has no {$game->name} identity";
            } else {
                $players[] = new CrconPlayer($trooper['name'], $trooper['platformId'], minutes: $minutes);
            }
        }

        if ($problems !== []) {
            throw new InvalidArgumentException(implode('; ', $problems).'.');
        }

        $practice = $this->practices->findOrCreate($sectionId, $week);
        $window = $this->schedule->windowFor($sectionId, $week, $practice);
        $now = CarbonImmutable::now('UTC');
        $end = $week->addWeek();

        $this->presence->put($practice->id, $players);
        $this->audit->recordEvent($actor->id, 'demo-mode.server-faked', $practice, [
            'Made-up server read: '.implode(', ', array_map(fn (CrconPlayer $p) => "{$p->playerName} {$p->minutes} min", $players)).'.',
        ]);

        return $this->capture->handle(new CaptureSectionPractice(
            $practice->id,
            $game->id,
            ($window?->start ?? $week)->toDateTimeImmutable(),
            ($window?->end ?? ($now->lessThan($end) ? $now : $end))->toDateTimeImmutable(),
            $actor->id,
        ));
    }

    /**
     * "Alpha.A 60, Staff.S 45" (commas or new lines between people) as username => minutes.
     *
     * @return array<string, int>
     */
    public static function parse(string $list): array
    {
        $entries = [];

        foreach (preg_split('/[,\n]+/', $list) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (! preg_match('/^(\S+)\s+(\d{1,3})(?:\s*min(?:utes)?)?$/i', $line, $m)) {
                throw new InvalidArgumentException("Write each person as a username and minutes, like \"Alpha.A 60\": \"{$line}\" is not.");
            }

            $entries[$m[1]] = (int) $m[2];
        }

        if ($entries === []) {
            throw new InvalidArgumentException('Name at least one trooper and their minutes.');
        }

        return $entries;
    }
}
