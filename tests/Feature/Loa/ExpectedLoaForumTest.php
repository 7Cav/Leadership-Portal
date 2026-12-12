<?php

use App\Models\LoaForum;
use App\Models\Trooper;
use App\Models\UnitKind;
use App\Models\UnitType;
use App\Repositories\UnitRepository;
use App\Sync\Loa\ExpectedLoaForum;

// 11DEC26: the LOA forum a trooper's primary billet belongs in. A line battalion's (1-7, 2-7, 3-7, the ACD) for anyone
// placed under it; the Regimental forum for everyone whose primary billet is off those battalions.
//
// Regiment ─┬─ 2-7 ─ B/2-7 ─ 1/B/2-7 ─ 2/1/B/2-7
//           ├─ ACD ─ B/ACD
//           ├─ DEVCOM
//           ├─ S1 (staff), ELOA, Reservists
beforeEach(function () {
    $units = app(UnitRepository::class);
    $this->regiment = $units->create(UnitType::Regiment, '7th Cavalry', '7CAV', null);
    $this->second = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $this->regiment->id);
    $company = $units->create(UnitType::Company, 'Bravo Company', 'B/2-7', $this->second->id);
    $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/B/2-7', $company->id);
    $this->section = $units->create(UnitType::Section, '2nd Section', '2/1/B/2-7', $platoon->id);
    $acd = $units->create(UnitType::Battalion, 'Auxiliary Combat Division', 'ACD', $this->regiment->id);
    $this->baker = $units->create(UnitType::Company, 'Baker Company', 'B/ACD', $acd->id);
    $this->devcom = $units->create(UnitType::Battalion, 'Development Command', 'DEVCOM', $this->regiment->id);
    $this->staff = $units->create(UnitType::Group, 'S1', 'S1', $this->regiment->id, UnitKind::Staff);
    $this->eloa = $units->create(UnitType::Group, 'ELOA', 'ELOA', $this->regiment->id, UnitKind::Eloa);
    $this->reserve = $units->create(UnitType::Group, 'Reservists', 'RES', $this->regiment->id, UnitKind::Reserve);
});

function expectedForumOf(Trooper $trooper): ?LoaForum
{
    return app(ExpectedLoaForum::class)->forTroopers([$trooper->id])[$trooper->id] ?? null;
}

it('expects the forum of the line battalion above the trooper\'s unit', function (string $unit, LoaForum $forum) {
    expect(expectedForumOf(Trooper::factory()->create(['primary_section_id' => $this->{$unit}->id])))->toBe($forum);
})->with([
    'a section of 2-7' => ['section', LoaForum::SecondBattalion],
    'the 2-7 HQ' => ['second', LoaForum::SecondBattalion],
    'an ACD company' => ['baker', LoaForum::Acd],
]);

it('expects the Regimental forum for a primary billet off the line battalions', function (string $unit) {
    expect(expectedForumOf(Trooper::factory()->create(['primary_section_id' => $this->{$unit}->id])))->toBe(LoaForum::Regimental);
})->with(['regiment', 'devcom', 'staff', 'reserve']);

it('judges a trooper on ELOA by the line unit they left', function () {
    $trooper = Trooper::factory()->create(['primary_section_id' => $this->eloa->id, 'last_line_unit_id' => $this->section->id]);

    expect(expectedForumOf($trooper))->toBe(LoaForum::SecondBattalion);
});

it('expects nothing for a trooper placed nowhere, or in a unit no longer in the tree', function () {
    $nowhere = Trooper::factory()->create(['primary_section_id' => null]);
    $gone = Trooper::factory()->create(['primary_section_id' => $this->section->id]);
    app(UnitRepository::class)->setDeactivated($this->second, now(), null);

    expect(app(ExpectedLoaForum::class)->forTroopers([$nowhere->id, $gone->id]))->toBe([]);
});
