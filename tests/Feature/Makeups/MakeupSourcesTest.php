<?php

use App\Commands\Attendance\AttendanceMark;
use App\Commands\Attendance\InvalidAttendanceMarkException;
use App\Commands\Attendance\MakeupBasis;
use App\Commands\Attendance\MarkAttendance;
use App\Commands\Attendance\MarkAttendanceHandler;
use App\Commands\Units\AccountabilityRules;
use App\Models\Attendance;
use App\Models\AttendanceStatus;
use App\Models\CalendarEvent;
use App\Models\CrossSectionSighting;
use App\Models\Game;
use App\Models\MakeupCheck;
use App\Models\MakeupKind;
use App\Models\Trooper;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitAccountabilitySettingRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\MakeupEvidence;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

// #661: a make-up marked by hand says what it stands for, and is checked against the section's accountability options
// and the week's practices and events. The leader's word is enough (13DEC26): the servers only give a hint.
//
//   1-7 (plays Squad)
//     A/1-7 / 1/A/1-7 / 1/1/A/1-7 (the section), 2/1/A/1-7 (a sibling)
//   2-7 (plays Squad too) / B/2-7 / 1/B/2-7 / 1/1/B/2-7 (another battalion's section)

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-18 12:00:00', 'UTC'));
    $this->week = CarbonImmutable::parse('2026-11-14 00:00:00', 'UTC');

    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $regiment->id);
    $company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $this->battalion->id);
    $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $platoon->id);
    $this->sibling = $units->create(UnitType::Section, '2nd Section', '2/1/A/1-7', $platoon->id);
    $other = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $regiment->id);
    $otherCompany = $units->create(UnitType::Company, 'Bravo Company', 'B/2-7', $other->id);
    $otherPlatoon = $units->create(UnitType::Platoon, '1st Platoon', '1/B/2-7', $otherCompany->id);
    $this->far = $units->create(UnitType::Section, '1st Section', '1/1/B/2-7', $otherPlatoon->id);

    $this->squad = Game::factory()->create(['name' => 'Squad', 'event_tags' => ['SQUAD |'], 'event_calendars' => ['operation' => [15], 'class' => [20], 'ftx' => [25]]]);
    $units->setGame($this->battalion, $this->squad->id);
    $units->setGame($other, $this->squad->id);

    $this->leader = User::factory()->commanding($this->section)->create();
    $this->trooper = Trooper::factory()->create(['primary_section_id' => $this->section->id]);

    $this->operation = CalendarEvent::query()->create(['uid' => '1', 'calendar_id' => 15, 'title' => 'Operation Paper Trail', 'starts_at' => '2026-11-15 20:00:00', 'url' => 'https://7cav.us/events/1/']);
    $this->class = CalendarEvent::query()->create(['uid' => '2', 'calendar_id' => 20, 'title' => 'Basic Rifleman', 'starts_at' => '2026-11-16 01:00:00']);
    $this->lastWeek = CalendarEvent::query()->create(['uid' => '3', 'calendar_id' => 15, 'title' => 'Operation Old', 'starts_at' => '2026-11-08 20:00:00']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function msMarkMakeup(object $test, ?MakeupBasis $basis): void
{
    app(MarkAttendanceHandler::class)->handle($test->leader, new MarkAttendance(
        $test->section->id,
        $test->week->toDateTimeImmutable(),
        new AttendanceMark($test->trooper->id, AttendanceStatus::Makeup, makeup: $basis),
    ));
}

/** A trooper placed in each of `$units`, so the make-up picker lists them (it leaves out sections with nobody in them). */
function msFill(object ...$units): void
{
    foreach ($units as $unit) {
        Trooper::factory()->create(['primary_section_id' => $unit->id]);
    }
}

function msSetOptions(int $unitId, array $options): void
{
    app(UnitAccountabilitySettingRepository::class)->set($unitId, $options);
}

it('refuses a make-up marked by hand that does not say what it was', function () {
    expect(fn () => msMarkMakeup($this, null))->toThrow(InvalidAttendanceMarkException::class, 'A make-up marked by hand needs what it was');
    expect(Attendance::query()->count())->toBe(0);
});

it('checks the shape of what a make-up stands for', function () {
    expect(fn () => new MakeupBasis(MakeupKind::Practice))->toThrow(InvalidAttendanceMarkException::class, "Pick which section's practice")
        ->and(fn () => new MakeupBasis(MakeupKind::Operation))->toThrow(InvalidAttendanceMarkException::class, 'Pick the operation')
        ->and(fn () => new MakeupBasis(MakeupKind::ServerHour, note: '  '))->toThrow(InvalidAttendanceMarkException::class, 'Say which server')
        // A class needs how it was confirmed, and a graduation post its link.
        ->and(fn () => new MakeupBasis(MakeupKind::ClassType, eventId: 1))->toThrow(InvalidAttendanceMarkException::class, 'Confirm the class with S7')
        ->and(fn () => new MakeupBasis(MakeupKind::ClassType, eventId: 1, confirmed: 'graduation_post'))->toThrow(InvalidAttendanceMarkException::class, 'graduation post')
        ->and(fn () => new MakeupBasis(MakeupKind::ClassType, eventId: 1, confirmed: 'graduation_post', link: 'javascript:alert(1)'))->toThrow(InvalidAttendanceMarkException::class, 'graduation post')
        ->and(new MakeupBasis(MakeupKind::ClassType, note: 'Basic Rifleman', confirmed: 's7')->kind)->toBe(MakeupKind::ClassType);
});

it('writes what a make-up stands for with the mark, and keeps it in the make-up checks', function () {
    msMarkMakeup($this, new MakeupBasis(MakeupKind::Operation, eventId: $this->operation->id));

    $row = Attendance::query()->sole();
    $check = MakeupCheck::query()->sole();

    expect($row->status)->toBe(AttendanceStatus::Makeup)
        ->and($row->makeup_kind)->toBe(MakeupKind::Operation)
        ->and($row->makeup_event_id)->toBe($this->operation->id)
        ->and($row->makeup_marked_by)->toBe($this->leader->id)
        ->and($check->trooper_id)->toBe($this->trooper->id)
        ->and($check->section_id)->toBe($this->section->id)
        ->and($check->kind)->toBe(MakeupKind::Operation)
        ->and($check->marked_by)->toBe($this->leader->id);

    // Any other mark clears it from the row, never from the checks.
    app(MarkAttendanceHandler::class)->handle($this->leader, new MarkAttendance($this->section->id, $this->week->toDateTimeImmutable(), new AttendanceMark($this->trooper->id, AttendanceStatus::Missed)));

    expect(Attendance::query()->sole()->makeup_kind)->toBeNull()
        ->and(MakeupCheck::query()->count())->toBe(1);
});

it('refuses an event that is not one of the week, or not filed as the kind picked', function () {
    expect(fn () => msMarkMakeup($this, new MakeupBasis(MakeupKind::Operation, eventId: $this->lastWeek->id)))
        ->toThrow(InvalidAttendanceMarkException::class, "is not on 1/1/A/1-7's calendar for this week")
        ->and(fn () => msMarkMakeup($this, new MakeupBasis(MakeupKind::Operation, eventId: $this->class->id)))
        ->toThrow(InvalidAttendanceMarkException::class, '"Basic Rifleman" is not filed as an operation on the calendar. Pick it under S7 class.');
});

it('refuses a kind the section does not count, with the reason, and offers it greyed out', function () {
    // The battalion counts practices only.
    msSetOptions($this->battalion->id, [AccountabilityRules::SP_OWN_UNIT, AccountabilityRules::SP_BATTALION]);

    expect(fn () => msMarkMakeup($this, new MakeupBasis(MakeupKind::Operation, eventId: $this->operation->id)))
        ->toThrow(InvalidAttendanceMarkException::class, "1/1/A/1-7's accountability options don't count operations as make-ups.")
        ->and(fn () => msMarkMakeup($this, new MakeupBasis(MakeupKind::Practice, sectionId: $this->far->id)))
        ->toThrow(InvalidAttendanceMarkException::class, "don't count a practice at 1/1/B/2-7 as a make-up");

    msMarkMakeup($this, new MakeupBasis(MakeupKind::Practice, sectionId: $this->sibling->id));
    expect(Attendance::query()->sole()->makeup_section_id)->toBe($this->sibling->id);
    msFill($this->sibling, $this->far);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}?week=2026-11-14")
        ->assertInertia(fn (Assert $page) => $page
            ->where('makeupChoices.practices', [['sectionId' => $this->sibling->id, 'designation' => '2/1/A/1-7']])
            ->where('makeupChoices.kinds.1', ['kind' => 'operation', 'label' => 'Operation', 'allowed' => false, 'reason' => "1/1/A/1-7's accountability options don't count operations as make-ups."])
            ->where('makeupChoices.events.0.name', 'Operation Paper Trail')
            ->where('makeupChoices.events.0.kind', 'operation')
            ->has('makeupChoices.events', 2));
});

