<?php

use App\Milpac\HqFromAbove;
use App\Milpac\HqSlot;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\Unit;
use App\Models\UnitActingLead;
use App\Models\UnitCommandMapping;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;

// An empty HQ is run by the HQ above (17DEC26): DEVCOM's 1IC and 2IC are an empty company's Acting CO and Acting XO,
// and the same chain carries on down to its platoons and sections. Display only; the roster lists every filled slot,
// Org structure and the small places only the acting lead.

/** Map billet `$position` to `$unit` and give it to a serving trooper. */
function hqBillet(Unit $unit, int $position, string $billet, string $username, ?Unit $placedIn = null): Trooper
{
    UnitCommandMapping::factory()->create(['unit_id' => $unit->id, 'cav_position_id' => $position]);

    return Trooper::factory()->create([
        'status' => TrooperStatus::Combat, 'username' => $username, 'billet' => $billet, 'cav_position_id' => $position,
        'rank_short' => 'CPT', 'primary_section_id' => ($placedIn ?? $unit)->id,
    ]);
}

/**
 * Each filled unit's slots as "role name via", keyed by unit id.
 *
 * @return array<int, list<string>>
 */
function hqFills(Unit ...$units): array
{
    return app(HqFromAbove::class)->of(collect($units))
        ->map(fn (array $slots) => array_map(fn (HqSlot $slot) => "{$slot->tag()} {$slot->trooper->username} via {$slot->via()}", $slots))
        ->all();
}

