<?php

use App\Commands\StaffPractices\RecordStaffPractice;
use App\Commands\StaffPractices\RecordStaffPracticeHandler;
use App\Commands\StaffReports\SendStaffReport;
use App\Commands\StaffReports\SendStaffReportHandler;
use App\Models\CalendarEvent;
use App\Models\PracticeCapturePlayer;
use App\Models\StaffReport;
use App\Models\SyncRun;
use App\Models\Trooper;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\WeekEvents;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../StaffPractices/fixture.php';

// The staff report page, who reads it, how the staff member reaches it (the sidebar and Home), and
// how a platoon's or company's report shows whether its HQ staff sent theirs.

beforeEach(function () {
    everyPracticeHeld();
    $this->tree = staffPracticeTree();
    $this->psg = $this->tree['troopers']['psg'];
    $this->host = $this->tree['units']['host'];
    // The Saturday after the fixture's week: it has ended and its report is due tonight.
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-10 12:00:00', 'UTC'));
    $this->url = route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-03']);
});

function sendOwnStaffReport(User $user, Trooper $trooper, bool $attended, array $sectionIds, string $week = '2026-10-03'): StaffReport
{
    return app(SendStaffReportHandler::class)->handle($user, new SendStaffReport($trooper->id, CarbonImmutable::parse($week, 'UTC'), $attended, $sectionIds, presenceType: 'none'));
}

function pageTrooperOf(User $user): Trooper
{
    return Trooper::query()->where('cav_id', $user->cav_id)->sole();
}

it('opens the viewer\'s own report on the running week, even while last week\'s is owed', function () {
    $this->actingAs($this->tree['users']['psg'])->get('/staff-report')
        ->assertRedirect(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-10']));
});

it('offers the staff member the picker, their own platoon\'s sections only, with the week\'s entries ticked and the game server\'s hint', function () {
    app(RecordStaffPracticeHandler::class)->handle($this->tree['users']['pl'], new RecordStaffPractice($this->psg->id, $this->host->id, CarbonImmutable::parse('2026-10-03', 'UTC')));
    $practice = app(SectionPracticeRepository::class)->findOrCreate($this->tree['units']['other']->id, CarbonImmutable::parse('2026-10-03', 'UTC'));
    PracticeCapturePlayer::query()->create(['section_practice_id' => $practice->id, 'game_id' => game('hll')->id, 'player_name' => 'Brandt', 'platform_id' => '76561190000000020', 'trooper_id' => $this->psg->id]);
    // A section in another platoon, with someone in it.
    $platoon2 = app(UnitRepository::class)->create(UnitType::Platoon, '2nd Platoon', '2/A/1-7', $this->tree['units']['company']->id);
    $far = app(UnitRepository::class)->create(UnitType::Section, '1st Section', '1/2/A/1-7', $platoon2->id);
    Trooper::factory()->create(['primary_section_id' => $far->id]);
    Trooper::factory()->create(['primary_section_id' => $this->tree['units']['other']->id]);

    $this->actingAs($this->tree['users']['psg'])->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('StaffReport')
        ->where('self', true)
        ->where('canSend', true)
        ->where('report', null)
        ->where('hq.label', '1/A/1-7')
        ->where('week.due', '2026-10-10T23:59:00+00:00')
        ->where('entries.0.sectionId', $this->host->id)
        ->where('entries.0.enteredBy', 'Mercer.J')
        ->where('entries.0.selfReported', false)
        ->where('seen', [$this->tree['units']['other']->id])
        ->where('sections', [
            ['id' => $this->host->id, 'label' => '1/1/A/1-7', 'own' => true, 'group' => '1/A/1-7', 'platoon' => '1/A/1-7', 'held' => 'held'],
            ['id' => $this->tree['units']['other']->id, 'label' => '2/1/A/1-7', 'own' => true, 'group' => '1/A/1-7', 'platoon' => '1/A/1-7', 'held' => 'held'],
        ]));
});