it('lists only sections of the trooper\'s own AO in the make-up picker unless the section ticks another game', function () {
    $units = app(UnitRepository::class);
    $reforger = Game::factory()->create(['name' => 'Reforger']);
    $company = $units->create(UnitType::Company, 'Delta Company', 'D/1-7', $this->battalion->id);
    $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/D/1-7', $company->id);
    $foreign = $units->create(UnitType::Section, '1st Section', '1/1/D/1-7', $platoon->id);
    $units->setGame($company, $reforger->id);
    msFill($this->sibling, $this->far, $foreign);

    $page = fn () => $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}?week=2026-11-14");

    // Nothing set anywhere: every Squad section, never the Reforger one.
    $page()->assertInertia(fn (Assert $page) => $page->where('makeupChoices.practices', [
        ['sectionId' => $this->sibling->id, 'designation' => '2/1/A/1-7'],
        ['sectionId' => $this->far->id, 'designation' => '1/1/B/2-7'],
    ]));

    // The section's own options tick another game: the Reforger section is offered too.
    msSetOptions($this->section->id, [AccountabilityRules::SP_OWN_UNIT, AccountabilityRules::SP_BATTALION, AccountabilityRules::SP_OTHER_GAME]);
    $page()->assertInertia(fn (Assert $page) => $page->where('makeupChoices.practices', [
        ['sectionId' => $this->sibling->id, 'designation' => '2/1/A/1-7'],
        ['sectionId' => $foreign->id, 'designation' => '1/1/D/1-7'],
    ]));
});

