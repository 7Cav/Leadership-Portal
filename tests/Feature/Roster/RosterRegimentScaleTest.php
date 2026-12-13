<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

// The roster, Home and Reports at regiment scope (13DEC26): the work is a fixed handful of queries whatever the size
// of the regiment, so another battalion adds rows, not queries.

function scaleBattalion(Unit $regiment, int $n): void
{
    $units = app(UnitRepository::class);
    $week = CarbonImmutable::parse('2026-10-03', 'UTC');
    $bn = $units->create(UnitType::Battalion, "Battalion {$n}", "{$n}-7", $regiment->id);
    $co = $units->create(UnitType::Company, 'Alpha Company', "A/{$n}-7", $bn->id);
    $pl = $units->create(UnitType::Platoon, '1st Platoon', "1/A/{$n}-7", $co->id);

    foreach (range(1, 2) as $s) {
        $section = $units->create(UnitType::Section, "{$s} Section", "{$s}/1/A/{$n}-7", $pl->id);
        $troopers = Trooper::factory()->count(4)->create(['primary_section_id' => $section->id]);
        foreach (range(0, 3) as $back) {
            $practice = app(SectionPracticeRepository::class)->findOrCreate($section->id, $week->subWeeks($back));
            foreach ($troopers as $trooper) {
                app(AttendanceRepository::class)->markPractice($practice, $trooper->id, AttendanceStatus::Present, AttendanceSource::Manual);
            }
        }
    }
}

function scaleQueries(User $admin, string $url): int
{
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Requested-With' => 'XMLHttpRequest'];
    test()->actingAs($admin)->get($url, $headers)->assertOk();
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->actingAs($admin)->get($url, $headers)->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('reads the regiment in as many queries with three battalions as with one', function (string $page) {
    $this->travelTo(CarbonImmutable::parse('2026-10-08 12:00:00', 'UTC'));
    $regiment = app(UnitRepository::class)->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    scaleBattalion($regiment, 1);
    $admin = User::factory()->admin()->create();
    $url = $page === 'roster' ? "/roster/{$regiment->id}" : "/{$page}";

    $one = scaleQueries($admin, $url);
    scaleBattalion($regiment, 2);
    scaleBattalion($regiment, 3);

    expect(scaleQueries($admin, $url))->toBe($one);
})->with(['roster', 'home', 'reports']);
