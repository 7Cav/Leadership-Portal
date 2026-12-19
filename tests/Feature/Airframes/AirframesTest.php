<?php

use App\Models\AirframeList;
use App\Models\AuditLogEntry;
use App\Models\Game;
use App\Models\PortalRoleGrant;
use App\Models\Trooper;
use App\Models\TrooperAirframe;
use App\Models\UnitArms;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use App\Rollcall\IcsMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

// Airframes and vehicles (17DEC26): a company's or platoon's leadership keeps a list of approved airframes or vehicles
// where the unit flies or drives (ticked aviation, armor or combined arms, or plays DCS, 19DEC26); the section leaders
// under it pick one per trooper on the roll call, which `{{airframe}}` prints.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $units = app(UnitRepository::class);
    $this->company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', null);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $this->platoon->id);
    $this->otherSection = $units->create(UnitType::Section, '2nd Section', '2/1/A/1-7', $this->platoon->id);

    $this->platoonLeader = User::factory()->commanding($this->platoon)->create();
    $this->sectionLeader = User::factory()->commanding($this->section)->create();
    $this->trooper = Trooper::factory()->create(['username' => 'Lindalen.S']);
    $this->trooper->forceFill(['primary_section_id' => $this->section->id])->save();
    $this->elsewhere = Trooper::factory()->create(['username' => 'Rothaar.B']);
    $this->elsewhere->forceFill(['primary_section_id' => $this->otherSection->id])->save();
});

function saveAirframeList(User $user, int $unitId, array $items, string $kind = 'airframe')
{
    return test()->actingAs($user)->postJson("/roster/{$unitId}/airframes", ['kind' => $kind, 'items' => $items]);
}

function pickAirframe(User $user, int $sectionId, int $trooperId, ?string $airframe)
{
    return test()->actingAs($user)->postJson("/rollcall/{$sectionId}/airframes", ['trooper_id' => $trooperId, 'airframe' => $airframe]);
}

it('lets platoon leadership keep a list: trimmed, each name once whatever its case, in order, and audited', function () {
    saveAirframeList($this->platoonLeader, $this->platoon->id, ['  F-15E ', 'f-15e', '', 'F-16C   Viper'])
        ->assertOk()
        ->assertJsonPath('airframes.own', ['kind' => 'airframe', 'items' => ['F-15E', 'F-16C Viper']])
        ->assertJsonPath('airframes.canEdit', true);

    expect(AirframeList::query()->sole()->items)->toBe(['F-15E', 'F-16C Viper'])
        ->and(AuditLogEntry::query()->where('action', 'airframe_list.set')->count())->toBe(1);

    // Saving the same list again changes nothing and logs nothing.
    saveAirframeList($this->platoonLeader, $this->platoon->id, ['F-15E', 'F-16C Viper'])->assertOk();
    expect(AuditLogEntry::query()->where('action', 'airframe_list.set')->count())->toBe(1);
});

it('refuses a section leader the platoon list, a section a list of its own, and a staff grant holder any list', function () {
    saveAirframeList($this->sectionLeader, $this->platoon->id, ['F-15E'])->assertForbidden();
    saveAirframeList($this->sectionLeader, $this->section->id, ['F-15E'])->assertStatus(422)
        ->assertJsonPath('message', 'A section uses the list of its platoon or the unit above it. Set the list there.');

    $staff = User::factory()->serving()->create();
    PortalRoleGrant::factory()->create(['user_id' => $staff->id, 'unit_id' => $this->platoon->id]);
    saveAirframeList($staff, $this->platoon->id, ['F-15E'])->assertForbidden();
    // One answer for a unit that does not exist.
    saveAirframeList($this->platoonLeader, 999999, ['F-15E'])->assertForbidden();

    expect(AirframeList::query()->count())->toBe(0);
});

it('refuses a name or a list that is too long', function () {
    saveAirframeList($this->platoonLeader, $this->platoon->id, [str_repeat('A', 41)])->assertStatus(422);
    saveAirframeList($this->platoonLeader, $this->platoon->id, array_map(fn ($n) => "Airframe {$n}", range(1, 41)))->assertStatus(422);

    expect(AirframeList::query()->count())->toBe(0);
});

