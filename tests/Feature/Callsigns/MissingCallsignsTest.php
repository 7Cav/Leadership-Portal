<?php

use App\Models\Game;
use App\Models\Trooper;
use App\Models\TrooperCallsign;
use App\Models\TrooperQualification;
use App\Models\TrooperStatus;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

// Troopers with wings in their AO but no aviator callsign there (18DEC26): a notice on Home and the roster, for the AO's
// HQ only, who give callsigns.
//
//   1-7 (no game)
//     A/1-7 (plays DCS World)   the AO: Company HQ
//       1/A/1-7 / 1/1/A/1-7     the section

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $units = app(UnitRepository::class);
    $this->battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', null);
    $this->company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $this->battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $this->platoon->id);
    $this->dcs = Game::factory()->create(['name' => 'DCS World', 'abbreviation' => 'ZDCS']);
    $units->setGame($this->company, $this->dcs->id);

    $this->companyHq = User::factory()->commanding($this->company)->create();
    $this->sectionLeader = User::factory()->commanding($this->section)->create();

    $place = function (string $name, ?string $wings) {
        $trooper = Trooper::factory()->create(['username' => $name]);
        $trooper->forceFill(['primary_section_id' => $this->section->id])->save();
        if ($wings !== null) {
            TrooperQualification::query()->create(['trooper_id' => $trooper->id, 'award' => 'Army Aviator Badge', 'details' => $wings]);
        }

        return $trooper;
    };
    $this->winged = $place('Lindalen.S', 'DCS ITW Ground School');
    $this->named = $place('Skinner.C', 'DCS ITW Ground School');
    $this->armaWings = $place('Rothaar.B', 'Arma 3 Rotary Wing Course');
    $this->noWings = $place('Abbasi.M', null);
    $this->departed = $place('Gone.G', 'DCS ITW Ground School');
    $this->departed->forceFill(['status' => TrooperStatus::Inactive])->save();
    TrooperCallsign::query()->create(['trooper_id' => $this->named->id, 'game_id' => $this->dcs->id, 'callsign' => 'Viper', 'story_unknown' => true]);
});

it('tells the AO HQ on Home and the roster who has wings in the AO but no callsign', function () {
    $expected = [[
        'gameId' => $this->dcs->id,
        'game' => 'DCS World',
        'staff' => 'Company HQ',
        'count' => 1,
        'troopers' => [['id' => $this->winged->id, 'name' => $this->winged->display_name]],
    ]];

    $this->actingAs($this->companyHq)->get('/home')->assertInertia(fn ($page) => $page->where('missingCallsigns', $expected));
    $this->actingAs($this->companyHq)->get("/roster/{$this->company->id}")->assertInertia(fn ($page) => $page->where('missingCallsigns', $expected));
});

it('goes away once the trooper has a callsign, and stays for one cleared', function () {
    TrooperCallsign::query()->create(['trooper_id' => $this->winged->id, 'game_id' => $this->dcs->id, 'callsign' => 'Gator', 'story_unknown' => true]);
    $this->actingAs($this->companyHq)->get('/home')->assertInertia(fn ($page) => $page->where('missingCallsigns', []));

    TrooperCallsign::query()->where('trooper_id', $this->winged->id)->update(['callsign' => null]);
    $this->actingAs($this->companyHq)->get('/home')->assertInertia(fn ($page) => $page->where('missingCallsigns.0.count', 1));
});

it('says nothing to a section leader, who cannot give callsigns', function () {
    $this->actingAs($this->sectionLeader)->get('/home')->assertInertia(fn ($page) => $page->where('missingCallsigns', []));
    $this->actingAs($this->sectionLeader)->get("/roster/{$this->section->id}")->assertInertia(fn ($page) => $page->where('missingCallsigns', []));
});

it('tells an Admin on Home too, though Home keeps its other leader warnings to battalion level and below', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/home')->assertInertia(fn ($page) => $page
        ->where('missingCallsigns.0.game', 'DCS World')
        ->where('missingCallsigns.0.troopers', [['id' => $this->winged->id, 'name' => $this->winged->display_name]]));
});

it('leaves out wings in a game flown in nowhere, and wings the records say were earned in another game (21DEC26)', function () {
    // The flagged troopers in the live report: DCS wings in a WARDOGS unit, old wings with no game named in a Star
    // Citizen one. Neither game is one the regiment flies in, and WARDOGS is not one the old list knew.
    foreach (['WARDOGS' => 'WARDOGS', 'Star Citizen' => 'SC', 'Hell Let Loose Vietnam' => 'HLLV'] as $name => $abbreviation) {
        $game = Game::query()->where('name', $name)->orWhere('abbreviation', $abbreviation)->first() ?? Game::factory()->create(['name' => $name, 'abbreviation' => $abbreviation]);
        app(UnitRepository::class)->setGame($this->company, $game->id);

        TrooperQualification::query()->where('trooper_id', $this->noWings->id)->delete();
        TrooperQualification::query()->create(['trooper_id' => $this->noWings->id, 'award' => 'Army Aviator Badge']);

        $this->actingAs($this->companyHq)->get('/home')->assertInertia(fn ($page) => $page->where('missingCallsigns', []));
    }
});

it('reads the game from the course passed in the days before the wings when their own day names none', function () {
    $foxhole = Game::query()->where('name', 'Foxhole')->first() ?? Game::factory()->create(['name' => 'Foxhole', 'abbreviation' => 'FH']);
    app(UnitRepository::class)->setGame($this->company, $foxhole->id);
    TrooperQualification::query()->whereIn('trooper_id', [$this->winged->id, $this->armaWings->id, $this->departed->id])->delete();
    TrooperQualification::query()->create(['trooper_id' => $this->noWings->id, 'award' => 'Army Aviator Badge', 'same_day_records' => 'Completed 69th Combat Mission (Campaign Green Goblin)', 'prior_course' => 'Passed Foxhole Ground School Evaluation']);
    TrooperQualification::query()->create(['trooper_id' => $this->winged->id, 'award' => 'Army Aviator Badge', 'prior_course' => 'Graduated DCS Basic Carrier Qualification Course']);

    $this->actingAs($this->companyHq)->get('/home')->assertInertia(fn ($page) => $page
        ->where('missingCallsigns.0.game', 'Foxhole')
        ->where('missingCallsigns.0.troopers', [['id' => $this->noWings->id, 'name' => $this->noWings->display_name]]));
});
