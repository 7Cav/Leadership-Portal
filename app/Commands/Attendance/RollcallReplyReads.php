<?php

namespace App\Commands\Attendance;

use App\Authorization\ScopeResolver;
use App\Commands\Demo\DeleteDemoRecordHandler;
use App\Commands\Demo\DemoMode;
use App\Integration\Forum\ForumRequestException;
use App\Models\SectionPractice;
use App\Models\Unit;
use App\Models\User;
use App\Repositories\DemoRecordDeletes;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * The roll call's on-demand reply reading: "Read replies now" on a posted roll call reads that one thread right away
 * instead of waiting for the hourly run, for anyone who may write the section's roll call (AD-8). And, for Admins only,
 * the test signer ({@see RollcallTestSigner}): the Admin's own replies on that thread read as one trooper's on the roll
 * call, so the reader can be shown on a live thread by someone who is on no roll call. Setting and clearing the test
 * signer, and each read asked for, are audit entries on the week's practice (AD-16). The test signer needs demo mode
 * ({@see DemoMode}); with it off, none is offered, set or read.
 */
class RollcallReplyReads
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly SectionPracticeRepository $practices,
        private readonly TrooperRepository $troopers,
        private readonly ReadRollcallRepliesHandler $reader,
        private readonly RollcallTestSigner $testSigners,
        private readonly AuditEnvelope $audit,
        private readonly DemoMode $demoMode,
        private readonly DemoRecordDeletes $demoRecords,
    ) {}

    /**
     * @throws RollcallRepliesForbiddenException outside the actor's write scope
     * @throws UnreadableThreadException when the week is not posted with a thread link, or the thread cannot be read
     *                                   or the forum refuses it or does not answer
     * @throws RepliesReadBusyException|RollcallWeekLockedException
     */
    public function readNow(User $actor, int $sectionId, CarbonInterface $week, bool $auto = false): RollcallRepliesRead
    {
        $practice = $this->postedPractice($actor, $sectionId, $week);
        try {
            // Demo mode's repeated read is quiet: it leaves a trace only when it changed a signature.
            $read = $this->reader->readOne($practice, $actor->id, quiet: $auto && $this->demoMode->isOn());
        } catch (ForumRequestException $e) {
            report($e);

            throw UnreadableThreadException::forumFailed();
        }

        if (! $auto || $read->changed()) {
            $this->audit->recordEvent($actor->id, 'rollcall.replies.read', $practice, [$read->summary()]);
        }

        return $read;
    }

    /**
     * Set (or, with a null trooper, clear) the Admin's stand-in on this roll call.
     *
     * @throws RollcallRepliesForbiddenException when the actor is not an Admin
     * @throws UnreadableThreadException when the week is not posted with a thread link
     * @throws InvalidArgumentException when the actor has no forum account or the trooper is not on the roll call
     */
    public function setTestSigner(User $actor, int $sectionId, CarbonInterface $week, ?int $trooperId): ?TestSigner
    {
        if (! $this->scope->isAdmin($actor)) {
            throw RollcallRepliesForbiddenException::notAdmin();
        }

        if ($trooperId !== null && ! $this->demoMode->isOn()) {
            throw new InvalidArgumentException('Turn demo mode on in Settings > Demo data first.');
        }

        $practice = $this->postedPractice($actor, $sectionId, $week);

        if ($trooperId === null) {
            $this->testSigners->clear($practice->id);
            $this->audit->recordEvent($actor->id, 'rollcall.test-signer.cleared', $practice);

            return null;
        }

        if ($actor->forum_user_id === null) {
            throw new InvalidArgumentException('Your account has no forum id yet, so your replies cannot be matched.');
        }

        $section = $this->units->find($sectionId);
        $trooper = $section === null ? null : $this->troopers->onRollcall($section, $practice->week_start)->troopers->firstWhere('id', $trooperId);

        if ($trooper === null) {
            throw new InvalidArgumentException('Pick a trooper on this roll call.');
        }

        $signer = $this->testSigners->set($practice->id, $actor->id, (int) $actor->forum_user_id, $trooperId);
        $this->audit->recordEvent($actor->id, 'rollcall.test-signer.set', $practice, [
            "Replies by {$actor->username} are read as {$trooper->display_name}'s until ".strtoupper($signer->until->format('dMy Hi')).'Z.',
        ]);

        return $signer;
    }

    /**
     * What the roll call page shows: whether the viewer may ask for a read, and, for an Admin (not previewing someone
     * else), the test signer set on the week.
     *
     * In demo mode an Admin also gets `canFakeServer` and `demoDeletes`: which of the week's records have a delete button
     * ({@see DeleteDemoRecordHandler}), shown only where there is one to delete.
     *
     * @return array{canRead: bool, autoRead: bool, canTestSign: bool, canFakeServer: bool, demoDeletes: ?array{rollcall: bool, report: bool, serverRead: bool}, testSigner: ?array{trooperId: int, until: string, mine: bool}}
     */
    public function props(User $viewer, Unit $section, ?SectionPractice $practice, ?CarbonInterface $week = null): array
    {
        $demo = $this->demoMode->isOn();
        $admin = $demo && $this->scope->actsAsAdmin($viewer);
        $signer = $admin && $practice !== null ? $this->testSigners->for($practice->id) : null;
        $canRead = $this->scope->writeScope($viewer)->contains($section->id);

        return [
            'canRead' => $canRead,
            // Demo mode: the page reads the thread by itself every few seconds.
            'autoRead' => $demo && $canRead,
            'canTestSign' => $admin && $viewer->forum_user_id !== null,
            // Demo mode: "Make up a server read" and the delete buttons.
            'canFakeServer' => $admin,
            'demoDeletes' => ! $admin ? null : [
                'rollcall' => $practice !== null,
                'report' => $week !== null && $this->demoRecords->report($section->id, WeekOf::start($week)) !== null,
                'serverRead' => $practice?->capture_source === 'demo',
            ],
            'testSigner' => $signer === null ? null : [
                'trooperId' => $signer->trooperId,
                'until' => $signer->until->toIso8601String(),
                'mine' => $signer->userId === $viewer->id,
            ],
        ];
    }

    /** @throws RollcallRepliesForbiddenException|UnreadableThreadException */
    private function postedPractice(User $actor, int $sectionId, CarbonInterface $week): SectionPractice
    {
        if (! $this->scope->writeScope($actor)->contains($sectionId)) {
            throw RollcallRepliesForbiddenException::outsideScope();
        }

        $practice = $this->practices->find($sectionId, WeekOf::start(CarbonImmutable::instance($week)));

        if ($practice === null || $practice->rollcall_posted_at === null || blank($practice->rollcall_thread_url)) {
            throw UnreadableThreadException::noThread();
        }

        return $practice;
    }
}
