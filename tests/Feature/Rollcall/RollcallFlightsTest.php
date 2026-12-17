<?php

use App\Models\AuditLogEntry;
use App\Models\FireteamSetting;
use App\Models\FlightSeat;
use App\Models\Game;
use App\Models\PortalRoleGrant;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitCommandMapping;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\FireteamRepository;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

// Flights (17DEC26): a section that groups by flights seats its troopers 1-1 to 1-4, then 2-1, instead of fireteams.
// A DCS section flies unless its leaders or company say otherwise; any other section can be switched. A flight needs
// no lead, and the SL and ASL take a seat like anyone else.
// Tree: A/ACD (company, plays DCS) ─ 1/A/ACD (platoon) ─ 1/1/A/ACD (section)
//       A/1-7 (company, no game)   ─ 1/A/1-7 (platoon) ─ 1/1/A/1-7 (section)

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $units = app(UnitRepository::class);
    $this->company = $units->create(UnitType::Company, 'Alpha Company', 'A/ACD', null);
    $units->setGame($this->company, Game::factory()->create(['name' => 'DCS World', 'abbreviation' => 'DCS'])->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/ACD', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/ACD', $this->platoon->id);

    $this->armaCompany = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', null);
    $armaPlatoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $this->armaCompany->id);
    $this->armaSection = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $armaPlatoon->id);

    $this->slUser = flightCommander($this->section, 301, ['username' => 'Leader.S', 'billet' => 'Section Leader 1/1/A/ACD']);
    $this->sl = Trooper::query()->where('cav_id', $this->slUser->cav_id)->sole();
    $this->lead = flightPlaced($this->section, ['username' => 'Adams.P']);
    $this->wing = flightPlaced($this->section, ['username' => 'Baker.Q', 'rank_short' => 'SGT']);
    $this->spare = flightPlaced($this->section, ['username' => 'Cole.R']);
});

function flightCommander(Unit $unit, int $positionId, array $trooper = []): User
{
    UnitCommandMapping::factory()->create(['unit_id' => $unit->id, 'cav_position_id' => $positionId]);
    $row = Trooper::factory()->create(['cav_position_id' => $positionId, ...$trooper]);

    if ($unit->type === UnitType::Section) {
        $row->forceFill(['primary_section_id' => $unit->id])->save();
    }

    return User::factory()->create(['cav_id' => $row->cav_id]);
}

function flightPlaced(Unit $section, array $attributes = []): Trooper
{
    $trooper = Trooper::factory()->create($attributes);
    $trooper->forceFill(['primary_section_id' => $section->id])->save();

    return $trooper;
}

/** @return array<int, array{flight: ?int, seat: ?int}> */
function seatsOn($page): array
{
    return collect($page->toArray()['props']['troopers'])
        ->mapWithKeys(fn ($t) => [$t['id'] => [$t['flight'], $t['seat']]])
        ->sortKeys()
        ->all();
}

it('makes a DCS section fly by default and sends each trooper\'s seat with the page', function () {
    app(FireteamRepository::class)->seat($this->section->id, $this->wing->id, 1, 2);

    $this->actingAs($this->slUser)->get("/rollcall/{$this->section->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('fireteams.flights', true)
            ->where('fireteams.flightsByDefault', true)
            ->where('fireteams.section.flights', null)
            && expect(seatsOn($page))->toBe([
                $this->sl->id => [null, null],
                $this->lead->id => [null, null],
                $this->wing->id => [1, 2],
                $this->spare->id => [null, null],
            ]));
});

it('seats troopers with no lead needed, the SL too, as one audit entry each, and answers the section as it stands', function () {
    $this->actingAs($this->slUser)
        ->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => 1, 'seat' => 2])
        ->assertOk()
        ->assertJsonPath('fireteams.flights', true)
        ->assertJsonFragment(['id' => $this->wing->id, 'flight' => 1, 'seat' => 2]);

    $this->actingAs($this->slUser)
        ->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->sl->id, 'flight' => 2, 'seat' => 1])
        ->assertOk()
        ->assertJsonFragment(['id' => $this->sl->id, 'role' => 'sl', 'flight' => 2, 'seat' => 1]);

    // Moving a trooper to another seat keeps one row for them.
    $this->actingAs($this->slUser)
        ->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => 2, 'seat' => 2])
        ->assertOk();

    expect(FlightSeat::query()->orderBy('trooper_id')->get(['trooper_id', 'flight', 'seat'])->map(fn ($row) => [$row->trooper_id, $row->flight, $row->seat])->all())
        ->toBe([[$this->sl->id, 2, 1], [$this->wing->id, 2, 2]])
        ->and(AuditLogEntry::query()->orderBy('id')->pluck('action')->all())->toBe(['flight.seat_set', 'flight.seat_set', 'flight.seat_set'])
        ->and(AuditLogEntry::query()->latest('id')->first()->actor_id)->toBe($this->slUser->id);
});

