<?php

use App\Commands\MasterReportSheet\SendToMasterReportSheet;
use App\Commands\MasterReportSheet\SendToMasterReportSheetHandler;
use App\Commands\StaffReports\SendStaffReport;
use App\Commands\StaffReports\SendStaffReportHandler;
use App\Commands\WeeklyReports\SendWeeklyReportHandler;
use App\Commands\WeeklyReports\SentWeeklyReport;
use App\Integration\GoogleSheets\SheetsClient;
use App\Integration\MasterReportSheet\MasterReportSheetApi;
use App\Integration\MasterReportSheet\MasterReportSheetConnector;
use App\Integration\MasterReportSheet\MasterReportSheetUnavailable;
use App\Integration\MasterReportSheet\Requests\SendRecordRequest;
use App\Jobs\PushStaffReportToSheetJob;
use App\Jobs\SendToMasterReportSheetJob;
use App\Models\StaffReport;
use App\Models\Trooper;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Repositories\UnitRepository;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Bus;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

require_once __DIR__.'/../StaffPractices/fixture.php';

// #185: every sent staff report and section report goes to S6 HQ's Master report sheet as one record. The endpoint is
// always faked with Saloon's MockClient; nothing here leaves the test.

const MASTER_SHEET_URL = 'https://sheet.example.test/macros/exec';
const MASTER_SHEET_KEY = 'test-master-sheet-key';

beforeEach(function () {
    everyPracticeHeld();
    $this->tree = staffPracticeTree();
    // The Saturday after the fixture's week: 03OCT26 has ended and its report is due tonight.
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-10 12:00:00', 'UTC'));
    $this->host = $this->tree['units']['host'];
    $this->psg = $this->tree['troopers']['psg'];
    $this->psg->forceFill(['billet' => 'Platoon Sergeant'])->save();
});

function configureMasterSheet(string $url = MASTER_SHEET_URL, string $key = MASTER_SHEET_KEY): void
{
    config(['services.master_report_sheet' => ['url' => $url, 'api_key' => $key]]);
    app()->forgetInstance(MasterReportSheetApi::class);
    app()->forgetInstance(SendToMasterReportSheetHandler::class);
}

/** The endpoint's answer to every record, each record recorded. */
function masterSheetAnswers(MockResponse $answer): MockClient
{
    return MockClient::global([SendRecordRequest::class => $answer]);
}

/** Send `$trooper`'s staff report for the fixture's week as themselves. */
function sendStaffForSheet(User $actor, Trooper $trooper, bool $attended, array $sectionIds, array $fields = []): StaffReport
{
    return app(SendStaffReportHandler::class)->handle($actor, new SendStaffReport(
        $trooper->id,
        staffPracticeWeek(),
        $attended,
        $sectionIds,
        $fields['practice_type'] ?? null,
        $fields['ftx_name'] ?? null,
        $fields['ftx_date'] ?? null,
        $fields['other_events'] ?? null,
        $fields['notes'] ?? null,
        null,
        null,
        $fields['reason'] ?? null,
        presenceType: $fields['presence_type'] ?? 'none',
    ));
}

function postToMasterSheet(string $kind, int $id): bool
{
    return app(SendToMasterReportSheetHandler::class)->handle(new SendToMasterReportSheet($kind, $id));
}

/** @return array<string, mixed> the body of the last record posted */
function lastMasterRecord(MockClient $mock): array
{
    return $mock->getLastPendingRequest()->body()->all();
}

it('sends nothing and fails nothing while the endpoint is not configured', function () {
    $mock = masterSheetAnswers(MockResponse::make(['ok' => true]));
    $report = sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id]);

    // The real seam, with the env keys empty as phpunit.xml pins them.
    expect(app(MasterReportSheetApi::class)->isConfigured())->toBeFalse()
        ->and(postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id))->toBeFalse();
    $mock->assertNothingSent();

    // An http address is not configured either: the key goes in the body.
    configureMasterSheet('http://sheet.example.test/exec');
    expect(app(MasterReportSheetApi::class)->isConfigured())->toBeFalse();
});