it('lists a company HQ\'s sections in order of battle, not by name', function () {
    $platoon2 = app(UnitRepository::class)->create(UnitType::Platoon, '2nd Platoon', '2/A/1-7', $this->tree['units']['company']->id);
    // Created in the order of battle; by name "10/2/A/1-7" would sort before "9/2/A/1-7".
    $ninth = app(UnitRepository::class)->create(UnitType::Section, '9th Section', '9/2/A/1-7', $platoon2->id);
    $tenth = app(UnitRepository::class)->create(UnitType::Section, '10th Section', '10/2/A/1-7', $platoon2->id);
    Trooper::factory()->create(['primary_section_id' => $ninth->id]);
    Trooper::factory()->create(['primary_section_id' => $tenth->id]);
    $co = pageTrooperOf($this->tree['users']['co']);

    $this->actingAs($this->tree['users']['co'])->get(route('staff-report.show', ['trooper' => $co->id, 'week' => '2026-10-03']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sections', fn ($sections) => collect($sections)->where('platoon', '2/A/1-7')->pluck('label')->values()->all() === ['9/2/A/1-7', '10/2/A/1-7']));
});

it('lists a battalion HQ\'s platoons by company letter and platoon, and none outside the battalion, whatever order they were created in', function () {
    $units = app(UnitRepository::class);
    $battalion = $this->tree['units']['battalion'];
    $regiment = $this->tree['units']['regiment'];
    // Created the way an org sync might: companies and battalions out of order.
    $companies = [];
    foreach (['F', 'D', 'C', 'E', 'B'] as $letter) {
        $companies[$letter] = $units->create(UnitType::Company, "{$letter} Company", "{$letter}/1-7", $battalion->id);
    }
    $devcom = $units->create(UnitType::Battalion, 'Development Command', 'DEVCOM', $regiment->id);
    $second = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $regiment->id);
    $platoons = [
        ['1/F/1-7', $companies['F']], ['9/D/DEVCOM', $units->create(UnitType::Company, 'D Company', 'D/DEVCOM', $devcom->id)],
        ['1/E/1-7', $companies['E']], ['2/D/1-7', $companies['D']], ['1/D/1-7', $companies['D']], ['2/C/1-7', $companies['C']],
        ['1/A/2-7', $units->create(UnitType::Company, 'A Company', 'A/2-7', $second->id)], ['1/B/1-7', $companies['B']],
        ['2/A/1-7', $this->tree['units']['company']],
    ];
    foreach ($platoons as [$callsign, $company]) {
        $platoon = $units->create(UnitType::Platoon, 'Platoon', $callsign, $company->id);
        Trooper::factory()->create(['primary_section_id' => $units->create(UnitType::Section, 'Section', "1/{$callsign}", $platoon->id)->id]);
    }

    $bnStaff = Trooper::factory()->create(['primary_section_id' => $battalion->id]);
    $bnUser = User::factory()->create(['cav_id' => $bnStaff->cav_id]);

    $this->actingAs($bnUser)->get(route('staff-report.show', ['trooper' => $bnStaff->id, 'week' => '2026-10-03']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sections', fn ($sections) => collect($sections)->pluck('platoon')->unique()->values()->all() === [
            '1/A/1-7', '2/A/1-7', '1/B/1-7', '2/C/1-7', '1/D/1-7', '2/D/1-7', '1/E/1-7', '1/F/1-7',
        ]));
});

it('sends from the page and reads back as sent, editable until its deadline', function () {
    $this->actingAs($this->tree['users']['psg'])
        ->post($this->url, ['presence_type' => 'none', 'attended' => true, 'section_ids' => [$this->host->id]])
        ->assertRedirect($this->url);

    $this->actingAs($this->tree['users']['psg'])->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canSend', false)
        ->where('report.attended', true)
        ->where('report.practices', [['sectionId' => $this->host->id, 'section' => '1/1/A/1-7', 'own' => true]])
        // Sent, but still inside its edit window: the picker stays for an edit.
        ->where('canEdit', true)
        ->where('sections', fn ($sections) => collect($sections)->isNotEmpty()));
});

it('turns a refusal into a message on its field', function () {
    $this->actingAs($this->tree['users']['psg'])
        ->post($this->url, ['presence_type' => 'none', 'attended' => true, 'section_ids' => []])
        ->assertSessionHasErrors(['section_ids' => 'Pick at least one section practice you attended, or answer No.']);

    $this->actingAs($this->tree['users']['psg'])
        ->post($this->url, ['section_ids' => []])
        ->assertSessionHasErrors('attended');

    expect(StaffReport::query()->count())->toBe(0);
});

it('lets the staff member, the chain above their HQ, a read grant there and Admins read it, and nobody else', function (string $viewer, bool $reads) {
    sendOwnStaffReport($this->tree['users']['psg'], $this->psg, false, []);

    $response = $this->actingAs($this->tree['users'][$viewer])->get($this->url);
    $reads ? $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('report.attended', false)->where('canSend', false))
        : $response->assertNotFound();
})->with([
    'the staff member' => ['psg', true],
    'the company commander above the platoon HQ' => ['co', true],
    'a staff grant on the company' => ['grant', true],
    'an Admin' => ['admin', true],
    'the platoon leader beside them on the HQ' => ['pl', false],
    'a section leader below' => ['sl', false],
    'a staff department member' => ['s6Member', false],
]);