it('never lists a section with no game in the make-up picker, even with another game ticked', function () {
    $units = app(UnitRepository::class);
    $group = $units->create(UnitType::Company, 'Development Command', 'DEVCOM', null);
    $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/DEVCOM', $group->id);
    msFill($units->create(UnitType::Section, '1st Section', '1/1/DEVCOM', $platoon->id), $this->sibling, $this->far);

    $page = fn () => $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}?week=2026-11-14");
    $expected = [
        ['sectionId' => $this->sibling->id, 'designation' => '2/1/A/1-7'],
        ['sectionId' => $this->far->id, 'designation' => '1/1/B/2-7'],
    ];

    $page()->assertInertia(fn (Assert $page) => $page->where('makeupChoices.practices', $expected));

    msSetOptions($this->section->id, [AccountabilityRules::SP_OWN_UNIT, AccountabilityRules::SP_BATTALION, AccountabilityRules::SP_OTHER_GAME]);
    $page()->assertInertia(fn (Assert $page) => $page->where('makeupChoices.practices', [$expected[0]]));
});

it('leaves sections with nobody placed in them out of the make-up picker, but still takes a make-up marked at one', function () {
    $page = fn () => $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}?week=2026-11-14");

    // Nobody in either: nothing to pick, so the picker shows no section list.
    $page()->assertInertia(fn (Assert $page) => $page->where('makeupChoices.practices', []));

    // Someone placed in the other battalion's section: only it is listed.
    msFill($this->far);
    $page()->assertInertia(fn (Assert $page) => $page->where('makeupChoices.practices', [
        ['sectionId' => $this->far->id, 'designation' => '1/1/B/2-7'],
    ]));

    // The save check is unchanged: a make-up at a section emptied since (sent from an open page) still counts.
    msMarkMakeup($this, new MakeupBasis(MakeupKind::Practice, sectionId: $this->sibling->id));
    expect(Attendance::query()->sole()->makeup_section_id)->toBe($this->sibling->id);
});