it('posts a platoon HQ staff report as a staff record, with the key, ISO dates and the contract keys in order', function () {
    configureMasterSheet();
    $mock = masterSheetAnswers(MockResponse::make(['ok' => true]));
    $report = sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id], ['notes' => 'Good week.', 'other_events' => 'Range day']);

    expect(postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id))->toBeTrue();

    $pending = $mock->getLastPendingRequest();
    expect($pending->getMethod()->value)->toBe('POST')
        ->and((string) $pending->getUri())->toBe(MASTER_SHEET_URL)
        ->and(lastMasterRecord($mock))->toBe([
            'apiKey' => MASTER_SHEET_KEY,
            'type' => 'staff',
            'data' => [
                'lastname' => 'Brandt.L',
                'battalion' => '1-7',
                'modernPhonicsCompany' => 'Alpha',
                'pastPhonicsCompany' => '',
                'weekEnding' => '2026-10-09',
                'publicServerHour' => 'I did not',
                'sectionPracticeTypes' => 'Section Practice (SP)',
                'alphaPractice' => '1/1/A/1-7',
                'bravoPractice' => '',
                'charliePractice' => '',
                'deltaPractice' => '',
                'echoPractice' => '',
                'ftxName' => '',
                'ftxDate' => '',
                'reportType' => 'Platoon',
                'platoonBillet' => 'Platoon Sergeant',
                'platoonAssignment' => '1st Platoon',
                'platoonNotes' => "Good week.\nOther events: Range day",
                'companyBillet' => '',
                'companyNotes' => '',
            ],
        ]);

    $report->refresh();
    expect($report->master_sheet_digest)->toHaveLength(64)
        ->and($report->sheet_pushed_at?->toIso8601String())->toBe('2026-10-10T12:00:00+00:00');
});

it('posts a company HQ FTX with its date as the endpoint takes it', function () {
    configureMasterSheet();
    $mock = masterSheetAnswers(MockResponse::make('OK', 200, ['Content-Type' => 'text/plain']));
    $co = Trooper::query()->where('cav_id', $this->tree['users']['co']->cav_id)->sole();
    $co->forceFill(['username' => 'Kerr.D', 'billet' => 'Company Commander'])->save();
    $report = sendStaffForSheet($this->tree['users']['co'], $co, true, [], ['practice_type' => 'ftx', 'ftx_name' => 'Operation Anvil', 'ftx_date' => '2026-10-05', 'notes' => 'Led it.']);

    postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id);

    expect(lastMasterRecord($mock)['data'])->toMatchArray([
        'lastname' => 'Kerr.D',
        'sectionPracticeTypes' => 'FTX',
        'ftxName' => 'Operation Anvil',
        'ftxDate' => '2026-10-05',
        'reportType' => 'Company',
        'platoonNotes' => '',
        'companyBillet' => 'Company Commander',
        'companyNotes' => 'Led it.',
    ]);
});

it('posts a battalion HQ report as a battalion record, and an ACD one in the acd fields', function () {
    configureMasterSheet();
    $mock = masterSheetAnswers(MockResponse::make(['status' => 'success']));
    $bnStaff = Trooper::factory()->create(['primary_section_id' => $this->tree['units']['battalion']->id, 'username' => 'Stone.A', 'billet' => 'Battalion XO']);
    $bnUser = User::factory()->create(['cav_id' => $bnStaff->cav_id, 'username' => 'Stone.A']);
    $report = sendStaffForSheet($bnUser, $bnStaff, true, [$this->host->id], ['other_events' => 'Range day', 'notes' => 'Visited 1/A.']);

    postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id);

    expect(lastMasterRecord($mock)['type'])->toBe('battalion')
        ->and(lastMasterRecord($mock)['data'])->toBe([
            'lastname' => 'Stone.A',
            'organization' => '1st Battalion',
            'weekEnding' => '2026-10-09',
            'battalionBillet' => 'Battalion XO',
            'battalionPublicServerHour' => 'I did not',
            'battalionSectionPractice' => '1/1/A/1-7',
            'battalionEvents' => 'Range day',
            'battalionNotes' => 'Visited 1/A.',
            'acdBillet' => '',
            'acdPublicServerHour' => '',
            'acdSectionPractice' => '',
            'acdEvents' => '',
            'acdNotes' => '',
            'email' => '',
            'score' => '',
        ]);

    $acd = app(UnitRepository::class)->create(UnitType::Battalion, 'Auxiliary Combat Detachment', 'ACD', $this->tree['units']['regiment']->id);
    $reyes = Trooper::factory()->create(['primary_section_id' => $acd->id, 'username' => 'Reyes.M', 'billet' => 'ACD Commander']);
    $acdReport = sendStaffForSheet(User::factory()->create(['cav_id' => $reyes->cav_id]), $reyes, false, []);

    postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $acdReport->id);

    expect(lastMasterRecord($mock)['data'])->toMatchArray([
        'organization' => 'Auxiliary Combat Detachment',
        'battalionBillet' => '',
        'acdBillet' => 'ACD Commander',
        'acdPublicServerHour' => 'I did not',
    ]);
});