it('tells a trooper with no report that week there is nothing to send, and shows nobody else a page for them', function () {
    $sl = $this->tree['users']['sl'];
    $own = route('staff-report.show', ['trooper' => pageTrooperOf($sl)->id, 'week' => '2026-10-03']);

    $this->actingAs($sl)->get($own)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('hq', null)->where('canSend', false));
    $this->actingAs($this->tree['users']['admin'])->get($own)->assertNotFound();
});

it('answers 404 for a week that has not started', function (string $week) {
    $this->actingAs($this->tree['users']['psg'])->get(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => $week]))->assertNotFound();
})->with(['next week' => ['2026-10-17'], 'not a date' => ['2026-02-30']]);

it('opens the week for a link with another day of it', function () {
    $this->actingAs($this->tree['users']['psg'])->get(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-05']))
        ->assertRedirect(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-03']));
});

it('lets the staff member send the running week before it ends', function () {
    $this->actingAs($this->tree['users']['psg'])->get(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-10']))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canSend', true)
        ->has('sections'));

    sendOwnStaffReport($this->tree['users']['psg'], $this->psg, false, [], '2026-10-10');

    // Sent mid-week, it can still be edited until its deadline.
    $this->actingAs($this->tree['users']['psg'])->get(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-10']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canSend', false)->where('canEdit', true)->whereNot('report', null));

    // Still the running week from the sidebar after last week's deadline, with last week owed.
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-11 09:00:00', 'UTC'));
    $this->actingAs($this->tree['users']['psg'])->get('/staff-report')
        ->assertRedirect(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-10']));
});

it('opens the running week from the sidebar once the ended week is sent', function () {
    sendOwnStaffReport($this->tree['users']['psg'], $this->psg, false, []);

    $this->actingAs($this->tree['users']['psg'])->get('/staff-report')
        ->assertRedirect(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-10']));
});

it('opens the running week from the sidebar for a trooper with no HQ in the ended week', function () {
    $sl = $this->tree['users']['sl'];

    $this->actingAs($sl)->get('/staff-report')
        ->assertRedirect(route('staff-report.show', ['trooper' => pageTrooperOf($sl)->id, 'week' => '2026-10-10']));
});

it('shows "Staff report" to HQ staff who read only their own and "Staff reports" to readers', function (string $viewer, ?string $nav) {
    $this->actingAs($this->tree['users'][$viewer])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page->where('features.staffReports', $nav));
})->with([
    'a PSG' => ['psg', 'own'],
    'a PL' => ['pl', 'own'],
    'a company commander, who reads the platoon HQ' => ['co', 'overview'],
    'a staff grant on the company' => ['grant', 'overview'],
    'a section leader' => ['sl', null],
    'a staff department member' => ['s6Member', null],
    'an Admin with no milpac' => ['admin', 'overview'],
]);

it('shows "Staff report" to a company commander and XO placed on the company HQ node with no command billet mapped, who read only their own', function (string $billet) {
    $trooper = Trooper::factory()->create(['primary_section_id' => $this->tree['units']['company']->id, 'billet' => $billet]);
    $user = User::factory()->create(['cav_id' => $trooper->cav_id]);
    // Their billet's title alone gives no command scope, so they read no HQ; a CO whose billet commands the company
    // reads the platoon HQ and gets the overview (the 'co' case above).

    $this->actingAs($user)->get('/home')->assertInertia(fn (AssertableInertia $page) => $page->where('features.staffReports', 'own'));

    // An Admin viewing as them does not get it: the link is for the staff member's own session only.
    $this->actingAs($this->tree['users']['admin'])->post('/view-as', ['kind' => 'user', 'id' => $user->id])->assertSessionHasNoErrors();
    $this->actingAs($this->tree['users']['admin'])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page->where('features.staffReports', null));
})->with([
    'the CO' => ['Commander A/1-7'],
    'the XO' => ['Executive Officer A/1-7'],
]);

it('puts the unsent report on Home until it is sent', function () {
    $this->actingAs($this->tree['users']['psg'])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('staffReport.week', '2026-10-03')
        ->where('staffReport.href', $this->url));

    sendOwnStaffReport($this->tree['users']['psg'], $this->psg, false, []);

    $this->actingAs($this->tree['users']['psg'])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page->where('staffReport', null));
    $this->actingAs($this->tree['users']['sl'])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page->where('staffReport', null));
});

it('puts nothing on Home for the running week, before or after the deadline of the week that ended', function () {
    // Mid-week: the running week can be sent, but Home only reminds once it is due.
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 20:00:00', 'UTC'));
    $this->actingAs($this->tree['users']['psg'])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page->where('staffReport', null));

    // After the deadline the reminder goes.
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-11 00:30:00', 'UTC'));
    $this->actingAs($this->tree['users']['psg'])->get('/home')->assertInertia(fn (AssertableInertia $page) => $page->where('staffReport', null));
});

