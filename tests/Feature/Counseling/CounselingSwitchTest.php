<?php

use App\Models\CounselingRecord;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/fixture.php';

// Counseling is outside the scope S6 HQ set for the portal, so it is switched off unless COUNSELING_ENABLED is on: the
// panel, every counseling route and its guide are hidden, and the records already filed are kept.

beforeEach(function () {
    Storage::fake('counseling');
    $this->tree = counselingTree();
    $this->rifleman = $this->tree['rifleman'];
    $this->record = CounselingRecord::factory()->create([
        'trooper_id' => $this->rifleman->id,
        'type' => 'dcs',
        'counseled_on' => now('UTC')->subDays(3)->toDateString(),
        'issued_by' => $this->tree['users']['pl']->id,
        'issuer_unit_id' => $this->tree['units']['platoon']->id,
    ]);
    config(['portal.counseling' => false]);
});

it('sends no counseling panel on the trooper page while counseling is off', function () {
    $props = $this->actingAs($this->tree['users']['pl'])
        ->get(route('troopers.show', $this->rifleman->id))
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['counseling'])->toBeNull();
});

it('answers 404 on every counseling route while counseling is off, and keeps the records', function () {
    $as = $this->actingAs($this->tree['users']['pl']);

    $as->post(route('counseling.store', $this->rifleman->id), ['type' => 'dcs'])->assertNotFound();
    $as->postJson(route('counseling.preview', $this->rifleman->id), ['type' => 'dcs'])->assertNotFound();
    $as->patch(route('counseling.update', $this->record->id), ['reason' => 'x'])->assertNotFound();
    $as->delete(route('counseling.destroy', $this->record->id))->assertNotFound();
    $as->post(route('counseling.overturn', $this->record->id), ['reason' => 'x'])->assertNotFound();
    $as->post(route('counseling.appeal', $this->record->id), ['statement' => 'x'])->assertNotFound();
    $as->get(route('counseling.document', $this->record->id))->assertNotFound();

    expect(CounselingRecord::query()->whereKey($this->record->id)->exists())->toBeTrue();
});

it('brings the panel back as it was once counseling is switched on', function () {
    config(['portal.counseling' => true]);

    $props = $this->actingAs($this->tree['users']['pl'])
        ->get(route('troopers.show', $this->rifleman->id))
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['counseling']['records'])->toHaveCount(1);
});