it('posts a section report as a section record, naming the unaccounted troopers and the sender', function () {
    configureMasterSheet();
    $mock = masterSheetAnswers(MockResponse::make(['ok' => true]));
    $rifleman = $this->tree['troopers']['rifleman'];
    $report = WeeklyReport::factory()->sent()->create([
        'unit_id' => $this->host->id,
        'week_start' => staffPracticeWeek(),
        'sent_by' => $this->tree['users']['pl']->id,
        'notes' => 'Two new troopers.',
        'training_subject' => 'Movement and formations',
        'unaccounted' => [['trooper_id' => $rifleman->id, 'reason' => 'sick']],
    ]);

    expect(postToMasterSheet(SendToMasterReportSheet::WEEKLY_REPORT, $report->id))->toBeTrue()
        ->and(lastMasterRecord($mock))->toBe([
            'apiKey' => MASTER_SHEET_KEY,
            'type' => 'section',
            'data' => [
                'lastname' => 'Mercer.J',
                'weekEnding' => '2026-10-09',
                'battalion' => '1-7',
                'modernPhonicsCompany' => 'Alpha',
                'pastPhonicsCompany' => '',
                'platoon' => '1st Platoon',
                'section' => '1st Section',
                'unaccountedTroopers' => 'Okafor.B (Sick)',
                'trainingSubject' => 'Movement and formations',
                'sectionNotes' => 'Two new troopers.',
            ],
        ]);

    $report->refresh();
    expect($report->master_sheet_digest)->toHaveLength(64)
        ->and($report->master_sheet_sent_at?->toIso8601String())->toBe('2026-10-10T12:00:00+00:00');

    // Nobody unaccounted reads "None".
    $other = WeeklyReport::factory()->sent()->create(['unit_id' => $this->tree['units']['other']->id, 'week_start' => staffPracticeWeek(), 'unaccounted' => []]);
    postToMasterSheet(SendToMasterReportSheet::WEEKLY_REPORT, $other->id);
    expect(lastMasterRecord($mock)['data']['unaccountedTroopers'])->toBe('None')
        ->and(lastMasterRecord($mock)['data']['section'])->toBe('2nd Section');
});

it('posts no roll-up, draft or demo report', function () {
    configureMasterSheet();
    $mock = masterSheetAnswers(MockResponse::make(['ok' => true]));
    $platoon = WeeklyReport::factory()->sent()->create(['unit_id' => $this->tree['units']['platoon']->id, 'week_start' => staffPracticeWeek()]);
    $draft = WeeklyReport::factory()->create(['unit_id' => $this->host->id, 'week_start' => staffPracticeWeek()]);
    $demo = WeeklyReport::factory()->sent()->create(['unit_id' => $this->tree['units']['other']->id, 'week_start' => staffPracticeWeek()]);
    $demo->forceFill(['is_demo' => true])->save();

    foreach ([$platoon, $draft, $demo] as $report) {
        expect(postToMasterSheet(SendToMasterReportSheet::WEEKLY_REPORT, $report->id))->toBeFalse();
    }
    expect(postToMasterSheet(SendToMasterReportSheet::WEEKLY_REPORT, 999999))->toBeFalse()
        ->and(postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, 999999))->toBeFalse();
    $mock->assertNothingSent();
});