it('shows on a platoon\'s report whether its HQ staff sent theirs, to those who may read each', function () {
    sendOwnStaffReport($this->tree['users']['psg'], $this->psg, true, [$this->host->id]);
    $pl = pageTrooperOf($this->tree['users']['pl']);
    $url = route('reports.show', ['unit' => $this->tree['units']['platoon']->id, 'week' => '2026-10-03']);

    $this->actingAs($this->tree['users']['co'])->get($url)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('staffReports', [
            ['trooperId' => $this->psg->id, 'name' => $this->psg->display_name, 'sent' => true, 'attended' => true, 'practices' => 1, 'practiceType' => 'sp', 'ftx' => null, 'officeHour' => null, 'presenceType' => 'none', 'otherEvents' => null, 'notes' => null, 'sheetPushedAt' => null, 'presence' => ['check' => 'no_data', 'source' => 'game server'], 'publicServer' => null, 'discrepancy' => null, 'href' => $this->url],
            ['trooperId' => $pl->id, 'name' => $pl->display_name, 'sent' => false, 'attended' => null, 'practices' => 0, 'practiceType' => null, 'ftx' => null, 'officeHour' => null, 'presenceType' => null, 'otherEvents' => null, 'notes' => null, 'sheetPushedAt' => null, 'presence' => null, 'publicServer' => null, 'discrepancy' => null, 'href' => route('staff-report.show', ['trooper' => $pl->id, 'week' => '2026-10-03'])],
        ]));

    // The PL reads their own row only, not their PSG's.
    $this->actingAs($this->tree['users']['pl'])->get($url)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('staffReports', [
            ['trooperId' => $pl->id, 'name' => $pl->display_name, 'sent' => false, 'attended' => null, 'practices' => 0, 'practiceType' => null, 'ftx' => null, 'officeHour' => null, 'presenceType' => null, 'otherEvents' => null, 'notes' => null, 'sheetPushedAt' => null, 'presence' => null, 'publicServer' => null, 'discrepancy' => null, 'href' => route('staff-report.show', ['trooper' => $pl->id, 'week' => '2026-10-03'])],
        ]));

    // A section's report has none.
    $this->actingAs($this->tree['users']['co'])->get(route('reports.show', ['unit' => $this->host->id, 'week' => '2026-10-03']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('staffReports', null));
});

it('offers the HQ the week\'s calendar events of its game, each with its kind by the forum calendar it is filed in (#553)', function () {
    app(UnitRepository::class)->setGame($this->tree['units']['battalion'], game('hll')->id);
    SyncRun::factory()->create(['source' => SyncRun::SOURCE_CALENDAR, 'started_at' => '2026-10-09 11:50:00', 'finished_at' => '2026-10-09 11:50:00']);
    // HLL's Operations, Classes and FTX calendars, as the migration gives them; another game's calendar; another week.
    CalendarEvent::query()->create(['uid' => '1', 'calendar_id' => 15, 'title' => 'Operation Overlord', 'starts_at' => '2026-10-04 20:00:00']);
    CalendarEvent::query()->create(['uid' => '2', 'calendar_id' => 20, 'title' => 'Basic Infantry Combat Training', 'starts_at' => '2026-10-05 01:00:00']);
    CalendarEvent::query()->create(['uid' => '3', 'calendar_id' => 27, 'title' => 'FTX Bocage', 'starts_at' => '2026-10-06 19:00:00']);
    CalendarEvent::query()->create(['uid' => '4', 'calendar_id' => 46, 'title' => 'Operation Creeping Death', 'starts_at' => '2026-10-06 01:00:00']);
    CalendarEvent::query()->create(['uid' => '5', 'calendar_id' => 15, 'title' => 'Operation Next Week', 'starts_at' => '2026-10-11 20:00:00']);

    $this->actingAs($this->tree['users']['psg'])->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('events.state', WeekEvents::LISTED)
        ->where('events.game', game('hll')->name)
        ->where('events.items', [
            ['name' => 'Operation Overlord', 'start' => '2026-10-04T20:00:00Z', 'url' => null, 'kind' => 'operation'],
            ['name' => 'Basic Infantry Combat Training', 'start' => '2026-10-05T01:00:00Z', 'url' => null, 'kind' => 'class'],
            ['name' => 'FTX Bocage', 'start' => '2026-10-06T19:00:00Z', 'url' => null, 'kind' => 'ftx'],
        ]));
});

it('tells the HQ it plays no game when none is set above it (#553)', function () {
    $this->actingAs($this->tree['users']['psg'])->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('events.state', WeekEvents::NO_GAME)
        ->where('events.items', []));
});
