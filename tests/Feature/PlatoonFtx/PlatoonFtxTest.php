<?php

use App\Commands\Attendance\AttendanceMark;
use App\Commands\Attendance\MakeupBasis;
use App\Commands\Attendance\MakeupSources;
use App\Commands\Attendance\MarkAttendance;
use App\Commands\Attendance\MarkAttendanceHandler;
use App\Commands\Capture\CaptureEvent;
use App\Commands\Capture\CaptureEventHandler;
use App\Commands\Capture\CaptureEventsDue;
use App\Commands\Capture\CapturePracticesDue;
use App\Commands\Capture\CaptureSectionPracticeHandler;
use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSource;
use App\Commands\Capture\CaptureSources;
use App\Commands\PlatoonFtxes\DeletePlatoonFtxHandler;
use App\Commands\PlatoonFtxes\InvalidPlatoonFtxException;
use App\Commands\PlatoonFtxes\PlatoonFtxForbiddenException;
use App\Commands\PlatoonFtxes\SavePlatoonFtx;
use App\Commands\PlatoonFtxes\SavePlatoonFtxHandler;
use App\Commands\Practices\ChangePracticeWeek;
use App\Commands\Practices\InvalidPracticeSlotException;
use App\Commands\Practices\PracticeSchedule;
use App\Integration\Crcon\Data\CrconPlayer;
use App\Integration\Crcon\Data\CrconPresence;
use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\AuditLogEntry;
use App\Models\Game;
use App\Models\MakeupCheck;
use App\Models\MakeupKind;
use App\Models\PlatoonFtx;
use App\Models\SectionPractice;
use App\Models\SectionPracticeSlot;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Repositories\UnitRepository;
use App\Rollcall\MakeupEvidence;
use App\Rollcall\RollcallRoster;
use Carbon\CarbonImmutable;

// 13DEC26: a platoon FTX is scheduled in the portal by its PL or PSG (it is never on the 7Cav calendar), read from the
// game servers over its whole length, and may stand in for some of the platoon's section practices that Cav week.

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 12:00:00', 'UTC'));
    $this->week = CarbonImmutable::parse('2026-11-14 00:00:00', 'UTC');

    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $regiment->id);
    $company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $company->id);
    $this->other = $units->create(UnitType::Platoon, '2nd Platoon', '2/A/1-7', $company->id);
    $this->first = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $this->platoon->id);
    $this->second = $units->create(UnitType::Section, '2nd Section', '2/1/A/1-7', $this->platoon->id);
    $this->outside = $units->create(UnitType::Section, '1st Section', '1/2/A/1-7', $this->other->id);

    $this->squad = Game::factory()->create(['name' => 'Squad', 'abbreviation' => 'SQ', 'interface' => 'crcon']);
    $units->setGame($battalion, $this->squad->id);

    // Every section practises Wednesday 0200Z.
    foreach ([$this->first, $this->second, $this->outside] as $section) {
        SectionPracticeSlot::query()->create(['section_id' => $section->id, 'weekday' => 3, 'start_minute' => 120]);
    }

    $this->pl = User::factory()->commanding($this->platoon)->create();
    $this->sl = User::factory()->commanding($this->first)->create();
    $this->outsideSl = User::factory()->commanding($this->outside)->create();

    $this->a = Trooper::factory()->create(['primary_section_id' => $this->first->id]);
    $this->b = Trooper::factory()->create(['primary_section_id' => $this->second->id]);
    $this->c = Trooper::factory()->create(['primary_section_id' => $this->outside->id]);
    foreach (['a' => 'AAA', 'b' => 'BBB', 'c' => 'CCC'] as $who => $id) {
        TrooperGameIdentity::factory()->create(['trooper_id' => $this->{$who}->id, 'game_id' => $this->squad->id, 'platform_id' => $id]);
    }

    $this->reads = [];
    $this->players = [new CrconPlayer('A', 'AAA', minutes: 100), new CrconPlayer('B', 'BBB', minutes: 90), new CrconPlayer('C', 'CCC', minutes: 110)];
    $server = fn (int $id, string $label) => new CaptureServer($id, $label, [new CaptureSource('crcon', "crcon:{$id}", function (DateTimeImmutable $start, DateTimeImmutable $end) use ($label) {
        $this->reads[] = [$label, $start->format('Y-m-d H:i'), $end->format('Y-m-d H:i')];

        return new CrconPresence($label === 'Training' ? $this->players : [], $start, $end, $end);
    })]);
    app()->instance(CaptureSources::class, new CaptureSources(
        [],
        fn (Game $game) => $game->id === $this->squad->id ? [$server(1, 'Training')] : [],
        null,
        fn (Game $game) => $game->id === $this->squad->id ? [$server(2, 'Public')] : [],
    ));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function ftxSave(object $test, array $replaces = [], ?int $id = null, ?User $as = null, string $start = '2026-11-15 19:00', string $end = '2026-11-15 21:30'): PlatoonFtx
{
    return app(SavePlatoonFtxHandler::class)->handle($as ?? $test->pl, new SavePlatoonFtx(
        $test->platoon->id, $id, 'Night raid', CarbonImmutable::parse($start, 'UTC'), CarbonImmutable::parse($end, 'UTC'), 'https://7cav.us/threads/1/', $replaces,
    ));
}