it('refuses a seat someone else holds, and seats past 9-4', function () {
    app(FireteamRepository::class)->seat($this->section->id, $this->lead->id, 1, 1);

    $this->actingAs($this->slUser)
        ->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => 1, 'seat' => 1])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Someone else already sits in 1-1. Reload the page to see the flights as they are now.');

    $this->actingAs($this->slUser)->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => 1, 'seat' => 5])->assertStatus(422);
    $this->actingAs($this->slUser)->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => 10, 'seat' => 1])->assertStatus(422);
    $this->actingAs($this->slUser)->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => 1, 'seat' => null])->assertStatus(422);

    expect(FlightSeat::query()->count())->toBe(1)
        ->and(AuditLogEntry::query()->count())->toBe(0);
});

it('takes a trooper out of their seat, and logs nothing when they had none', function () {
    app(FireteamRepository::class)->seat($this->section->id, $this->wing->id, 1, 2);

    $this->actingAs($this->slUser)->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => null, 'seat' => null])->assertOk();
    $this->actingAs($this->slUser)->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->spare->id, 'flight' => null, 'seat' => null])->assertOk();

    expect(FlightSeat::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->pluck('action')->all())->toBe(['flight.seat_cleared']);
});

it('refuses a trooper placed elsewhere, a section that groups by fireteams, and anyone who does not command the section', function () {
    $outsider = flightPlaced($this->armaSection);

    $this->actingAs($this->slUser)
        ->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $outsider->id, 'flight' => 1, 'seat' => 1])
        ->assertStatus(422);

    $armaSl = flightCommander($this->armaSection, 302, ['billet' => 'Section Leader 1/1/A/1-7']);
    $this->actingAs($armaSl)
        ->postJson("/rollcall/{$this->armaSection->id}/flights", ['trooper_id' => $outsider->id, 'flight' => 1, 'seat' => 1])
        ->assertStatus(422)
        ->assertJsonPath('message', 'This section groups by fireteams, not flights. Switch it to flights first.');

    $staff = User::factory()->serving()->create();
    PortalRoleGrant::factory()->create(['user_id' => $staff->id, 'unit_id' => $this->company->id]);
    $this->actingAs($staff)
        ->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => 1, 'seat' => 1])
        ->assertForbidden();

    expect(FlightSeat::query()->count())->toBe(0);
});

it('switches any section to flights and back, keeping its fireteams and seats for when it returns', function () {
    $armaSl = flightCommander($this->armaSection, 302, ['billet' => 'Section Leader 1/1/A/1-7']);
    $pilot = flightPlaced($this->armaSection);

    $this->actingAs($armaSl)->get("/rollcall/{$this->armaSection->id}")
        ->assertInertia(fn ($page) => $page->where('fireteams.flights', false)->where('fireteams.flightsByDefault', false));

    $this->actingAs($armaSl)->postJson("/rollcall/{$this->armaSection->id}/fireteams/options", ['flights' => true])
        ->assertOk()
        ->assertJsonPath('fireteams.flights', true)
        ->assertJsonPath('fireteams.section.flights', true);

    $this->actingAs($armaSl)->postJson("/rollcall/{$this->armaSection->id}/flights", ['trooper_id' => $pilot->id, 'flight' => 1, 'seat' => 1])->assertOk();

    $this->actingAs($armaSl)->postJson("/rollcall/{$this->armaSection->id}/fireteams/options", ['flights' => false])
        ->assertOk()
        ->assertJsonPath('fireteams.flights', false)
        ->assertJsonFragment(['id' => $pilot->id, 'flight' => null, 'seat' => null]);

    expect(FlightSeat::query()->where('trooper_id', $pilot->id)->exists())->toBeTrue()
        ->and(AuditLogEntry::query()->where('action', 'fireteam.options_set')->count())->toBe(2);
});

it('lets the company enforce flights or fireteams, which a section cannot then change', function () {
    $co = flightCommander($this->company, 401);

    $this->actingAs($co)
        ->postJson("/rollcall/{$this->section->id}/fireteams/policy", ['show' => null, 'order' => null, 'sl_asl_lead' => false, 'flights' => false])
        ->assertOk()
        ->assertJsonPath('fireteams.flights', false)
        ->assertJsonPath('fireteams.company.flights', false);

    $this->actingAs($this->slUser)
        ->postJson("/rollcall/{$this->section->id}/fireteams/options", ['flights' => true])
        ->assertStatus(422)
        ->assertJsonPath('message', 'The company has set whether sections group by flights for every section, so a section cannot change it.');

    // A policy sent without `flights` leaves it as it is.
    $this->actingAs($co)
        ->postJson("/rollcall/{$this->section->id}/fireteams/policy", ['show' => true, 'order' => null, 'sl_asl_lead' => false])
        ->assertOk();

    expect(FireteamSetting::query()->where('unit_id', $this->company->id)->sole()->use_flights)->toBeFalse();
});

it('links a seat change in the audit log to the section\'s roll call', function () {
    $this->actingAs($this->slUser)->postJson("/rollcall/{$this->section->id}/flights", ['trooper_id' => $this->wing->id, 'flight' => 1, 'seat' => 2])->assertOk();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/settings/audit-log')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('entries.data.0.subject', 'Flight seat 1-2 for SGT Baker.Q, 1/1/A/ACD')
            ->where('entries.data.0.link', ['href' => "/rollcall/{$this->section->id}", 'label' => '1/1/A/ACD flights']));
});