it('gives a section the nearest list above it, and a platoon list wins over the company one', function () {
    $co = User::factory()->commanding($this->company)->create();
    saveAirframeList($co, $this->company->id, ['M1A2 Abrams'], 'vehicle')->assertOk();

    $this->actingAs($this->sectionLeader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn ($page) => $page->where('airframes', [
            'kind' => 'vehicle', 'label' => 'Vehicle', 'options' => ['M1A2 Abrams'],
            'owner' => ['id' => $this->company->id, 'designation' => 'A/1-7'], 'canEdit' => true,
        ]));

    saveAirframeList($this->platoonLeader, $this->platoon->id, ['AH-64D'])->assertOk()
        // The platoon's Admin tab names the list it would use without its own.
        ->assertJsonPath('airframes.inherited', ['kind' => 'vehicle', 'items' => ['M1A2 Abrams'], 'from' => 'A/1-7']);

    $this->actingAs($this->sectionLeader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn ($page) => $page->where('airframes.options', ['AH-64D'])->where('airframes.label', 'Airframe'));

    // An empty list removes the platoon's own, so the company's applies again.
    saveAirframeList($this->platoonLeader, $this->platoon->id, [])->assertOk()->assertJsonPath('airframes.own', null);
    expect(AuditLogEntry::query()->where('action', 'airframe_list.removed')->count())->toBe(1);
});

it('sends no airframes where no unit up the chain keeps a list', function () {
    $this->actingAs($this->sectionLeader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn ($page) => $page->where('airframes', null));
});

it('lets the section leader pick from the list, prints it on the row, and logs each change', function () {
    saveAirframeList($this->platoonLeader, $this->platoon->id, ['F-15E', 'F-16C'])->assertOk();

    pickAirframe($this->sectionLeader, $this->section->id, $this->trooper->id, 'F-15E')
        ->assertOk()
        ->assertExactJson(['trooperId' => $this->trooper->id, 'airframe' => 'F-15E']);

    $this->actingAs($this->sectionLeader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn ($page) => expect(collect($page->toArray()['props']['troopers'])->firstWhere('id', $this->trooper->id)['airframe'])->toBe('F-15E') && true);

    // The same pick again is not logged; a clear is.
    pickAirframe($this->sectionLeader, $this->section->id, $this->trooper->id, 'F-15E')->assertOk();
    pickAirframe($this->sectionLeader, $this->section->id, $this->trooper->id, null)->assertOk()->assertJsonPath('airframe', null);

    expect(AuditLogEntry::query()->where('action', 'airframe.set')->count())->toBe(2)
        ->and(TrooperAirframe::query()->sole()->name)->toBeNull();
});

it('refuses a name not on the list, a trooper from another section, and a leader of another section', function () {
    saveAirframeList($this->platoonLeader, $this->platoon->id, ['F-15E'])->assertOk();

    pickAirframe($this->sectionLeader, $this->section->id, $this->trooper->id, 'A-10C')->assertStatus(422);
    pickAirframe($this->sectionLeader, $this->section->id, $this->elsewhere->id, 'F-15E')->assertStatus(422);
    pickAirframe($this->sectionLeader, $this->otherSection->id, $this->elsewhere->id, 'F-15E')->assertForbidden();
    // Platoon leadership commands every section under it.
    pickAirframe($this->platoonLeader, $this->otherSection->id, $this->elsewhere->id, 'F-15E')->assertOk();

    expect(TrooperAirframe::query()->pluck('name', 'trooper_id')->all())->toBe([$this->elsewhere->id => 'F-15E']);
});

it('refuses a pick where the section has no list', function () {
    pickAirframe($this->sectionLeader, $this->section->id, $this->trooper->id, 'F-15E')->assertStatus(422)
        ->assertJsonPath('message', 'This section has no approved airframes or vehicles. Its platoon or company leadership can add them on Unit settings.');
});

