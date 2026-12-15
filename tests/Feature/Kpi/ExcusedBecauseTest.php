<?php

use App\Commands\Attendance\CountExcusedWeek;
use App\Commands\Attendance\CountExcusedWeekForbiddenException;
use App\Commands\Attendance\CountExcusedWeekHandler;
use App\Commands\Attendance\InvalidAttendanceMarkException;
use App\Commands\Attendance\RollcallWeekLockedException;
use App\Kpi\AutoExcused;
use App\Kpi\KpiService;
use App\Kpi\Ratio;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\AuditLogEntry;
use App\Models\ExcusedWeekOverride;
use App\Models\RollcallSignature;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Repositories\AttendanceRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\ResultRows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// "Excused because" (13DEC26): an automatic Excused names its reason, and a leader may count the week like any other
// ("Count this week") or excuse it again. The stored choice is read by `AutoExcused` itself, so every reader follows.
// The running week is 03OCT26 (Thursday 08OCT26 now); "weeks back" 3..0 are 12SEP26, 19SEP26, 26SEP26 and 03OCT26.

function ebWeek(int $back = 0): CarbonImmutable
{
    return CarbonImmutable::parse('2026-10-03 00:00:00', 'UTC')->subWeeks($back);
}

function ebTrooper(Unit $section, array $attributes = []): Trooper
{
    $trooper = Trooper::factory()->create(['tis' => '2015-03-01', ...$attributes]);
    $trooper->forceFill(['primary_section_id' => $section->id])->save();

    return $trooper;
}

function ebCount(User $actor, Unit $section, Trooper $trooper, int $back = 0, bool $count = true): ?ExcusedWeekOverride
{
    return app(CountExcusedWeekHandler::class)->handle($actor, new CountExcusedWeek($section->id, $trooper->id, ebWeek($back), $count));
}

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', null, null);
    $battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $regiment->id);
    $company = $units->create(UnitType::Company, 'Alpha', 'A/1-7', $battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $company->id);
    $this->a = $units->create(UnitType::Section, 'Section A', '1/1/A/1-7', $this->platoon->id);
    $this->b = $units->create(UnitType::Section, 'Section B', '2/1/A/1-7', $this->platoon->id);
    $this->leaderB = User::factory()->commanding($this->b)->create(['username' => 'Vasquez.R']);

    // A member of B who attends every week, so B's practices are held.
    $this->stayer = ebTrooper($this->b);
    practiceOver($this->b);
    foreach (range(0, 3) as $back) {
        $practice = app(SectionPracticeRepository::class)->findOrCreate($this->b->id, ebWeek($back));
        app(AttendanceRepository::class)->markPractice($practice, $this->stayer->id, AttendanceStatus::Present, AttendanceSource::Manual);
        app(AttendanceRepository::class)->signRollcall($practice, $this->stayer->id, RollcallSignature::WillAttend);
    }

    $this->recruit = ebTrooper($this->b, ['tis' => ebWeek()->addDays(2)->toDateString()]);
});

afterEach(fn () => Carbon::setTestNow());

