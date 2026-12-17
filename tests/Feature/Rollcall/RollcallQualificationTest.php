<?php

use App\Integration\Cav\CavApi;
use App\Integration\Cav\CavRequestException;
use App\Models\Game;
use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Models\Trooper;
use App\Models\TrooperQualification;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperQualificationRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Sync\SyncQualificationsHandler;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

// `{{qualification}}`: the daily sync reads the skill badges off the full roster, and the roll call shows each trooper the
// highest one their MOS counts, earned in the game the section plays (the citation says which, else the service record
// of the same day).
//
//   3-7 (plays DCS World)
//     A/3-7 / 1/A/3-7 / 1/1/A/3-7   the section

const QS_COMBAT_URL = 'api.7cav.us/api/v1/roster/ROSTER_TYPE_COMBAT';
const QS_RESERVE_URL = 'api.7cav.us/api/v1/roster/ROSTER_TYPE_RESERVE';
const QS_ELOA_URL = 'api.7cav.us/api/v1/roster/ROSTER_TYPE_ELOA';

function qsAward(string $name, string $date, string $details = '', string $uid = ''): array
{
    return ['awardName' => $name, 'awardDetails' => $details, 'awardDate' => $date, 'awardImageUrl' => 'https://7cav.us/data/roster_awards/0/'.strtolower(str_replace(' ', '-', $name)).'.jpg', 'awardUid' => $uid];
}

function qsProfile(array $awards, array $records = []): array
{
    return ['user' => ['userId' => '9', 'username' => 'Doe.A'], 'mos' => '153A', 'awards' => $awards, 'records' => $records];
}

function qsRead(array $combat): void
{
    MockClient::global([
        QS_COMBAT_URL => MockResponse::make(['profiles' => $combat]),
        QS_RESERVE_URL => MockResponse::make(['profiles' => []]),
        QS_ELOA_URL => MockResponse::make(['profiles' => []]),
    ]);

    qsHandler()->handle();
}

function qsHandler(): SyncQualificationsHandler
{
    return new SyncQualificationsHandler(
        new CavApi(['base_url' => 'https://api.7cav.us', 'api_key' => 'cav7_test-key']),
        app(TrooperRepository::class),
        app(TrooperQualificationRepository::class),
        app(SyncRunRepository::class),
    );
}

function qsPage(int $sectionId): Assert
{
    $page = null;
    test()->actingAs(test()->leader)->get("/rollcall/{$sectionId}?week=2026-12-05")
        ->assertOk()
        ->assertInertia(function (Assert $inertia) use (&$page) {
            $page = $inertia;
        });

    return $page;
}

beforeEach(function () {
    MockClient::destroyGlobal();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09 12:00:00', 'UTC'));

    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $battalion = $units->create(UnitType::Battalion, '3rd Battalion', '3-7', $regiment->id);
    $company = $units->create(UnitType::Company, 'Alpha Company', 'A/3-7', $battalion->id);
    $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/3-7', $company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/3-7', $platoon->id);

    $units->setGame($battalion, Game::factory()->create(['name' => 'DCS World', 'abbreviation' => 'DCS'])->id);

    $this->leader = User::factory()->admin()->create();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    MockClient::destroyGlobal();
});

it('keeps only the badges, with the records of their day, and records the run', function () {
    $trooper = Trooper::factory()->create(['cav_id' => 11, 'mos' => '153A', 'primary_section_id' => $this->section->id]);

    qsRead(['11' => qsProfile(
        [qsAward('Army Aviator Badge', '2026-09-04', '', 'a1'), qsAward('Combat Infantry Badge 3rd Award', '2026-11-07')],
        [['recordDetails' => 'Passed DCS Ground School Evaluation', 'recordType' => 'RECORD_TYPE_GRADUATION', 'recordDate' => '2026-09-04']],
    )]);

    $row = TrooperQualification::query()->sole();
    expect($row->trooper_id)->toBe($trooper->id)
        ->and($row->award)->toBe('Army Aviator Badge')
        ->and($row->same_day_records)->toBe('Passed DCS Ground School Evaluation')
        ->and(SyncRun::query()->where('source', SyncRun::SOURCE_QUALIFICATIONS)->sole()->status)->toBe(SyncRunStatus::Success);
});