it('keeps a pick that later leaves the list', function () {
    saveAirframeList($this->platoonLeader, $this->platoon->id, ['F-15E', 'F-16C'])->assertOk();
    pickAirframe($this->sectionLeader, $this->section->id, $this->trooper->id, 'F-16C')->assertOk();
    saveAirframeList($this->platoonLeader, $this->platoon->id, ['F-15E'])->assertOk();

    $this->actingAs($this->sectionLeader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn ($page) => expect(collect($page->toArray()['props']['troopers'])->firstWhere('id', $this->trooper->id)['airframe'])->toBe('F-16C') && true);
});

function tickArms(User $user, int $unitId, bool $aviation = false, bool $armor = false, bool $combinedArms = false)
{
    return test()->actingAs($user)->postJson("/roster/{$unitId}/arms", ['aviation' => $aviation, 'armor' => $armor, 'combined_arms' => $combinedArms]);
}

it('shows the list on Unit settings only to whoever commands a company or platoon that flies or drives', function () {
    // Nothing ticked and no DCS: the platoon gets the ticks, not the list.
    $this->actingAs($this->platoonLeader)->get("/unit-settings/{$this->platoon->id}")
        ->assertInertia(fn ($page) => $page->component('UnitSettings')
            ->where('settings.airframes', null)
            ->where('settings.arms', ['aviation' => false, 'armor' => false, 'combinedArms' => false, 'inherited' => null, 'dcs' => false, 'canEdit' => true]));

    // Ticked aviation, the platoon keeps a list, and the save answers it at once.
    tickArms($this->platoonLeader, $this->platoon->id, aviation: true)->assertOk()
        ->assertJsonPath('arms.aviation', true)
        ->assertJsonPath('airframes', ['own' => null, 'inherited' => null, 'canEdit' => true]);
    $this->actingAs($this->platoonLeader)->get("/unit-settings/{$this->platoon->id}")
        ->assertInertia(fn ($page) => $page->where('settings.airframes', ['own' => null, 'inherited' => null, 'canEdit' => true]));

    // A section has neither.
    $this->actingAs($this->sectionLeader)->get("/unit-settings/{$this->section->id}")
        ->assertInertia(fn ($page) => $page->where('settings.airframes', null)->where('settings.arms', null));
});

it('gives the platoons under a ticked company the list too, and names the company', function () {
    $co = User::factory()->commanding($this->company)->create();
    tickArms($co, $this->company->id, armor: true, combinedArms: true)->assertOk();

    $this->actingAs($this->platoonLeader)->get("/unit-settings/{$this->platoon->id}")
        ->assertInertia(fn ($page) => $page
            ->where('settings.arms.inherited', ['aviation' => false, 'armor' => true, 'combinedArms' => true, 'from' => 'A/1-7'])
            ->where('settings.airframes.canEdit', true));
});

it('counts a unit that plays DCS as flying without a tick', function () {
    $dcs = Game::factory()->create(['name' => 'DCS World', 'abbreviation' => 'ZDCS']);
    app(UnitRepository::class)->setGame($this->company, $dcs->id);

    $this->actingAs($this->platoonLeader)->get("/unit-settings/{$this->platoon->id}")
        ->assertInertia(fn ($page) => $page->where('settings.arms.dcs', true)->where('settings.airframes.canEdit', true));
});