describe('AutoExcused with a counted week', function () {
    it('names the reason and the day, counted or not', function () {
        expect(app(AutoExcused::class)->detailsFor([$this->recruit->id, $this->stayer->id], ebWeek()))->toBe([
            $this->recruit->id => ['reason' => AutoExcused::RECRUIT, 'on' => '2026-10-05', 'counted' => false, 'countedBy' => null],
        ]);

        ebCount($this->leaderB, $this->b, $this->recruit);

        expect(app(AutoExcused::class)->detailsFor([$this->recruit->id], ebWeek()))->toBe([
            $this->recruit->id => ['reason' => AutoExcused::RECRUIT, 'on' => '2026-10-05', 'counted' => true, 'countedBy' => 'Vasquez.R'],
        ]);
    });

    it('leaves a counted week out of the excused weeks, and the KPIs count it like any other week', function () {
        $kpi = fn () => app(KpiService::class)->trooperAttendance($this->b, ebWeek())[$this->recruit->id];

        expect($kpi()->rollcall)->toEqual(new Ratio(0, 3));

        ebCount($this->leaderB, $this->b, $this->recruit);

        expect(app(AutoExcused::class)->forTroopers([$this->recruit->id], ebWeek()))->toBe([])
            ->and(app(AutoExcused::class)->forTroopersOverWeeks([$this->recruit->id], ebWeek(3), 4))->toBe([])
            ->and($kpi()->rollcall)->toEqual(new Ratio(0, 4))
            ->and($kpi()->practice)->toEqual(new Ratio(0, 4));
    });

    it('counts only the week counted: a transfer\'s other first week stays excused', function () {
        $sync = app(TrooperRepository::class);
        $mover = ebTrooper($this->b);
        $this->travelTo(ebWeek(2)->addDays(1));
        $sync->updatePrimarySections([$mover->cav_id => $this->a->id]);
        $this->travelTo(ebWeek(1)->addDays(1));
        $sync->updatePrimarySections([$mover->cav_id => $this->b->id]);
        $this->travelTo(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));

        ebCount($this->leaderB, $this->b, $mover, 1);

        expect(app(AutoExcused::class)->forTroopersOverWeeks([$mover->id], ebWeek(3), 4))->toBe([$mover->id => [ebWeek(2)->toDateString() => AutoExcused::TRANSFER]]);
    });

    it('reads the counted weeks in one more query per call, whatever the number of troopers', function () {
        $more = collect(range(1, 5))->map(fn () => ebTrooper($this->b, ['tis' => ebWeek()->addDays(1)->toDateString()]));
        ebCount($this->leaderB, $this->b, $this->recruit);

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(AutoExcused::class)->forTroopersOverWeeks([$this->recruit->id, ...$more->pluck('id')->all()], ebWeek(3), 4);
        $withExcused = count(DB::getQueryLog());
        DB::flushQueryLog();
        app(AutoExcused::class)->forTroopersOverWeeks([$this->stayer->id], ebWeek(3), 4);
        $withoutExcused = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($withExcused)->toBe($withoutExcused + 1);
    });

    it('lets the forum post and the result image show the normal mark for a counted week', function () {
        $row = fn () => ['rollcall' => 'unsigned', 'status' => null, 'excused' => app(AutoExcused::class)->forTroopers([$this->recruit->id], ebWeek())[$this->recruit->id] ?? null];

        expect(ResultRows::marks($row()))->toBe(['rc' => 'EX', 'sp' => 'EX']);

        ebCount($this->leaderB, $this->b, $this->recruit);

        expect(ResultRows::marks($row()))->toBe(['rc' => '-', 'sp' => '-']);
    });
});

describe('CountExcusedWeekHandler', function () {
    it('counts the week and logs it, then excuses it again and logs that', function () {
        $override = ebCount($this->leaderB, $this->b, $this->recruit);

        expect($override->trooper_id)->toBe($this->recruit->id)
            ->and($override->week_start->toDateString())->toBe('2026-10-03')
            ->and($override->section_id)->toBe($this->b->id)
            ->and($override->created_by)->toBe($this->leaderB->id);

        $entry = AuditLogEntry::query()->where('action', CountExcusedWeekHandler::COUNTED)->sole();
        expect($entry->actor_id)->toBe($this->leaderB->id)
            ->and($entry->target_type)->toBe('ExcusedWeekOverride');

        expect(ebCount($this->leaderB, $this->b, $this->recruit, count: false))->toBeNull()
            ->and(ExcusedWeekOverride::query()->count())->toBe(0)
            ->and(AuditLogEntry::query()->where('action', CountExcusedWeekHandler::EXCUSED)->count())->toBe(1)
            ->and(app(AutoExcused::class)->forTroopers([$this->recruit->id], ebWeek()))->toBe([$this->recruit->id => AutoExcused::RECRUIT]);
    });

    it('is idempotent: counting twice, or excusing a week not counted, writes and logs nothing more', function () {
        ebCount($this->leaderB, $this->b, $this->recruit, count: false);
        ebCount($this->leaderB, $this->b, $this->recruit);
        $again = ebCount($this->leaderB, $this->b, $this->recruit);

        expect($again)->not->toBeNull()
            ->and(ExcusedWeekOverride::query()->count())->toBe(1)
            ->and(AuditLogEntry::query()->where('action', CountExcusedWeekHandler::COUNTED)->count())->toBe(1)
            ->and(AuditLogEntry::query()->where('action', CountExcusedWeekHandler::EXCUSED)->count())->toBe(0);
    });

    it('lets the section\'s leaders and anyone above count, and nobody outside the section\'s write scope', function () {
        $platoonLeader = User::factory()->commanding($this->platoon)->create();
        $leaderA = User::factory()->commanding($this->a)->create();

        expect(ebCount($platoonLeader, $this->b, $this->recruit))->not->toBeNull();
        ebCount($platoonLeader, $this->b, $this->recruit, count: false);

        expect(fn () => ebCount($leaderA, $this->b, $this->recruit))->toThrow(CountExcusedWeekForbiddenException::class)
            ->and(fn () => ebCount(User::factory()->serving()->create(), $this->b, $this->recruit))->toThrow(CountExcusedWeekForbiddenException::class)
            ->and(ExcusedWeekOverride::query()->count())->toBe(0);
    });

    it('refuses a week whose report was sent, either way, and writes nothing', function () {
        ebCount($this->leaderB, $this->b, $this->recruit);
        WeeklyReport::factory()->sent()->create(['unit_id' => $this->b->id, 'week_start' => '2026-10-03']);

        expect(fn () => ebCount($this->leaderB, $this->b, $this->recruit, count: false))->toThrow(RollcallWeekLockedException::class)
            ->and(ExcusedWeekOverride::query()->count())->toBe(1)
            ->and(AuditLogEntry::query()->where('action', CountExcusedWeekHandler::EXCUSED)->count())->toBe(0);
    });

    it('refuses a week the portal does not excuse, a trooper not on the roll call, and a unit that is not a section', function () {
        $elsewhere = ebTrooper($this->a, ['tis' => ebWeek()->addDays(2)->toDateString()]);
        $admin = User::factory()->admin()->create();

        expect(fn () => ebCount($this->leaderB, $this->b, $this->stayer))->toThrow(InvalidAttendanceMarkException::class)
            ->and(fn () => ebCount($this->leaderB, $this->b, $elsewhere))->toThrow(InvalidAttendanceMarkException::class)
            ->and(fn () => app(CountExcusedWeekHandler::class)->handle($admin, new CountExcusedWeek($this->platoon->id, $this->recruit->id, ebWeek())))->toThrow(InvalidAttendanceMarkException::class)
            ->and(ExcusedWeekOverride::query()->count())->toBe(0);
    });
});