it('counts operations and S7 classes on the default, so a battalion that sets options keeps them unless unticked', function () {
    expect(AccountabilityRules::defaultFor(UnitType::Section))->toContain(AccountabilityRules::OPERATION, AccountabilityRules::CLASS_TYPE);
});

it('never takes the section\'s own practice as a make-up', function () {
    expect(fn () => msMarkMakeup($this, new MakeupBasis(MakeupKind::Practice, sectionId: $this->section->id)))
        ->toThrow(InvalidAttendanceMarkException::class, 'is attendance, not a make-up');
});

it('says whether the game server saw the trooper at the practice the make-up names', function () {
    msMarkMakeup($this, new MakeupBasis(MakeupKind::Practice, sectionId: $this->sibling->id));
    $evidence = app(MakeupEvidence::class);
    $source = fn () => $evidence->forMark(Attendance::query()->sole(), $this->week);

    // The host practice was never read: nothing to compare.
    expect($source()['evidence'])->toBe(MakeupEvidence::UNKNOWN)
        ->and($source()['label'])->toBe('Practice at 2/1/A/1-7');

    $host = app(SectionPracticeRepository::class)->findOrCreate($this->sibling->id, $this->week);
    $host->forceFill(['captured_at' => '2026-11-16 20:00:00'])->save();
    expect(app(MakeupEvidence::class)->forMark(Attendance::query()->sole(), $this->week)['evidence'])->toBe(MakeupEvidence::NOT_SEEN);

    CrossSectionSighting::query()->create(['trooper_id' => $this->trooper->id, 'section_practice_id' => $host->id, 'week_start' => $this->week, 'source' => CrossSectionSighting::SOURCE_CAPTURE]);
    expect(app(MakeupEvidence::class)->forMark(Attendance::query()->sole(), $this->week)['evidence'])->toBe(MakeupEvidence::SEEN);
});

it('reads a hand-marked make-up from before 0.10.0 as no source recorded', function () {
    $practice = app(SectionPracticeRepository::class)->findOrCreate($this->section->id, $this->week);
    $row = Attendance::factory()->create(['trooper_id' => $this->trooper->id, 'section_practice_id' => $practice->id, 'status' => 'makeup', 'source' => 'manual']);

    expect(app(MakeupEvidence::class)->forMark($row, $this->week))->toMatchArray(['kind' => null, 'label' => 'No source recorded', 'evidence' => null]);
});

it('counts the make-ups the servers did not show, per trooper and per leader, for Admins only', function () {
    $leaderTrooper = Trooper::query()->where('cav_id', $this->leader->cav_id)->sole();
    $host = app(SectionPracticeRepository::class)->findOrCreate($this->sibling->id, $this->week);
    $host->forceFill(['captured_at' => '2026-11-16 20:00:00'])->save();

    msMarkMakeup($this, new MakeupBasis(MakeupKind::Practice, sectionId: $this->sibling->id));

    $this->actingAs($this->leader)->get('/settings/makeup-checks')->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get('/settings/makeup-checks')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Settings/MakeupChecks')
            ->where('weeks', 12)
            ->where('byTrooper.0.id', $this->trooper->id)
            ->where('byTrooper.0.notSeen', 1)
            ->where('byTrooper.0.share', 100)
            ->where('byLeader.0.id', $leaderTrooper->id)
            ->where('byLeader.0.total', 1)
            ->where('checks.0.what', 'Practice at 2/1/A/1-7')
            ->where('checks.0.evidence', MakeupEvidence::NOT_SEEN));
});
