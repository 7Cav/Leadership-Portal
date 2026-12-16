<?php

use App\Commands\Capture\CaptureSources;
use App\Commands\Practices\RollcallSetupGaps;
use App\Models\Game;
use App\Models\TelemetryInterface;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\Unit;
use App\Models\UnitKind;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\SectionPracticeSlotRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// Milestone 0.9.0, "Setup gaps say so": every piece of setup a section's roll call needs and does not have, each with
// its stable code for S6, on the roll call page and on Home's Needs you list.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    // Hell Let Loose is read from its legacy CRCON env server, whose keys are set: the capture can read it.
    config(['services.crcon' => ['base_url' => 'https://crcon.test', 'api_key' => 'k'], 'services.battlemetrics' => [], 'services.nightwatch' => []]);
    app()->forgetInstance(CaptureSources::class);

    $this->company = gapUnit(UnitType::Company, null, 'A/1-7');
    $this->platoon = gapUnit(UnitType::Platoon, $this->company, '1/A/1-7');
    $this->section = gapUnit(UnitType::Section, $this->platoon, '1/1/A/1-7');
    $this->platoon->forceFill(['game_id' => game('hll')->id])->save();
    gapTrooper($this->section);
    app(SectionPracticeSlotRepository::class)->set($this->section->id, 3, 23 * 60);
});

function gapUnit(UnitType $type, ?Unit $parent, string $callsign, UnitKind $kind = UnitKind::Line): Unit
{
    $unit = Unit::factory()->create(['type' => $type, 'parent_id' => $parent?->id, 'callsign' => $callsign, 'path' => 'x/']);
    $unit->forceFill(['path' => ($parent?->path ?? '')."{$unit->id}/", 'kind' => $kind])->save();

    return $unit;
}

function gapTrooper(Unit $section): Trooper
{
    $trooper = Trooper::factory()->create();
    $trooper->forceFill(['primary_section_id' => $section->id])->save();

    return $trooper;
}

/** The codes of the section's gaps, in order. */
function gapCodes(Unit $section): array
{
    return array_column(app(RollcallSetupGaps::class)->forSection($section), 'code');
}

function gapOf(Unit $section, string $code): array
{
    return collect(app(RollcallSetupGaps::class)->forSection($section))->firstWhere('code', $code);
}

it('finds no gap for a section that is fully set up', function () {
    expect(app(RollcallSetupGaps::class)->forSection($this->section))->toBe([]);
});

it('says a section with no game on it or above it has none set (RC-101), and nothing about its slot', function () {
    $this->platoon->forceFill(['game_id' => null])->save();

    expect(gapCodes($this->section))->toBe(['RC-101'])
        ->and(gapOf($this->section, 'RC-101'))->toMatchArray([
            'short' => 'No game set',
            'title' => 'This section has no game set',
            'message' => 'Contact S6 with code RC-101.',
            'replaces' => null,
            'fix' => ['label' => 'Administration, Org structure', 'href' => "/settings/org-structure?unit={$this->section->id}"],
        ]);
});

it('checks the capture of the game most of the troopers linked when none is set, as the practice notice does', function () {
    $this->platoon->forceFill(['game_id' => null])->save();
    // Arma reads BattleMetrics, which has no keys here.
    TrooperGameIdentity::factory()->create(['trooper_id' => Trooper::query()->where('primary_section_id', $this->section->id)->value('id'), 'game_id' => game('arma')->id, 'platform_id' => 'a1']);

    expect(gapCodes($this->section))->toBe(['RC-101', 'RC-105']);
});

it('says a section that plays a retired game cannot link new IDs (RC-102)', function () {
    game('hll')->forceFill(['retired_at' => now()])->save();

    expect(gapCodes($this->section))->toBe(['RC-102'])
        ->and(gapOf($this->section, 'RC-102')['message'])->toBe("Hell Let Loose (WW2) is retired, so troopers can't link new IDs for it. Contact S6 with code RC-102.");
});

it('says reading is not set up for a game whose interface is none (RC-103), in place of the capture notice', function () {
    game('hll')->forceFill(['interface' => TelemetryInterface::None])->save();

    expect(gapCodes($this->section))->toBe(['RC-103'])
        ->and(gapOf($this->section, 'RC-103'))->toMatchArray([
            'title' => 'Attendance reading is not set up for Hell Let Loose (WW2)',
            'message' => 'Nothing is read from the game server, so mark attendance by hand. Contact S6 with code RC-103.',
            'replaces' => 'telemetry',
            'fix' => ['label' => 'Administration, Games and servers', 'href' => '/settings/games'],
        ]);
});

it('says nothing for a game that can never be read: its attendance is self-reported by design', function () {
    game('hll')->forceFill(['interface' => TelemetryInterface::Impossible])->save();

    expect(gapCodes($this->section))->toBe([]);
});

