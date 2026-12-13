<?php

use App\Kpi\FirstWeek;
use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Models\Trooper;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../StaffPractices/fixture.php';

// The first week the portal was in use (13DEC26): nothing before it is due, owed or called missed, so a fresh install
// does not open with every unit and staff member owing the week before go-live.

beforeEach(function () {
    everyPracticeHeld();
    $this->tree = staffPracticeTree();
    $this->platoon = $this->tree['units']['platoon'];
    $this->pl = Trooper::query()->where('cav_id', $this->tree['users']['pl']->cav_id)->sole();
    // Go-live Saturday: 03OCT26 has just ended and its reports fall due at 2359Z today.
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-10 12:00:00', 'UTC'));
});

function freshFirstWeek(): FirstWeek
{
    app()->forgetScopedInstances();

    return app(FirstWeek::class);
}

it('takes the week of the configured date', function () {
    config(['portal.first_week' => '2026-10-13']);

    expect(freshFirstWeek()->start()?->toDateString())->toBe('2026-10-10');
    expect(freshFirstWeek()->isBefore(CarbonImmutable::parse('2026-10-03', 'UTC')))->toBeTrue();
    expect(freshFirstWeek()->isBefore(CarbonImmutable::parse('2026-10-10', 'UTC')))->toBeFalse();
    expect(freshFirstWeek()->clamp(CarbonImmutable::parse('2026-10-03', 'UTC'))->toDateString())->toBe('2026-10-10');
});

it('falls back to the week of the first roster sync that wrote troopers, and to nothing before one', function () {
    config(['portal.first_week' => '']);

    expect(freshFirstWeek()->start())->toBeNull();
    expect(freshFirstWeek()->isBefore(CarbonImmutable::parse('2000-01-01', 'UTC')))->toBeFalse();

    SyncRun::factory()->create(['source' => SyncRun::SOURCE_ROSTER, 'status' => SyncRunStatus::Failure, 'started_at' => '2026-09-01 10:00:00']);
    SyncRun::factory()->create(['source' => SyncRun::SOURCE_LOA, 'started_at' => '2026-09-02 10:00:00']);
    expect(freshFirstWeek()->start())->toBeNull();

    SyncRun::factory()->create(['source' => SyncRun::SOURCE_ROSTER, 'status' => SyncRunStatus::Partial, 'started_at' => '2026-10-10 09:00:00']);
    SyncRun::factory()->create(['source' => SyncRun::SOURCE_ROSTER, 'started_at' => '2026-10-11 09:00:00']);
    expect(freshFirstWeek()->start()?->toDateString())->toBe('2026-10-10');
});

it('owes nothing in the shell banner for a week before the portal was in use', function () {
    config(['portal.first_week' => '2026-10-10']);

    $this->actingAs($this->tree['users']['pl'])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page->where('reportsDue', null));
});

it('still owes the week before when it was in use', function () {
    config(['portal.first_week' => '2026-10-03']);

    $this->actingAs($this->tree['users']['pl'])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reportsDue.due', '2026-10-10T23:59:00+00:00'));
});

it('reads a week before the portal was in use as not due on the staff reports overview, with nobody owing it', function () {
    config(['portal.first_week' => '2026-10-10']);
    $co = $this->tree['users']['co'];

    $this->actingAs($co)->get('/staff-reports?week=2026-10-03')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('week.ended', true)
        ->where('own.status', 'before')
        ->where('groups.0.rows', fn ($rows) => collect($rows)->firstWhere('trooperId', $this->pl->id)['status'] === 'before'));

    $this->actingAs($co)->get('/staff-reports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('week.date', '2026-10-10')
        ->where('owed', null)
        ->where('own.owesPrevious', false)
        ->where('groups.0.rows', fn ($rows) => collect($rows)->every(fn ($row) => $row['owesPrevious'] === false)));
});

it('marks a week before the portal was in use as not due on the unit report and the staff report, and owes neither', function () {
    config(['portal.first_week' => '2026-10-10']);
    $pl = $this->tree['users']['pl'];

    $this->actingAs($pl)->get(route('reports.show', ['unit' => $this->platoon->id, 'week' => '2026-10-03']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('week.notDue', true));
    $this->actingAs($pl)->get(route('reports.show', ['unit' => $this->platoon->id, 'week' => '2026-10-10']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('week.notDue', false)->where('week.owed', null));

    $this->actingAs($pl)->get(route('staff-report.show', ['trooper' => $this->pl->id, 'week' => '2026-10-03']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('week.notDue', true));
    $this->actingAs($pl)->get(route('staff-report.show', ['trooper' => $this->pl->id, 'week' => '2026-10-10']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('week.notDue', false)->where('week.owed', null));
});

it('opens the report roll-up on the first week instead of the week before it', function () {
    config(['portal.first_week' => '2026-10-10']);

    $this->actingAs($this->tree['users']['admin'])->get('/reports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('week.start', '2026-10-10T00:00:00+00:00')
        ->where('week.isCurrent', true));
});