describe('the roll call and the roster', function () {
    it('sends the reason with its day, and after a count the week reads counted, on the roll call and the roster', function () {
        $this->actingAs($this->leaderB)->get("/rollcall/{$this->b->id}?week=2026-10-03")->assertOk()
            ->assertInertia(fn ($page) => $page->where('troopers', fn ($rows) => collect($rows)->firstWhere('id', $this->recruit->id)['excused'] === 'recruit'
                && collect($rows)->firstWhere('id', $this->recruit->id)['autoExcused'] === ['reason' => 'recruit', 'on' => '2026-10-05', 'counted' => false, 'countedBy' => null]
                && collect($rows)->firstWhere('id', $this->stayer->id)['autoExcused'] === null));

        $this->actingAs($this->leaderB)->postJson("/rollcall/{$this->b->id}/excused", ['week' => '2026-10-03', 'trooper_id' => $this->recruit->id, 'count' => true])
            ->assertOk()
            ->assertExactJson(['excused' => null, 'autoExcused' => ['reason' => 'recruit', 'on' => '2026-10-05', 'counted' => true, 'countedBy' => 'Vasquez.R']]);

        $this->actingAs($this->leaderB)->get("/rollcall/{$this->b->id}?week=2026-10-03")->assertOk()
            ->assertInertia(fn ($page) => $page->where('troopers', fn ($rows) => collect($rows)->firstWhere('id', $this->recruit->id)['excused'] === null
                && collect($rows)->firstWhere('id', $this->recruit->id)['autoExcused']['counted'] === true));

        $roster = collect($this->actingAs($this->leaderB)->get("/roster/{$this->b->id}")->viewData('page')['props']['troopers'] ?? [])->firstWhere('id', $this->recruit->id);
        expect((array) $roster['excusedWeeks'])->toBe([])
            ->and((array) $roster['autoExcused'])->toBe(['2026-10-03' => ['reason' => 'recruit', 'on' => '2026-10-05', 'counted' => true, 'countedBy' => 'Vasquez.R']]);

        $this->actingAs($this->leaderB)->postJson("/rollcall/{$this->b->id}/excused", ['week' => '2026-10-03', 'trooper_id' => $this->recruit->id, 'count' => false])
            ->assertOk()->assertJsonPath('excused', 'recruit')->assertJsonPath('autoExcused.counted', false);
    });

    it('answers a sent week as locked, another section as forbidden, and refuses while viewing as someone', function () {
        $admin = User::factory()->admin()->create();
        $this->actingAs(User::factory()->commanding($this->a)->create())->postJson("/rollcall/{$this->b->id}/excused", ['week' => '2026-10-03', 'trooper_id' => $this->recruit->id, 'count' => true])
            ->assertForbidden();

        $this->actingAs($admin)->post('/view-as', ['kind' => 'user', 'id' => $this->leaderB->id]);
        $this->actingAs($admin)->postJson("/rollcall/{$this->b->id}/excused", ['week' => '2026-10-03', 'trooper_id' => $this->recruit->id, 'count' => true])
            ->assertForbidden();
        $this->actingAs($admin)->delete('/view-as');

        WeeklyReport::factory()->sent()->create(['unit_id' => $this->b->id, 'week_start' => '2026-10-03']);
        $this->actingAs($this->leaderB)->postJson("/rollcall/{$this->b->id}/excused", ['week' => '2026-10-03', 'trooper_id' => $this->recruit->id, 'count' => true])
            ->assertStatus(409)->assertJson(['locked' => true]);

        expect(ExcusedWeekOverride::query()->count())->toBe(0);
    });
});