it('says no server is selected for a game that reads one and has neither a selected server nor its own env server (RC-104)', function () {
    $squad = Game::factory()->create(['name' => 'Squad', 'interface' => TelemetryInterface::Crcon]);
    $this->platoon->forceFill(['game_id' => $squad->id])->save();

    expect(gapCodes($this->section))->toBe(['RC-104'])
        ->and(gapOf($this->section, 'RC-104')['fix'])->toBe(['label' => 'Administration, Games and servers, Servers', 'href' => '/settings/games?tab=servers']);
});

it('says the server connection is not set up when the interface keys are unset (RC-105)', function () {
    config(['services.crcon' => ['base_url' => null, 'api_key' => null]]);
    app()->forgetInstance(CaptureSources::class);

    expect(gapCodes($this->section))->toBe(['RC-105'])
        ->and(gapOf($this->section, 'RC-105')['fix']['href'])->toBeNull();
});

it('says a section has no practice slot, which its leader can set, and still gives the code (RC-106)', function () {
    DB::table('section_practice_slots')->delete();

    expect(gapCodes($this->section))->toBe(['RC-106'])
        ->and(gapOf($this->section, 'RC-106'))->toMatchArray([
            'title' => 'This section has no practice slot set',
            'message' => 'Its SL or ASL can set it on this page. If that is not possible, contact S6 with code RC-106.',
            'replaces' => 'slot',
        ]);
});

it('says no roll call template applies when not even the regiment default has a version (RC-107)', function () {
    DB::table('templates')->whereNull('company_id')->update(['active_version_id' => null]);

    expect(gapCodes($this->section))->toBe(['RC-107'])
        ->and(gapOf($this->section, 'RC-107')['replaces'])->toBe('post');
});

it('says a section under no company can have no template (RC-108)', function () {
    $platoon = gapUnit(UnitType::Platoon, null, '9/X');
    $platoon->forceFill(['game_id' => game('hll')->id])->save();
    $orphan = gapUnit(UnitType::Section, $platoon, '1/9/X');
    gapTrooper($orphan);
    app(SectionPracticeSlotRepository::class)->set($orphan->id, 3, 23 * 60);

    expect(gapCodes($orphan))->toBe(['RC-108']);
});

it('lists several gaps of one section once each, in code order', function () {
    $this->platoon->forceFill(['game_id' => null])->save();
    DB::table('templates')->whereNull('company_id')->update(['active_version_id' => null]);

    expect(gapCodes($this->section))->toBe(['RC-101', 'RC-107']);
});

it('leaves out a section with nobody serving in it, or that is a group', function () {
    $this->platoon->forceFill(['game_id' => null])->save();
    $empty = gapUnit(UnitType::Section, $this->platoon, '2/1/A/1-7');
    $group = gapUnit(UnitType::Section, $this->platoon, 'ELOA', UnitKind::Eloa);
    gapTrooper($group);

    expect(app(RollcallSetupGaps::class)->among([$this->section->id, $empty->id, $group->id]))->toHaveKeys([$this->section->id])
        ->and(app(RollcallSetupGaps::class)->among([$empty->id, $group->id]))->toBe([]);
});

it('sends the roll call page its gaps, with where to fix them for an Admin only', function () {
    $this->platoon->forceFill(['game_id' => null])->save();
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->get("/rollcall/{$this->section->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('setupGaps', 1)
            ->where('setupGaps.0.code', 'RC-101')
            ->where('setupGaps.0.message', 'Contact S6 with code RC-101.')
            ->where('setupGaps.0.fix', null));

    $this->actingAs(User::factory()->admin()->create())->get("/rollcall/{$this->section->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('setupGaps.0.code', 'RC-101')
            ->where('setupGaps.0.fix.label', 'Administration, Org structure'));
});

it('sends no gaps for a section that is fully set up', function () {
    $this->actingAs(User::factory()->commanding($this->section)->create())->get("/rollcall/{$this->section->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('setupGaps', []));
});

it('lists a gap on the section leader\'s Home Needs you, once per code, leaving the practice slot to its own notice', function () {
    $this->platoon->forceFill(['game_id' => null])->save();
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->get('/home')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('attention.totals.setupGap', 1)
            ->where('attention.items', fn ($items) => collect($items)->where('kind', 'setup_gap')->values()->map(fn ($item) => [$item['code'], $item['short'], array_column($item['sections'], 'id'), $item['href']])->all() === [
                ['RC-101', 'No game set', [$this->section->id], route('rollcall.show', ['unit' => $this->section->id])],
            ]));

    // With a game again but no slot: Home's practice slot notice says so, not Needs you.
    $this->platoon->forceFill(['game_id' => game('hll')->id])->save();
    DB::table('section_practice_slots')->delete();

    $this->actingAs($leader)->get('/home')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('attention.totals.setupGap', 0)->has('sectionsWithoutSlot', 1));
});
