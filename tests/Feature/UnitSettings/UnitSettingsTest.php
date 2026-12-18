<?php

use App\Models\Trooper;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Inertia\Testing\AssertableInertia as Assert;

// Unit settings (18DEC26): every setting a unit's leadership changes, on one page in the sidebar, where the roster's
// Admin view used to hold them. The sidebar item shows for whoever may change something; the picker lists the units
// they may change something on; the page opens on any unit in scope, read only where they may not.

beforeEach(function () {
    $units = app(UnitRepository::class);
    $this->regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->battalion = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $this->regiment->id);
    $this->company = $units->create(UnitType::Company, 'Alpha Company', 'A/2-7', $this->battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/2-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/2-7', $this->platoon->id);
    $this->sibling = $units->create(UnitType::Section, '2nd Section', '2/1/A/2-7', $this->platoon->id);
    $this->otherCompany = $units->create(UnitType::Company, 'Bravo Company', 'B/2-7', $this->battalion->id);
    $this->otherSection = $units->create(UnitType::Section, '1st Section', '1/1/B/2-7', $this->otherCompany->id);
    manUnits($this->section, $this->sibling, $this->otherSection);
});

it('shows Unit settings in the sidebar to a unit leader and battalion HQ staff, not to a trooper or during view as', function () {
    $sl = User::factory()->commanding($this->section)->create();
    $staff = User::factory()->create(['cav_id' => Trooper::factory()->create(['primary_section_id' => $this->battalion->id])->cav_id]);
    $trooper = User::factory()->create(['cav_id' => Trooper::factory()->create(['primary_section_id' => $this->section->id])->cav_id]);

    $shared = fn (User $user) => $this->actingAs($user)->get('/home')->viewData('page')['props']['canChangeUnitSettings'];

    expect($shared($sl))->toBeTrue()
        ->and($shared($staff))->toBeTrue()
        ->and($shared($trooper))->toBeFalse();

    $admin = User::factory()->admin()->serving()->create();
    $this->actingAs($admin)->post('/view-as', ['kind' => 'unit', 'id' => $this->section->id])->assertSessionHasNoErrors();
    expect($shared($admin))->toBeFalse();
});

it('opens on the unit the leader commands and lists only what they may change', function () {
    $co = User::factory()->commanding($this->company)->create();
    $sl = User::factory()->commanding($this->section)->create();

    $this->actingAs($co)->get('/unit-settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('UnitSettings')
        ->where('unit.id', $this->company->id)
        ->where('options', fn ($options) => collect($options)->pluck('id')->all() === [$this->company->id, $this->platoon->id, $this->section->id, $this->sibling->id]));

    $this->actingAs($sl)->get('/unit-settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('unit.id', $this->section->id)
        ->where('options', fn ($options) => collect($options)->pluck('id')->all() === [$this->section->id]));
});

it('gives battalion HQ staff the battalion and every unit under it, and refuses a unit outside the scope', function () {
    $staff = User::factory()->create(['cav_id' => Trooper::factory()->create(['primary_section_id' => $this->battalion->id])->cav_id]);

    $this->actingAs($staff)->get("/unit-settings/{$this->section->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('settings.accountability.canEdit', true)
        ->where('settings.accountability.kind', 'makeup')
        ->where('options', fn ($options) => collect($options)->pluck('id')->contains($this->otherSection->id)
            && collect($options)->first()['id'] === $this->battalion->id));

    $sl = User::factory()->commanding($this->section)->create();
    $this->actingAs($sl)->get("/unit-settings/{$this->otherSection->id}")->assertForbidden();
});

it('shows a leader what counts read only, and the company fireteam policy to its commander alone', function () {
    $sl = User::factory()->commanding($this->section)->create();
    $co = User::factory()->commanding($this->company)->create();

    $this->actingAs($sl)->get("/unit-settings/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
        ->where('settings.accountability.canEdit', false)
        ->where('settings.fireteamPolicy', null)
        ->where('can.editPatch', true)
        ->where('can.editGuidon', false));

    $this->actingAs($co)->get("/unit-settings/{$this->company->id}")->assertInertia(fn (Assert $page) => $page
        ->where('settings.fireteamPolicy.id', $this->company->id)
        ->where('settings.fireteamPolicy.sectionId', $this->section->id)
        ->where('settings.fireteamPolicy.flights', null)
        ->where('can.editGuidon', true));

    // The policy saves through the roll call's route, by way of that section.
    $this->actingAs($co)->postJson("/rollcall/{$this->section->id}/fireteams/policy", ['show' => true, 'order' => null, 'sl_asl_lead' => false, 'flights' => false])
        ->assertOk()->assertJsonPath('fireteams.company.show', true)->assertJsonPath('fireteams.company.flights', false);
    $this->actingAs($co)->get("/unit-settings/{$this->company->id}")->assertInertia(fn (Assert $page) => $page
        ->where('settings.fireteamPolicy.show', true)
        ->where('settings.fireteamPolicy.flights', false));
});

it('sends the old roster Admin view to Unit settings, and links it from the roster', function () {
    $sl = User::factory()->commanding($this->section)->create();
    $this->actingAs($sl)->get("/roster/{$this->section->id}?view=admin")->assertRedirect("/unit-settings/{$this->section->id}");
    $this->actingAs($sl)->get("/roster/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
        ->where('can.settings', true)
        ->missing('accountability')
        ->missing('patch'));
});