beforeEach(function () {
    $units = app(UnitRepository::class);
    $this->regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->devcom = $units->create(UnitType::Battalion, 'Development Command', 'DEVCOM', $this->regiment->id);
    $this->company = $units->create(UnitType::Company, 'Delta Company', 'D/DEVCOM', $this->devcom->id);
    $this->platoon = $units->create(UnitType::Platoon, '2nd Platoon', '2/D/DEVCOM', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/2/D/DEVCOM', $this->platoon->id);

    // The 2IC's trooper is older than the 1IC's: the slots still follow the chain of command, not the ids.
    $this->twoIc = hqBillet($this->devcom, 902, 'DEVCOM 2IC', 'Olson.DJ');
    $this->oneIc = hqBillet($this->devcom, 901, 'DEVCOM 1IC', 'Manser.N');
    $units->setLeadPosition($this->devcom, 901);
});

it('fills an empty company HQ from DEVCOM HQ in chain-of-command order: 1IC as Acting CO, 2IC as Acting XO', function () {
    expect(hqFills($this->company))->toBe([
        $this->company->id => ['Acting CO Manser.N via DEVCOM HQ', 'Acting XO Olson.DJ via DEVCOM HQ'],
    ]);
});

it('carries the fill down through empty HQs, naming the HQ the troopers really sit in', function () {
    expect(hqFills($this->company, $this->platoon, $this->section))->toBe([
        $this->company->id => ['Acting CO Manser.N via DEVCOM HQ', 'Acting XO Olson.DJ via DEVCOM HQ'],
        $this->platoon->id => ['Acting PL Manser.N via DEVCOM HQ', 'Acting PSG Olson.DJ via DEVCOM HQ'],
        $this->section->id => ['Acting SL Manser.N via DEVCOM HQ', 'Acting ASL Olson.DJ via DEVCOM HQ'],
    ]);
});

it('leaves a unit with anyone in its own HQ alone, and fills the empty ones below from it', function () {
    // An Admin's acting PL leads the platoon: it is not filled, and its section gets the acting PL alone.
    $acting = Trooper::factory()->create(['status' => TrooperStatus::Combat, 'username' => 'Fricker.R']);
    UnitActingLead::query()->create(['unit_id' => $this->platoon->id, 'trooper_id' => $acting->id]);
    // A company XO with no CO: the XO stands in on the company's own team, nothing comes from above.
    hqBillet($this->company, 911, 'Executive Officer D/DEVCOM', 'Ames.X');

    expect(hqFills($this->company, $this->platoon, $this->section))->toBe([
        $this->section->id => ['Acting SL Fricker.R via 2/D/DEVCOM HQ'],
    ]);
});

it('keeps an Admin\'s acting lead from the HQ above in the lead slot and fills the rest from that HQ (18DEC26)', function () {
    UnitActingLead::query()->create(['unit_id' => $this->company->id, 'trooper_id' => $this->oneIc->id]);

    expect(hqFills($this->company, $this->platoon))->toBe([
        $this->company->id => ['Acting CO Manser.N via DEVCOM HQ', 'Acting XO Olson.DJ via DEVCOM HQ'],
        $this->platoon->id => ['Acting PL Manser.N via DEVCOM HQ', 'Acting PSG Olson.DJ via DEVCOM HQ'],
    ]);

    // The 2IC made acting CO keeps that slot; the 1IC fills the next one.
    UnitActingLead::query()->where('unit_id', $this->company->id)->update(['trooper_id' => $this->twoIc->id]);
    expect(hqFills($this->company)[$this->company->id])->toBe(['Acting CO Olson.DJ via DEVCOM HQ', 'Acting XO Manser.N via DEVCOM HQ']);
});

it('lists the acting CO and the filled XO on the roster when an Admin made the 1IC acting CO', function () {
    UnitActingLead::query()->create(['unit_id' => $this->company->id, 'trooper_id' => $this->oneIc->id]);
    Trooper::factory()->create(['status' => TrooperStatus::Combat, 'primary_section_id' => $this->section->id]);

    $company = collect($this->actingAs(User::factory()->admin()->create())->get("/roster/{$this->devcom->id}")->assertOk()
        ->viewData('page')['props']['units'])->keyBy('id')[$this->company->id];

    expect($company['leaderRow'])->toMatchArray(['id' => $this->oneIc->id, 'role' => 'Acting CO', 'via' => 'DEVCOM HQ', 'placedIn' => null])
        ->and($company['teamRows'][0])->toMatchArray(['id' => $this->twoIc->id, 'role' => 'Acting XO', 'via' => 'DEVCOM HQ']);
});

it('has the next of a unit\'s own HQ act as its lead before anything comes from above (18DEC26)', function () {
    // Delta Company has no CO but an XO and a 1SG: the XO is its Acting CO, the 1SG keeps their tag, nothing comes from
    // DEVCOM HQ, and the company's XO is what an empty platoon below it is filled with.
    $xo = hqBillet($this->company, 911, 'Executive Officer D/DEVCOM', 'Ames.X');
    $first = hqBillet($this->company, 912, 'First Sergeant D/DEVCOM', 'Stone.S');
    Trooper::factory()->create(['status' => TrooperStatus::Combat, 'primary_section_id' => $this->section->id]);

    expect(hqFills($this->company, $this->platoon))->toBe([
        $this->platoon->id => ['Acting PL Ames.X via D/DEVCOM HQ', 'Acting PSG Stone.S via D/DEVCOM HQ'],
    ]);

    $page = $this->actingAs(User::factory()->admin()->create())->get("/roster/{$this->company->id}")->assertOk()->viewData('page')['props'];
    $tags = collect($page['troopers'])->keyBy('id');
    $company = collect($page['units'])->keyBy('id')[$this->company->id];

    expect($tags[$xo->id]['role'])->toBe('Acting CO')
        ->and($tags[$first->id]['role'])->toBe('1SG')
        ->and($company['leader'])->toMatchArray(['id' => $xo->id, 'source' => 'standin', 'role' => 'Acting CO'])
        ->and($company['leaderRow'])->toBeNull()
        ->and($company['teamRows'])->toBe([]);
});

it('ends on its own once the unit\'s own HQ is filled', function () {
    hqBillet($this->company, 910, 'Commander D/DEVCOM', 'Cole.D');

    expect(hqFills($this->company))->toBe([]);
});

it('lists every filled slot on the roster, and only the acting CO as the unit\'s leader', function () {
    // One trooper placed keeps the company on the roster (#442 leaves out a line unit with nobody in it).
    Trooper::factory()->create(['status' => TrooperStatus::Combat, 'primary_section_id' => $this->section->id]);

    $units = collect($this->actingAs(User::factory()->admin()->create())->get("/roster/{$this->company->id}")->assertOk()
        ->viewData('page')['props']['units'])->keyBy('id');
    $company = $units[$this->company->id];

    expect($company['leaderRow'])->toMatchArray(['id' => $this->oneIc->id, 'role' => 'Acting CO', 'via' => 'DEVCOM HQ', 'leads' => true, 'placedIn' => null])
        ->and($company['teamRows'])->toHaveCount(1)
        ->and($company['teamRows'][0])->toMatchArray(['id' => $this->twoIc->id, 'role' => 'Acting XO', 'via' => 'DEVCOM HQ'])
        ->and($company['leader'])->toMatchArray(['id' => $this->oneIc->id, 'source' => 'above', 'role' => 'Acting CO', 'via' => 'DEVCOM HQ'])
        ->and($company['kpis']['strength'])->toBe(1)
        ->and($units[$this->platoon->id]['leaderRow']['role'])->toBe('Acting PL')
        ->and($units[$this->platoon->id]['teamRows'][0]['role'])->toBe('Acting PSG');
});

it('names only the acting CO on Org structure', function () {
    $units = collect($this->actingAs(User::factory()->admin()->create())->get('/settings/org-structure')->assertOk()
        ->viewData('page')['props']['units'])->keyBy('id');

    expect($units[$this->company->id]['lead'])->toBeNull()
        ->and($units[$this->company->id]['lead_from_above'])->toBe([
            'displayName' => $this->oneIc->display_name, 'rank' => 'CPT', 'actingFor' => 'CO', 'via' => 'DEVCOM HQ',
        ])
        ->and($units[$this->devcom->id]['lead_from_above'])->toBeNull();
});
