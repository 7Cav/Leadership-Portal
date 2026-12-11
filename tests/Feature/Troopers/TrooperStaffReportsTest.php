<?php

use App\Models\StaffReport;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;

// The trooper page carries what the roster's trooper Sheet showed for line HQ staff (Story 10.10 review findings):
// their staff report weeks and "x of y met". "Now" is Thursday 2026-10-08, so the running Cav week starts Saturday
// 2026-10-03 and is the last of the 20 history weeks (index 19).

function staffPageReport(Trooper $trooper, Unit $hq, int $back, bool $attended, array $sections = []): StaffReport
{
    $week = CarbonImmutable::parse('2026-10-03 00:00:00', 'UTC')->subWeeks($back);

    return StaffReport::query()->create([
        'trooper_id' => $trooper->id,
        'unit_id' => $hq->id,
        'week_start' => $week,
        'attended' => $attended,
        'practice_type' => $attended ? 'sp' : null,
        'practices' => array_map(fn (Unit $s) => ['section_id' => $s->id, 'section' => $s->callsign], $sections),
        'presence_type' => 'public_server',
        'sent_at' => $week->addDays(6),
    ]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-08 12:00:00', 'UTC'));
    $units = app(UnitRepository::class);

    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $regiment->id);
    $this->company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $battalion->id);
    $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $platoon->id);
    $this->admin = User::factory()->admin()->create();
    config(['portal.staff_reports_start' => '2026-01-03']);
});

it('sends a company HQ staff member\'s staff report weeks and summary to their page', function () {
    $xo = Trooper::factory()->create(['tis' => '2020-01-01']);
    $xo->forceFill(['primary_section_id' => $this->company->id])->save();
    staffPageReport($xo, $this->company, 1, true, [$this->section]);
    staffPageReport($xo, $this->company, 2, false);

    $staff = $this->actingAs($this->admin)->get(route('troopers.show', $xo))->assertOk()->viewData('page')['props']['staff'];

    expect($staff['weeks'])->toHaveCount(20)
        ->and($staff['weeks'][19])->toMatchArray(['state' => 'open', 'hq' => 'A/1-7', 'sent' => false])
        ->and($staff['weeks'][18])->toMatchArray(['state' => 'met', 'sent' => true])
        ->and($staff['weeks'][17]['state'])->toBe('short')
        ->and($staff['weeks'][16]['state'])->toBe('notSent')
        ->and($staff['reports'])->toBe(['met' => 1, 'due' => 4, 'weeks' => 4]);
});

it('sends no staff record for a section trooper', function () {
    $trooper = Trooper::factory()->create(['tis' => '2020-01-01']);
    $trooper->forceFill(['primary_section_id' => $this->section->id])->save();

    expect($this->actingAs($this->admin)->get(route('troopers.show', $trooper))->assertOk()->viewData('page')['props']['staff'])->toBeNull();
});