it('audits a tick once, and refuses it on a section, a battalion or to a section leader', function () {
    tickArms($this->platoonLeader, $this->platoon->id, aviation: true)->assertOk();
    tickArms($this->platoonLeader, $this->platoon->id, aviation: true)->assertOk();
    expect(AuditLogEntry::query()->where('action', 'unit_arms.set')->count())->toBe(1)
        ->and(UnitArms::query()->sole()->only(['aviation', 'armor', 'combined_arms']))->toBe(['aviation' => true, 'armor' => false, 'combined_arms' => false]);

    // Unticking every arm is a change too; the list it gave stays until its leadership removes it.
    saveAirframeList($this->platoonLeader, $this->platoon->id, ['AH-64D'])->assertOk();
    tickArms($this->platoonLeader, $this->platoon->id)->assertOk()->assertJsonPath('airframes.own.items', ['AH-64D']);
    expect(AuditLogEntry::query()->where('action', 'unit_arms.set')->count())->toBe(2);

    tickArms($this->sectionLeader, $this->platoon->id, aviation: true)->assertForbidden();
    tickArms($this->sectionLeader, $this->section->id, aviation: true)->assertStatus(422)
        ->assertJsonPath('message', 'Aviation, armor and combined arms are ticked on a company or a platoon.');
    tickArms($this->platoonLeader, 999999, aviation: true)->assertForbidden();
    $this->actingAs($this->platoonLeader)->postJson("/roster/{$this->platoon->id}/arms", ['aviation' => 'yes'])->assertStatus(422);
});

it('keeps the list off a battalion and the regiment, yet lets an old list there be removed', function () {
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7Cav', null);
    $battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $regiment->id);
    $this->company->forceFill(['parent_id' => $battalion->id])->save();

    $rhq = User::factory()->commanding($regiment)->create();
    $bhq = User::factory()->commanding($battalion)->create();

    $this->actingAs($rhq)->get("/unit-settings/{$regiment->id}")->assertInertia(fn ($page) => $page->where('settings.airframes', null));
    $this->actingAs($bhq)->get("/unit-settings/{$battalion->id}")->assertInertia(fn ($page) => $page->where('settings.airframes', null)->where('settings.arms', null));
    tickArms($bhq, $battalion->id, aviation: true)->assertStatus(422);

    saveAirframeList($bhq, $battalion->id, ['AH-64D'])->assertStatus(422)
        ->assertJsonPath('message', 'Approved airframes and vehicles are kept by a company or a platoon. Set the list there.');

    // A list kept from before still shows, so its leadership can take it off.
    AirframeList::query()->create(['unit_id' => $battalion->id, 'kind' => 'airframe', 'items' => ['AH-64D']]);
    $this->actingAs($bhq)->get("/unit-settings/{$battalion->id}")
        ->assertInertia(fn ($page) => $page->where('settings.airframes.own', ['kind' => 'airframe', 'items' => ['AH-64D']]));
    saveAirframeList($bhq, $battalion->id, [])->assertOk()->assertJsonPath('airframes.own', null);
    expect(AirframeList::query()->count())->toBe(0);
});

it('fills {{airframe}} and {{vehicle}} in the ICS message', function () {
    expect(IcsMessage::render('{{airframe}}/{{vehicle}}', $this->trooper, $this->section, $this->platoon, 'SGT Vasquez.R', airframe: 'F-15E'))->toBe('F-15E/F-15E')
        ->and(IcsMessage::render('[{{airframe}}]', $this->trooper, $this->section, $this->platoon, 'SGT Vasquez.R'))->toBe('[]')
        ->and(IcsMessage::problem('Fly the {{airframe}}'))->toBeNull();
});

it('describes the changes in the audit log', function () {
    saveAirframeList($this->platoonLeader, $this->platoon->id, ['F-15E'])->assertOk();
    pickAirframe($this->sectionLeader, $this->section->id, $this->trooper->id, 'F-15E')->assertOk();

    $list = AuditLogEntry::query()->where('action', 'airframe_list.set')->sole();
    $pick = AuditLogEntry::query()->where('action', 'airframe.set')->sole();

    expect($list->details['subject'])->toBe('Approved airframes and vehicles 1/A/1-7')
        ->and($list->details['changes'])->toBe([
            ['field' => 'Kind', 'from' => 'none', 'to' => 'Airframe'],
            ['field' => 'Approved', 'from' => 'none', 'to' => 'F-15E'],
        ])
        ->and($pick->details['subject'])->toContain('Lindalen.S')
        ->and($pick->details['changes'])->toBe([['field' => 'Airframe or vehicle', 'from' => 'none', 'to' => 'F-15E']]);
});
