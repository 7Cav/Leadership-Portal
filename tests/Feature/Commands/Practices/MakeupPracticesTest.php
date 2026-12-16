<?php

use App\Commands\Practices\MakeupPractices;
use App\Models\GameServer;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\SectionPracticeSlotRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// The make-up finder (0.9.0): the other sections' practices this Cav week that play the same game.

beforeEach(function () {
    // Monday 14DEC26 1200Z, in the Cav week that opens Saturday 12DEC26.
    $this->now = CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC');
    $this->week = WeekOf::start($this->now);
    $this->battalion = Unit::factory()->create(['type' => UnitType::Battalion, 'path' => '940/']);
    $this->battalion->forceFill(['path' => "{$this->battalion->id}/", 'game_id' => game('hll')->id])->save();
    $this->platoon = makeupUnit(UnitType::Platoon, $this->battalion, '1/A/1-7');
    $this->section = makeupUnit(UnitType::Section, $this->platoon, '1/1/A/1-7');
    $this->sibling = makeupUnit(UnitType::Section, $this->platoon, '2/1/A/1-7');
});

function makeupUnit(UnitType $type, Unit $parent, string $callsign, bool $placed = true): Unit
{
    $unit = Unit::factory()->create(['type' => $type, 'parent_id' => $parent->id, 'callsign' => $callsign]);
    $unit->forceFill(['path' => "{$parent->path}{$unit->id}/"])->save();

    if ($placed && $type === UnitType::Section) {
        Trooper::factory()->create()->forceFill(['primary_section_id' => $unit->id])->save();
    }

    return $unit;
}

function makeupSlot(Unit $section, int $weekday, int $startMinute): void
{
    app(SectionPracticeSlotRepository::class)->set($section->id, $weekday, $startMinute);
}

function makeupFind(Unit $section, CarbonImmutable $now): array
{
    return app(MakeupPractices::class)->forSection($section, $now);
}

it('lists the other sections of the same game with a slot, and leaves out its own section', function () {
    makeupSlot($this->section, 4, 120);
    makeupSlot($this->sibling, 4, 120);
    // Another battalion that plays the same game counts too.
    $other = Unit::factory()->create(['type' => UnitType::Battalion, 'path' => '941/']);
    $other->forceFill(['path' => "{$other->id}/", 'game_id' => game('hll')->id])->save();
    $far = makeupUnit(UnitType::Section, makeupUnit(UnitType::Platoon, $other, '1/A/2-7'), '1/1/A/2-7');
    makeupSlot($far, 2, 1380);

    $found = makeupFind($this->section, $this->now);

    expect($found['state'])->toBe('listed')
        ->and($found['game'])->toBe(game('hll')->name)
        ->and($found['week'])->toBe('2026-12-12')
        ->and($found['items'])->toBe([
            ['sectionId' => $far->id, 'designation' => '1/1/A/2-7', 'start' => '2026-12-15T23:00:00Z', 'ended' => false, 'moved' => false],
            ['sectionId' => $this->sibling->id, 'designation' => '2/1/A/1-7', 'start' => '2026-12-17T02:00:00Z', 'ended' => false, 'moved' => false],
        ]);
});

it('leaves out a section of another game, one with no slot, and one nobody serves in', function () {
    makeupSlot($this->sibling, 4, 120);
    $otherGame = makeupUnit(UnitType::Section, $this->platoon, '3/1/A/1-7');
    $otherGame->forceFill(['game_id' => game('hll-vietnam')->id])->save();
    makeupSlot($otherGame, 4, 120);
    makeupUnit(UnitType::Section, $this->platoon, '4/1/A/1-7');
    $empty = makeupUnit(UnitType::Section, $this->platoon, '5/1/A/1-7', placed: false);
    makeupSlot($empty, 4, 120);

    expect(array_column(makeupFind($this->section, $this->now)['items'], 'sectionId'))->toBe([$this->sibling->id]);
});

it('shows a practice moved this week at its real date, and leaves out a cancelled one', function () {
    makeupSlot($this->sibling, 4, 120);
    $third = makeupUnit(UnitType::Section, $this->platoon, '3/1/A/1-7');
    makeupSlot($third, 4, 120);
    $practices = app(SectionPracticeRepository::class);
    $practices->changeWeek($practices->findOrCreate($this->sibling->id, $this->week), CarbonImmutable::parse('2026-12-18 20:00:00', 'UTC'), false);
    $practices->changeWeek($practices->findOrCreate($third->id, $this->week), null, true);

    expect(makeupFind($this->section, $this->now)['items'])->toBe([
        ['sectionId' => $this->sibling->id, 'designation' => '2/1/A/1-7', 'start' => '2026-12-18T20:00:00Z', 'ended' => false, 'moved' => true],
    ]);
});

it('lists the practices still to come first and the ended ones after', function () {
    // Sunday 0100Z has ended by Monday noon; Monday 1130Z is still on (its hour ends 1230Z); Thursday is to come.
    makeupSlot($this->sibling, 0, 60);
    $third = makeupUnit(UnitType::Section, $this->platoon, '3/1/A/1-7');
    makeupSlot($third, 1, 690);
    $fourth = makeupUnit(UnitType::Section, $this->platoon, '4/1/A/1-7');
    makeupSlot($fourth, 4, 120);

    expect(array_map(fn (array $item) => [$item['designation'], $item['ended']], makeupFind($this->section, $this->now)['items']))->toBe([
        ['3/1/A/1-7', false],
        ['4/1/A/1-7', false],
        ['2/1/A/1-7', true],
    ]);
});

it('lists next week once every practice this week has ended', function () {
    makeupSlot($this->sibling, 0, 60);

    $found = makeupFind($this->section, $this->now);

    expect($found['week'])->toBe('2026-12-19')
        ->and($found['items'])->toBe([
            ['sectionId' => $this->sibling->id, 'designation' => '2/1/A/1-7', 'start' => '2026-12-20T01:00:00Z', 'ended' => false, 'moved' => false],
        ]);
});

it('says why it lists nothing for a section that plays no game', function () {
    $this->battalion->forceFill(['game_id' => null])->save();
    makeupSlot($this->sibling, 4, 120);

    expect(makeupFind($this->section, $this->now))->toBe([
        'state' => 'no_game', 'game' => null, 'week' => '2026-12-12', 'servers' => [], 'items' => [],
    ]);
});

it('names the game training servers', function () {
    GameServer::factory()->trainingFor(game('hll')->id)->create(['name' => '7Cav HLL #2']);
    GameServer::factory()->trainingFor(game('hll-vietnam')->id)->create(['name' => '7Cav HLL:V #1']);

    expect(makeupFind($this->section, $this->now)['servers'])->toBe(['7Cav HLL #2']);
});

it('reads a fixed number of queries however many sections play the game', function () {
    $count = function (int $sections) {
        foreach (range(1, $sections) as $i) {
            makeupSlot(makeupUnit(UnitType::Section, $this->platoon, "x{$i}-{$sections}"), 4, 120);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        makeupFind($this->section, $this->now);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    expect($count(2))->toBe($count(10));
});

it('sends the roll call its finder once per page', function () {
    makeupSlot($this->sibling, 4, 120);
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->get("/rollcall/{$this->section->id}?week=".WeekOf::start(CarbonImmutable::now())->toDateString())
        ->assertInertia(fn (Assert $page) => $page
            ->where('makeupPractices.state', 'listed')
            ->where('makeupPractices.items.0.sectionId', $this->sibling->id));
});