it('never posts the same record twice, and posts an edited report again as its new version', function () {
    configureMasterSheet();
    $mock = masterSheetAnswers(MockResponse::make(['ok' => true]));
    $report = sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id]);

    expect(postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id))->toBeTrue()
        // A retry after a success it did not see.
        ->and(postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id))->toBeFalse();
    $mock->assertSentCount(1);

    // Sent again with a reason before its deadline, unchanged: the sheet has it already, so only the marker comes back.
    sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id], ['reason' => 'Clicked twice.']);
    expect($report->refresh()->sheet_pushed_at)->toBeNull()
        ->and(postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id))->toBeFalse()
        ->and($report->refresh()->sheet_pushed_at)->not->toBeNull();
    $mock->assertSentCount(1);

    // Edited: the new version goes.
    sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id], ['reason' => 'Forgot the notes.', 'notes' => 'Ran the range.']);
    expect(postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id))->toBeTrue()
        ->and(lastMasterRecord($mock)['data']['platoonNotes'])->toBe('Ran the range.');
    $mock->assertSentCount(2);
});

it('treats an error answer, an HTML page or an unfollowed redirect as not taken, keeps no digest, and retries', function (MockResponse $answer) {
    configureMasterSheet();
    masterSheetAnswers($answer);
    $report = sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id]);

    expect(fn () => postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id))->toThrow(MasterReportSheetUnavailable::class);
    expect($report->refresh()->master_sheet_digest)->toBeNull()->and($report->sheet_pushed_at)->toBeNull();

    $job = new SendToMasterReportSheetJob(new SendToMasterReportSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id));
    expect($job->tries)->toBe(5)->and($job->backoff())->toBe([60, 300, 900, 3600]);
})->with([
    'HTTP 500' => fn () => MockResponse::make('', 500),
    'ok false' => fn () => MockResponse::make(['ok' => false, 'error' => 'bad key']),
    'status error' => fn () => MockResponse::make(['status' => 'error']),
    'an error field' => fn () => MockResponse::make(['error' => 'Sheet locked']),
    'an HTML page' => fn () => MockResponse::make('<!DOCTYPE html><html><body>Sign in</body></html>', 200, ['Content-Type' => 'text/html; charset=utf-8']),
    'a redirect' => fn () => MockResponse::make('', 302, ['Location' => 'https://elsewhere.example.test/']),
]);

it('never puts the key in an error message', function () {
    configureMasterSheet();
    masterSheetAnswers(MockResponse::make(['ok' => false, 'error' => 'wrong key '.MASTER_SHEET_KEY]));
    $report = sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id]);

    try {
        postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id);
        $this->fail('Expected the record to be refused.');
    } catch (MasterReportSheetUnavailable $e) {
        expect($e->getMessage())->not->toContain(MASTER_SHEET_KEY)->not->toContain('sheet.example.test');
    }
});

it('follows a 302 as a GET without the body and refuses a 307 or 308', function () {
    $config = (new ReflectionMethod(MasterReportSheetConnector::class, 'defaultConfig'))->invoke(new MasterReportSheetConnector(MASTER_SHEET_URL));
    $redirects = $config['allow_redirects'];

    expect($redirects['strict'])->toBeFalse()
        ->and($redirects['protocols'])->toBe(['https'])
        ->and($redirects['referer'])->toBeFalse();

    $request = new Request('POST', MASTER_SHEET_URL);
    ($redirects['on_redirect'])($request, new Response(302));
    expect(fn () => ($redirects['on_redirect'])($request, new Response(307)))->toThrow(MasterReportSheetUnavailable::class)
        ->and(fn () => ($redirects['on_redirect'])($request, new Response(308)))->toThrow(MasterReportSheetUnavailable::class);
});

it('queues the record on a staff report send in place of the Google Sheets copy', function () {
    Bus::fake();
    $sheets = Mockery::mock(SheetsClient::class);
    $sheets->allows('isConfigured')->andReturn(true);
    app()->instance(SheetsClient::class, $sheets);

    $send = fn () => $this->actingAs($this->tree['users']['psg'])
        ->post(route('staff-report.send', ['trooper' => $this->psg->id, 'week' => '2026-10-03']), ['presence_type' => 'none', 'attended' => true, 'section_ids' => [$this->host->id]])
        ->assertSessionHasNoErrors();

    // Only the Google Sheets copy is set up: it takes the report, as before.
    $send();
    Bus::assertDispatched(PushStaffReportToSheetJob::class);
    Bus::assertNotDispatched(SendToMasterReportSheetJob::class);

    // Both: the endpoint takes it, and the copy is not queued.
    StaffReport::query()->delete();
    Bus::fake();
    configureMasterSheet();
    $send();
    Bus::assertDispatched(SendToMasterReportSheetJob::class, fn (SendToMasterReportSheetJob $job) => $job->command->kind === SendToMasterReportSheet::STAFF_REPORT
        && $job->command->reportId === StaffReport::query()->sole()->id);
    Bus::assertNotDispatched(PushStaffReportToSheetJob::class);
});