it('removes a badge the milpac no longer lists, and leaves a trooper the rosters did not list alone', function () {
    $read = Trooper::factory()->create(['cav_id' => 11, 'mos' => '153A']);
    $unlisted = Trooper::factory()->create(['cav_id' => 12, 'mos' => '153A']);
    TrooperQualification::query()->create(['trooper_id' => $read->id, 'award' => 'Army Aviator Badge', 'award_uid' => 'gone']);
    TrooperQualification::query()->create(['trooper_id' => $unlisted->id, 'award' => 'Army Aviator Badge', 'award_uid' => 'kept']);

    qsRead(['11' => qsProfile([])]);

    expect(TrooperQualification::query()->pluck('award_uid')->all())->toBe(['kept']);
});

it('records a failed run and keeps the badges when a roster cannot be read', function () {
    $trooper = Trooper::factory()->create(['cav_id' => 11, 'mos' => '153A']);
    TrooperQualification::query()->create(['trooper_id' => $trooper->id, 'award' => 'Army Aviator Badge']);

    MockClient::global([
        QS_COMBAT_URL => MockResponse::make(['profiles' => ['11' => qsProfile([])]]),
        QS_RESERVE_URL => MockResponse::make('down', 500),
        QS_ELOA_URL => MockResponse::make(['profiles' => []]),
    ]);

    expect(fn () => qsHandler()->handle())->toThrow(CavRequestException::class)
        ->and(TrooperQualification::query()->count())->toBe(1)
        ->and(SyncRun::query()->where('source', SyncRun::SOURCE_QUALIFICATIONS)->sole()->status)->toBe(SyncRunStatus::Failure);
});

it('shows the highest badge the MOS counts, earned in the section\'s game, with its image', function () {
    $pilot = Trooper::factory()->create(['cav_id' => 11, 'mos' => '153A', 'username' => 'Forrest.D', 'primary_section_id' => $this->section->id]);
    $armaPilot = Trooper::factory()->create(['cav_id' => 12, 'mos' => '155F', 'username' => 'Mazovian.P', 'primary_section_id' => $this->section->id]);
    $rifleman = Trooper::factory()->create(['cav_id' => 13, 'mos' => '11B', 'username' => 'Abbasi.M', 'primary_section_id' => $this->section->id]);
    $master = Trooper::factory()->create(['cav_id' => 14, 'mos' => '155A', 'username' => 'Kestrel.V', 'primary_section_id' => $this->section->id]);
    $medic = Trooper::factory()->create(['cav_id' => 15, 'mos' => '68W', 'username' => 'Haldane.R', 'primary_section_id' => $this->section->id]);

    qsRead([
        // Wings earned in DCS (said by the record of the day), and senior wings, as the milpac names them, whose citation names DCS.
        '11' => qsProfile([
            qsAward('Army Aviator Badge', '2026-09-04'),
            qsAward('Senior Army Aviator Badge', '2026-11-20', 'Completed the DCS advanced course'),
        ], [['recordDetails' => 'Passed DCS Ground School Evaluation', 'recordDate' => '2026-09-04']]),
        // Wings earned in Arma 3: they do not count in a DCS section.
        '12' => qsProfile([qsAward('Army Aviator Badge', '2026-08-01', 'Arma 3 Advanced Flight Qualification Evaluation')]),
        // An 11B with the Cavalry Spurs: an infantry MOS counts no badge.
        '13' => qsProfile([qsAward('Cavalry Spurs', '2026-08-01')]),
        // Master wings under the wiki's name, and a medic's Combat Field Medical Badge above the EFMB.
        '14' => qsProfile([qsAward('Army Aviator Badge', '2026-01-04'), qsAward('Master Aviator Badge', '2026-10-01')]),
        '15' => qsProfile([qsAward('Expert Field Medical Badge', '2026-02-01'), qsAward('Combat Field Medical Badge', '2026-06-01')]),
    ]);

    $rows = collect(qsPage($this->section->id)->toArray()['props']['troopers'])->keyBy('id');

    expect($rows[$pilot->id]['qualification'])->toBe(['name' => 'Senior Army Aviator Badge', 'imageUrl' => 'https://7cav.us/data/roster_awards/0/senior-army-aviator-badge.jpg'])
        ->and($rows[$master->id]['qualification'])->toBe(['name' => 'Master Army Aviator Badge', 'imageUrl' => 'https://7cav.us/data/roster_awards/0/master-aviator-badge.jpg'])
        ->and($rows[$medic->id]['qualification'])->toBe(['name' => 'Combat Field Medical Badge', 'imageUrl' => 'https://7cav.us/data/roster_awards/0/combat-field-medical-badge.jpg'])
        ->and($rows[$armaPilot->id]['qualification'])->toBeNull()
        ->and($rows[$rifleman->id]['qualification'])->toBeNull();
});