it('lets the PL schedule an FTX that stands in for the ticked sections\' practice that week', function () {
    $ftx = ftxSave($this, [$this->first->id]);
    $schedule = app(PracticeSchedule::class);
    $window = $schedule->scheduledWindow($this->first->id, $this->week);

    expect($ftx->game_id)->toBe($this->squad->id)
        ->and($window->start->toIso8601ZuluString())->toBe('2026-11-15T19:00:00Z')
        ->and($window->end->toIso8601ZuluString())->toBe('2026-11-15T21:30:00Z')
        // The unticked section keeps its Wednesday slot.
        ->and($schedule->scheduledWindow($this->second->id, $this->week)->start->toIso8601ZuluString())->toBe('2026-11-18T02:00:00Z')
        ->and($schedule->props($this->first->id, $this->week, null)['week']['ftx'])->toMatchArray(['id' => $ftx->id, 'title' => 'Night raid'])
        ->and(AuditLogEntry::query()->where('action', SavePlatoonFtxHandler::SAVED)->count())->toBe(1);

    // Moving the ticks: 1st Section goes back to its slot, 2nd is replaced.
    ftxSave($this, [$this->second->id], $ftx->id);

    expect($schedule->scheduledWindow($this->first->id, $this->week)->start->toIso8601ZuluString())->toBe('2026-11-18T02:00:00Z')
        ->and($schedule->scheduledWindow($this->second->id, $this->week)->end->toIso8601ZuluString())->toBe('2026-11-15T21:30:00Z');
});

it('refuses a section leader, an FTX with no game, bad times and a section outside the platoon', function () {
    expect(fn () => ftxSave($this, as: $this->sl))->toThrow(PlatoonFtxForbiddenException::class)
        ->and(fn () => ftxSave($this, end: '2026-11-15 19:10'))->toThrow(InvalidPlatoonFtxException::class, 'at least 30 minutes')
        ->and(fn () => ftxSave($this, end: '2026-11-16 09:00'))->toThrow(InvalidPlatoonFtxException::class, 'at most 12 hours')
        ->and(fn () => ftxSave($this, [$this->outside->id]))->toThrow(InvalidPlatoonFtxException::class, 'own sections');

    WeeklyReport::factory()->sent()->create(['unit_id' => $this->first->id, 'week_start' => $this->week]);
    expect(fn () => ftxSave($this, [$this->first->id]))->toThrow(InvalidPlatoonFtxException::class, 'already sent');

    app(UnitRepository::class)->setGame(app(UnitRepository::class)->find($this->platoon->id)->parent()->first()->parent()->first(), null);
    expect(fn () => ftxSave($this))->toThrow(InvalidPlatoonFtxException::class, 'game');
});

it('keeps the week on the FTX: a one-off move is refused there', function () {
    ftxSave($this, [$this->first->id]);

    expect(fn () => app(ChangePracticeWeek::class)->handle($this->sl, $this->first->id, $this->week, null, true))
        ->toThrow(InvalidPracticeSlotException::class, 'platoon FTX');
});