it('queues a section report on send, only with the endpoint configured', function () {
    $section = $this->host;
    $report = WeeklyReport::factory()->sent()->create(['unit_id' => $section->id, 'week_start' => staffPracticeWeek()]);
    $handler = Mockery::mock(SendWeeklyReportHandler::class);
    $handler->allows('handle')->andReturn(new SentWeeklyReport($report, alreadySent: false));
    app()->instance(SendWeeklyReportHandler::class, $handler);
    $send = fn () => $this->actingAs($this->tree['users']['sl'])
        ->post(route('reports.send', ['unit' => $section->id, 'week' => '2026-10-03']), ['reason' => 'Week done.'])
        ->assertSessionHasNoErrors();

    Bus::fake();
    $send();
    Bus::assertNotDispatched(SendToMasterReportSheetJob::class);

    configureMasterSheet();
    Bus::fake();
    $send();
    Bus::assertDispatched(SendToMasterReportSheetJob::class, fn (SendToMasterReportSheetJob $job) => $job->command->kind === SendToMasterReportSheet::WEEKLY_REPORT
        && $job->command->reportId === $report->id);
});

it('keeps the staff report page marker on the endpoint', function () {
    configureMasterSheet();
    masterSheetAnswers(MockResponse::make(['ok' => true]));
    $report = sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id]);

    $this->actingAs($this->tree['users']['co'])->get(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-03']))
        ->assertInertia(fn ($page) => $page->where('sheetConfigured', true)->where('report.sheetPushedAt', null));

    postToMasterSheet(SendToMasterReportSheet::STAFF_REPORT, $report->id);

    $this->actingAs($this->tree['users']['co'])->get(route('staff-report.show', ['trooper' => $this->psg->id, 'week' => '2026-10-03']))
        ->assertInertia(fn ($page) => $page->where('report.sheetPushedAt', '2026-10-10T12:00:00+00:00'));
});

it('queues every report that never went, from the command', function () {
    $report = sendStaffForSheet($this->tree['users']['psg'], $this->psg, true, [$this->host->id]);
    $section = WeeklyReport::factory()->sent()->create(['unit_id' => $this->host->id, 'week_start' => staffPracticeWeek()]);
    $went = WeeklyReport::factory()->sent()->create(['unit_id' => $this->tree['units']['other']->id, 'week_start' => staffPracticeWeek()]);
    $went->forceFill(['master_sheet_digest' => str_repeat('a', 64)])->save();
    WeeklyReport::factory()->sent()->create(['unit_id' => $this->tree['units']['platoon']->id, 'week_start' => staffPracticeWeek()]);

    $this->artisan('portal:send-to-master-sheet')->assertExitCode(1);

    configureMasterSheet();
    Bus::fake();
    $this->artisan('portal:send-to-master-sheet --dry-run')->expectsOutputToContain('Would queue 1 staff report and 1 section report')->assertExitCode(0);
    Bus::assertNothingDispatched();

    $this->artisan('portal:send-to-master-sheet')->assertExitCode(0);
    Bus::assertDispatchedTimes(SendToMasterReportSheetJob::class, 2);
    Bus::assertDispatched(SendToMasterReportSheetJob::class, fn ($job) => $job->command->kind === SendToMasterReportSheet::STAFF_REPORT && $job->command->reportId === $report->id);
    Bus::assertDispatched(SendToMasterReportSheetJob::class, fn ($job) => $job->command->kind === SendToMasterReportSheet::WEEKLY_REPORT && $job->command->reportId === $section->id);

    Bus::fake();
    $this->artisan('portal:send-to-master-sheet --all')->assertExitCode(0);
    Bus::assertDispatchedTimes(SendToMasterReportSheetJob::class, 3);
});