it('reads a replaced practice over the whole FTX and marks the section present with the presence minimum', function () {
    ftxSave($this, [$this->first->id]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 22:00:00', 'UTC'));

    $due = collect(app(CapturePracticesDue::class)->at(CarbonImmutable::now())['due']);
    expect($due)->toHaveCount(1);

    $capture = $due->first()['capture'];
    expect($capture->windowStart->format('Y-m-d H:i'))->toBe('2026-11-15 19:00')
        ->and($capture->windowEnd->format('Y-m-d H:i'))->toBe('2026-11-15 21:30');

    app(CaptureSectionPracticeHandler::class)->handle($capture);
    $marks = Attendance::query()->get()->keyBy('trooper_id');

    expect($marks->get($this->a->id)->status)->toBe(AttendanceStatus::Present)
        // Others seen at it get no practice make-up from the practice's read: the FTX's own read decides.
        ->and($marks->has($this->b->id))->toBeFalse()
        ->and($marks->has($this->c->id))->toBeFalse();
});

it('gives the platoon\'s other troopers an FTX make-up, and shows anyone else seen there to their leader', function () {
    $ftx = ftxSave($this, [$this->first->id]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 22:00:00', 'UTC'));

    $due = collect(app(CaptureEventsDue::class)->at(CarbonImmutable::now())['due']);
    expect($due->pluck('event')->all())->toBe(['1/A/1-7: Night raid (Sun 15 Nov 1900Z)']);

    $result = app(CaptureEventHandler::class)->handle(CaptureEvent::forFtx($ftx->id, $this->squad->id));
    $marks = Attendance::query()->get()->keyBy('trooper_id');

    expect($result->captured)->toBeTrue()
        ->and($this->reads)->toBe([['Training', '2026-11-15 19:00', '2026-11-15 21:30'], ['Public', '2026-11-15 19:00', '2026-11-15 21:30']])
        // 2nd Section's practice was not replaced: B gets the make-up, naming the FTX.
        ->and($result->madeUp)->toBe(1)
        ->and($marks->get($this->b->id)->status)->toBe(AttendanceStatus::Makeup)
        ->and($marks->get($this->b->id)->source)->toBe(AttendanceSource::Auto)
        ->and($marks->get($this->b->id)->makeup_kind)->toBe(MakeupKind::Ftx)
        ->and($marks->get($this->b->id)->makeup_ftx_id)->toBe($ftx->id)
        // A's practice is the FTX itself; C is in another platoon.
        ->and($marks->has($this->a->id))->toBeFalse()
        ->and($marks->has($this->c->id))->toBeFalse();

    $source = app(MakeupEvidence::class)->forMark($marks->get($this->b->id), $this->week);
    expect($source['label'])->toBe('FTX: 1/A/1-7, Night raid')
        ->and($source['evidence'])->toBe(MakeupEvidence::SEEN)
        ->and($source['url'])->toBe('https://7cav.us/threads/1/');

    // C's leader sees the FTX and may accept it; A's own roll call does not hint its own FTX.
    $outside = collect(app(RollcallRoster::class)->forWeek($this->outside, $this->week)->troopers)->keyBy('id');
    $own = collect(app(RollcallRoster::class)->forWeek($this->first, $this->week)->troopers)->keyBy('id');
    expect($outside[$this->c->id]['classesSeen'])->toBe([['eventId' => "ftx:{$ftx->id}", 'kind' => 'ftx', 'name' => '1/A/1-7, Night raid', 'url' => 'https://7cav.us/threads/1/', 'minutes' => 110]])
        ->and($own[$this->a->id]['classesSeen'])->toBe([]);

    // Accepted by hand as a make-up standing for the FTX.
    $choices = app(MakeupSources::class)->choices($this->outside, $this->week);
    expect(collect($choices['events'])->firstWhere('id', "ftx:{$ftx->id}"))->toMatchArray(['ftxId' => $ftx->id, 'kind' => 'ftx']);

    app(MarkAttendanceHandler::class)->handle($this->outsideSl, new MarkAttendance($this->outside->id, $this->week->toDateTimeImmutable(), new AttendanceMark($this->c->id, AttendanceStatus::Makeup, makeup: MakeupBasis::fromInput(['kind' => 'ftx', 'ftx_id' => $ftx->id]))));
    $mark = Attendance::query()->where('trooper_id', $this->c->id)->sole();

    expect($mark->makeup_ftx_id)->toBe($ftx->id)
        ->and($mark->makeup_event_id)->toBeNull()
        ->and(MakeupCheck::query()->sole()->ftx_id)->toBe($ftx->id)
        ->and(app(MakeupEvidence::class)->forMark($mark, $this->week)['evidence'])->toBe(MakeupEvidence::SEEN);

    // Once read, the FTX can no longer change or be deleted.
    expect(fn () => ftxSave($this, [], $ftx->id))->toThrow(InvalidPlatoonFtxException::class, 'already read')
        ->and(fn () => app(DeletePlatoonFtxHandler::class)->handle($this->pl, $this->platoon->id, $ftx->id))->toThrow(InvalidPlatoonFtxException::class, 'already read');
});

it('refuses a hand-marked FTX make-up for an FTX of another game or week', function () {
    $ftx = ftxSave($this);

    expect(app(MakeupSources::class)->refusal($this->outside, $this->week->addWeek(), new MakeupBasis(MakeupKind::Ftx, ftxId: $ftx->id)))->toContain('Pick it again')
        ->and(app(MakeupSources::class)->refusal($this->outside, $this->week, new MakeupBasis(MakeupKind::Ftx, ftxId: $ftx->id)))->toBeNull();
});

it('puts the practices back on their slot when an FTX is deleted', function () {
    $ftx = ftxSave($this, [$this->first->id, $this->second->id]);

    app(DeletePlatoonFtxHandler::class)->handle($this->pl, $this->platoon->id, $ftx->id);

    expect(PlatoonFtx::query()->count())->toBe(0)
        ->and(SectionPractice::query()->whereNotNull('replaced_by_ftx_id')->count())->toBe(0)
        ->and(app(PracticeSchedule::class)->scheduledWindow($this->first->id, $this->week)->start->toIso8601ZuluString())->toBe('2026-11-18T02:00:00Z');
});

it('shows the platoon\'s FTXs on its training plan page and schedules one through it', function () {
    $this->actingAs($this->pl)
        ->post("/reports/{$this->platoon->id}/ftxes", [
            'title' => 'Night raid',
            'starts_at' => '2026-11-15T19:00:00Z',
            'ends_at' => '2026-11-15T21:00:00Z',
            'thread_url' => null,
            'replaces' => [$this->second->id],
        ])
        ->assertRedirect("/reports/{$this->platoon->id}/plans/2026-11");

    $this->actingAs($this->pl)->get("/reports/{$this->platoon->id}/plans/2026-11")
        ->assertInertia(fn ($page) => $page
            ->where('canScheduleFtx', true)
            ->where('ftxGame', 'Squad')
            ->where('ftxes.0.title', 'Night raid')
            ->where('ftxes.0.read.state', 'scheduled')
            ->where('ftxes.0.sections.1.replaced', true)
            ->has('ftxWeeks.2026-11-14', 2));

    // A section leader reads it, but schedules nothing.
    $this->actingAs($this->sl)->post("/reports/{$this->platoon->id}/ftxes", ['title' => 'X', 'starts_at' => '2026-11-15T19:00:00Z', 'ends_at' => '2026-11-15T21:00:00Z', 'replaces' => []])
        ->assertForbidden();

    $this->actingAs($this->pl)
        ->post("/reports/{$this->platoon->id}/ftxes", ['title' => 'Too short', 'starts_at' => '2026-11-15T19:00:00Z', 'ends_at' => '2026-11-15T19:10:00Z', 'replaces' => []])
        ->assertSessionHasErrors('ftx');
});

it('leaves a section with nobody placed in it out of the FTX ticks, unless the FTX already stands in for it', function () {
    $empty = app(UnitRepository::class)->create(UnitType::Section, '3rd Section', '3/1/A/1-7', $this->platoon->id);
    SectionPracticeSlot::query()->create(['section_id' => $empty->id, 'weekday' => 3, 'start_minute' => 120]);

    $this->actingAs($this->pl)->get("/reports/{$this->platoon->id}/plans/2026-11")
        ->assertInertia(fn ($page) => $page
            ->has('ftxWeeks.2026-11-14', 2)
            ->where('ftxWeeks.2026-11-14.0.id', $this->first->id)
            ->where('ftxWeeks.2026-11-14.1.id', $this->second->id));

    // Ticked while it still had troopers: it stays on that FTX, so the tick can be taken off.
    ftxSave($this, [$empty->id]);

    $this->actingAs($this->pl)->get("/reports/{$this->platoon->id}/plans/2026-11")
        ->assertInertia(fn ($page) => $page
            ->has('ftxes.0.sections', 3)
            ->where('ftxes.0.sections.2.id', $empty->id)
            ->where('ftxes.0.sections.2.replaced', true)
            ->has('ftxWeeks.2026-11-14', 2));
});
