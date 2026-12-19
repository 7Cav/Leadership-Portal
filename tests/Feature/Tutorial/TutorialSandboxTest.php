<?php

use App\Authorization\PortalRole;
use App\Commands\StaffReports\PublicServerHour;
use App\Commands\StaffReports\PushStaffReportToSheet;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\PushStaffReportToSheetJob;
use App\Models\Attendance;
use App\Models\AttendanceStatus;
use App\Models\AuditLogEntry;
use App\Models\PageVisit;
use App\Models\PlatoonTrainingTopic;
use App\Models\PracticeCapturePlayer;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\PracticeCapturePlayerRepository;
use App\Repositories\TutorialPracticeRepository;
use App\Repositories\UnitPatchFiles;
use App\Support\Time\WeekOf;
use App\Tutorial\PracticePublicServerHour;
use App\Tutorial\PracticeWorld;
use App\Tutorial\RealDatabaseTouched;
use App\Tutorial\TutorialPersona;
use App\Tutorial\TutorialSandbox;
use App\Tutorial\TutorialSteps;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Saloon\Enums\Method;
use Saloon\Http\Connector;
use Saloon\Http\Request as SaloonRequest;
use Tests\Support\PatchFixtures;

// The hands-on tutorial's isolation (App\Tutorial). The practice copies live in a temporary folder kept between runs, so
// the migrated template is built once and reused.
beforeEach(function () {
    config(['portal.tutorial_path' => sys_get_temp_dir().'/portal-tutorial-tests']);
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'callsign' => '1/1/A/1-7']);
});

afterEach(function () {
    app(TutorialSandbox::class)->leave();
    foreach (glob(sys_get_temp_dir().'/portal-tutorial-tests/user-*.sqlite') ?: [] as $file) {
        @unlink($file);
    }
});

function realCounts(): array
{
    return collect(['units', 'troopers', 'audit_log', 'attendance', 'section_practices', 'weekly_reports', 'staff_reports', 'page_visits', 'users'])
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
}

function inTutorial(int $userId, callable $work): mixed
{
    return app(TutorialSandbox::class)->run($userId, $work);
}

/** Gives SPC Demo.K, the one unmarked trooper, a mark, as the roll call step asks. */
function markDemo($test, int $userId, int $section, string $week): void
{
    $demo = inTutorial($userId, fn () => app(TutorialPracticeRepository::class)->trooperByUsername(PracticeWorld::DEMO)->id);
    $test->postJson("/rollcall/{$section}", ['week' => $week, 'marks' => [['trooper_id' => $demo, 'status' => 'excused']]])->assertOk();
}

function practiceSectionId(int $userId): int
{
    return inTutorial($userId, fn () => app(TutorialPracticeRepository::class)->unitByCallsign(PracticeWorld::SECTION)->id);
}

it('runs every tutorial write on the practice copy, leaving the real audit log only the start', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $before = realCounts();

    $this->actingAs($leader)->post('/tutorial')->assertRedirect();
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();

    $this->get("/rollcall/{$section}?week={$week}")->assertOk()->assertInertia(fn ($page) => $page->where('tutorialMode.steps.0.id', 'rollcall'));
    $this->postJson("/rollcall/{$section}/create", ['week' => $week])->assertOk();
    $this->postJson("/rollcall/{$section}/posted", ['week' => $week])->assertOk();
    markDemo($this, $leader->id, $section, $week);
    $this->postJson("/rollcall/{$section}/confirm", ['week' => $week])->assertOk();

    // The one real trace of the tutorial: the start, noted against the person.
    expect(realCounts())->toBe([...$before, 'audit_log' => $before['audit_log'] + 1])
        ->and(AuditLogEntry::query()->latest('id')->value('action'))->toBe('tutorial.started');

    $practice = inTutorial($leader->id, fn () => [
        'created' => AuditLogEntry::query()->where('action', 'rollcall.created')->count(),
        'confirmed' => AuditLogEntry::query()->where('action', 'practice.confirmed')->count(),
        'posted' => AuditLogEntry::query()->where('action', 'rollcall.posted')->count(),
        'units' => Unit::query()->count(),
    ]);
    expect($practice)->toBe(['created' => 1, 'confirmed' => 1, 'posted' => 1, 'units' => 6]);
});

it('tells nobody in the tutorial to contact S6 about the made-up practice game', function () {
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->post('/tutorial')->assertRedirect();
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();

    $this->get("/rollcall/{$section}?week={$week}")->assertOk()->assertInertia(fn ($page) => $page->where('setupGaps', []));
    $this->get('/home')->assertOk()->assertInertia(fn ($page) => $page->where('attention.totals.setupGap', 0));
});

it('shows the tutorial roster and leave as freshly synced, though the practice copy is never synced', function () {
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->post('/tutorial')->assertRedirect();

    $this->get('/home')->assertOk()->assertInertia(fn ($page) => $page
        ->where('kpis.roster.state', 'ok')
        ->where('kpis.loaSync.neverSynced', false)
        ->where('kpis.loaSync.stale', false));
    // Once an hour per source, not on every page.
    $this->get('/home')->assertOk();
    expect(inTutorial($leader->id, fn () => DB::table('sync_runs')->whereIn('source', ['roster', 'loa'])->count()))->toBe(2);
});

it('never shows a changelog editor the "Changelog outdated" bar in the tutorial', function () {
    config(['portal.changelog_editors' => ['Editor.E'], 'portal.changelog_deploy_id' => 'build-1']);
    $editor = User::factory()->commanding($this->section)->create(['username' => 'Editor.E']);

    $this->actingAs($editor)->get('/home')->assertInertia(fn ($page) => $page->where('changelogOutdated', true));

    $this->actingAs($editor)->post('/tutorial')->assertRedirect();
    $this->get('/home')->assertInertia(fn ($page) => $page->where('changelogOutdated', false));
});

it('lets nobody change the changelog in the tutorial, where the entries would vanish on exit', function () {
    config(['portal.changelog_editors' => ['Editor.E']]);
    $editor = User::factory()->commanding($this->section)->create(['username' => 'Editor.E']);

    $this->actingAs($editor)->post('/tutorial')->assertRedirect();
    $this->get('/changelog')->assertInertia(fn ($page) => $page->where('isEditor', false));
    $this->post('/changelog', ['date' => '2026-11-15', 'entries' => [['body' => 'Lost on exit']]])->assertForbidden();
});

it('ticks the coach card from what was done in the practice copy', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();

    // The tutorial's week is on the new roll call (#703): Create roll call first, or the Create step while another is open.
    $this->get("/rollcall/{$section}?week={$week}")->assertInertia(fn ($page) => $page
        ->where('flow.version', 2)
        ->where('tutorialMode.steps.0.highlight', '[data-step="1"]:not([aria-current="step"]), section[aria-labelledby="step-1-title"] [data-testid="create-rollcall"]'));
    markDemo($this, $leader->id, $section, $week);
    $this->postJson("/rollcall/{$section}/confirm", ['week' => $week])->assertOk();
    $this->get("/rollcall/{$section}?week={$week}")->assertInertia(fn ($page) => $page
        ->where('tutorialMode.steps.0.checklist.0.done', true)
        ->where('tutorialMode.steps.0.checklist.1.done', false)
        ->where('tutorialMode.steps.0.checklist.4.done', true)
        ->where('tutorialMode.steps.0.checklist.5.done', true)
        // Marked and confirmed, but not created: creating the roll call is the next thing to do.
        ->where('tutorialMode.steps.0.highlight', fn ($selector) => str_contains((string) $selector, 'step-1-title')));
});

it('asks for an answer for Demo.K, and ticks it only once that answer is not Unsigned', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();
    $demo = inTutorial($leader->id, fn () => app(TutorialPracticeRepository::class)->trooperByUsername(PracticeWorld::DEMO)->id);
    $step = function () use ($section, $week) {
        $step = null;
        $this->get("/rollcall/{$section}?week={$week}")->assertInertia(function ($page) use (&$step) {
            $step = $page->toArray()['props']['tutorialMode']['steps'][0];
        });

        return $step;
    };

    // Unsigned is already selected on the card, so the copy must not describe Demo.K's start as "not signed".
    $before = $step();
    expect(strtolower($before['body']))->not->toContain('not signed')
        ->and(strtolower($before['body']))->not->toContain('unsigned')
        ->and($before['body'])->toContain('has not replied yet')
        ->and($before['checklist'][3])->toBe(['label' => 'Choose a Roll call signing for SPC Demo.K', 'done' => false]);

    $sign = fn (string $answer) => $this->postJson("/rollcall/{$section}", ['week' => $week, 'marks' => [['trooper_id' => $demo, 'rollcall' => $answer]]])->assertOk();

    // Any answer but Unsigned ticks it, Excused too, and going back to Unsigned opens it again.
    $sign('will_attend');
    expect($step()['checklist'][3]['done'])->toBeTrue();
    $sign('unsigned');
    expect($step()['checklist'][3]['done'])->toBeFalse();
    $sign('excused');
    expect($step()['checklist'][3]['done'])->toBeTrue();
});

it('points at each roll call step in turn: its tab while another step is open, then what to do on it', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();
    $demo = inTutorial($leader->id, fn () => app(TutorialPracticeRepository::class)->trooperByUsername(PracticeWorld::DEMO)->id);
    $highlight = function () use ($section, $week) {
        $selector = null;
        $this->get("/rollcall/{$section}?week={$week}")->assertInertia(function ($page) use (&$selector) {
            $selector = $page->toArray()['props']['tutorialMode']['steps'][0]['highlight'];
        });

        return $selector;
    };

    expect($highlight())->toBe('[data-step="1"]:not([aria-current="step"]), section[aria-labelledby="step-1-title"] [data-testid="create-rollcall"]');

    $this->postJson("/rollcall/{$section}/create", ['week' => $week])->assertOk();
    expect($highlight())->toBe('[data-step="2"]:not([aria-current="step"]), section[aria-labelledby="step-2-title"] [data-testid="thread-url"]:placeholder-shown, section[aria-labelledby="step-2-title"] [data-testid="mark-posted"]:not(:disabled)');

    $this->postJson("/rollcall/{$section}/posted", ['week' => $week])->assertOk();
    expect($highlight())->toBe('[data-step="3"]:not([aria-current="step"]), section[aria-labelledby="step-3-title"] [data-kind="signature"] [data-trooper="'.$demo.'"], section[aria-labelledby="step-3-title"] [data-trooper="'.$demo.'"] [data-kind="signature"]');

    $this->postJson("/rollcall/{$section}", ['week' => $week, 'marks' => [['trooper_id' => $demo, 'rollcall' => 'will_attend']]])->assertOk();
    expect($highlight())->toBe('[data-step="3"]:not([aria-current="step"]), section[aria-labelledby="step-3-title"] [data-kind="practice"] [data-trooper="'.$demo.'"], section[aria-labelledby="step-3-title"] [data-trooper="'.$demo.'"] [data-kind="practice"]');

    markDemo($this, $leader->id, $section, $week);
    // Confirm: on Close for review, in the More menu, or that menu's button while it is shut.
    expect($highlight())->toBe('[data-testid="confirm-practice"], [data-testid="menu-confirm-practice"], body:not(:has([data-testid="confirm-practice"], [data-testid="menu-confirm-practice"])) [data-testid="rollcall-more"]');

    $this->postJson("/rollcall/{$section}/confirm", ['week' => $week])->assertOk();
    expect($highlight())->toBeNull();
});

it('ticks the subject of a platoon report from its training topic, and points at the subject and notes, then Send', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $persona = new TutorialPersona(
        admin: false, leads: UnitType::Platoon, hqStaff: null,
        username: 'Someone.X', forumUserId: 1, cavId: 1, rankShort: '1LT', rank: 'First Lieutenant',
    );
    $steps = fn () => collect(app(TutorialSteps::class)->describe($leader->id, $persona))->keyBy('id');

    $platoon = inTutorial($leader->id, fn () => app(TutorialPracticeRepository::class)->unitByCallsign(PracticeWorld::PLATOON)->id);
    $before = inTutorial($leader->id, $steps);
    // Not opened yet: the platoon's row on the roll-up, then Open report in its panel.
    expect($before['weekly-report']['checklist'][1]['done'])->toBeFalse()
        ->and($before['weekly-report']['highlight'])->toStartWith('[data-row-id="'.$platoon.'"]:not([aria-selected="true"]), [data-report-unit="'.$platoon.'"] [data-testid="open-report"], ')
        // The rows above it, should they be collapsed, so the row shows.
        ->and($before['weekly-report']['highlight'])->toContain('[aria-expanded="false"] button[aria-label^="Expand"]')
        ->and($before['weekly-report']['area'])->toBe('/reports')
        ->and($before['weekly-report']['nav'])->toBe('[data-testid="nav-Reports"]')
        ->and($before['rollcall']['nav'])->toBe('[data-testid="nav-Roll call"]');

    $opened = inTutorial($leader->id, function () use ($steps, $platoon, $leader) {
        PageVisit::query()->create(['user_id' => $leader->id, 'url' => '/reports/'.$platoon.'/'.WeekOf::reporting(CarbonImmutable::now('UTC'))->toDateString(), 'visited_at' => CarbonImmutable::now()]);

        return $steps();
    });
    expect($opened['weekly-report']['checklist'][0]['done'])->toBeTrue()
        ->and($opened['weekly-report']['highlight'])->toBe('#training-subject, #platoon-topic');

    $after = inTutorial($leader->id, function () use ($steps) {
        PlatoonTrainingTopic::query()->create([
            'unit_id' => app(TutorialPracticeRepository::class)->unitByCallsign(PracticeWorld::PLATOON)->id,
            'week_start' => WeekOf::reporting(CarbonImmutable::now('UTC')),
            'subject' => 'Radio procedure',
            'set_by' => User::query()->value('id'),
        ]);

        return $steps();
    });
    expect($after['weekly-report']['checklist'][1]['done'])->toBeTrue()
        ->and($after['weekly-report']['checklist'][2]['label'])->toBe('Write a short note for command')
        ->and($after['weekly-report']['checklist'][2]['done'])->toBeFalse()
        ->and($after['weekly-report']['highlight'])->toBe('#report-notes');
});

it('sends a section report from the roll call\'s Close for review, as in the real week, topic and note first', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $persona = new TutorialPersona(
        admin: false, leads: UnitType::Section, hqStaff: null,
        username: 'Someone.X', forumUserId: 1, cavId: 1, rankShort: 'SGT', rank: 'Sergeant',
    );
    $step = inTutorial($leader->id, fn () => collect(app(TutorialSteps::class)->describe($leader->id, $persona))->keyBy('id')['weekly-report']);

    expect($step['title'])->toBe('Close the week and send the report')
        ->and($step['href'])->toEndWith('?step=4')
        ->and($step['area'])->toBe(['/rollcall', '/reports'])
        ->and($step['nav'])->toBe('[data-testid="nav-Roll call"]')
        ->and(array_column($step['checklist'], 'label'))->toBe(['Write the training topic', 'Write a short note for command', 'Choose Close and send report', 'Tick I have read the preview', 'Choose Send report'])
        // The topic first, behind Training, notes and checks while it is shut.
        ->and($step['highlight'])->toContain('section[aria-labelledby="step-4-title"] [data-testid="close-more-toggle"][aria-expanded="false"]')
        ->and($step['highlight'])->toContain('#training-topic');
});

it('asks a company leader for a note only, as a company report has no subject, and then points at Send', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $persona = new TutorialPersona(
        admin: false, leads: UnitType::Company, hqStaff: null,
        username: 'Someone.X', forumUserId: 1, cavId: 1, rankShort: 'CPT', rank: 'Captain',
    );
    $steps = fn () => collect(app(TutorialSteps::class)->describe($leader->id, $persona))->keyBy('id');
    $company = inTutorial($leader->id, fn () => app(TutorialPracticeRepository::class)->unitByCallsign(PracticeWorld::COMPANY)->id);

    $opened = inTutorial($leader->id, function () use ($steps, $company, $leader) {
        PageVisit::query()->create(['user_id' => $leader->id, 'url' => '/reports/'.$company.'/'.WeekOf::reporting(CarbonImmutable::now('UTC'))->toDateString(), 'visited_at' => CarbonImmutable::now()]);

        return $steps();
    });

    expect(array_column($opened['weekly-report']['checklist'], 'label'))->toBe(["Open your unit's report", 'Write a short note for command', 'Tick I have read the preview', 'Choose Review and send, then Send report'])
        ->and($opened['weekly-report']['body'])->toStartWith("Open your unit's report, write a short note")
        ->and($opened['weekly-report']['highlight'])->toBe('#report-notes');
});

it('keeps a tab switch as a visit in the practice copy, but never the coach card\'s own refresh', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $partial = fn (string $url, string $only) => $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Roster',
        'X-Inertia-Partial-Data' => $only,
    ])->get($url)->assertOk();

    $partial('/roster?view=matrix', 'roster');
    $partial('/roster?view=orbat', 'tutorialMode');

    $urls = inTutorial($leader->id, fn () => PageVisit::query()->where('user_id', $leader->id)->pluck('url')->all());
    expect($urls)->toContain('/roster?view=matrix')
        ->and($urls)->not->toContain('/roster?view=orbat');
});

it('leaves no unmatched player on the practice roll call, as no step teaches matching one', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');

    expect(inTutorial($leader->id, fn () => PracticeCapturePlayer::query()->whereNull('trooper_id')->count()))->toBe(0);
});

it('backs up an HQ staff member\'s staff report with practice server data', function () {
    $platoon = Unit::factory()->create(['type' => UnitType::Platoon]);
    $leader = User::factory()->commanding($platoon)->create();
    Trooper::query()->where('cav_id', $leader->cav_id)->first()->forceFill(['primary_section_id' => $platoon->id])->save();
    $this->actingAs($leader)->post('/tutorial')->assertRedirect();

    [$public, $seen, $sections] = inTutorial($leader->id, function () use ($leader) {
        $practice = app(TutorialPracticeRepository::class);
        $self = $practice->trooperByUsername($leader->username);
        $week = WeekOf::reporting(CarbonImmutable::now('UTC'));

        return [
            app(PublicServerHour::class)->check($self->id, $practice->unitByCallsign(PracticeWorld::PLATOON), $week),
            array_keys(app(PracticeCapturePlayerRepository::class)->seenInWeek([$self->id], $week)[$self->id] ?? []),
            [$practice->unitByCallsign(PracticeWorld::SECTION)->id, $practice->unitByCallsign(PracticeWorld::OTHER_SECTION)->id],
        ];
    });

    expect($public)->toBe(['check' => 'confirmed', 'minutes' => PracticePublicServerHour::MINUTES, 'reason' => null])
        ->and(collect($seen)->sort()->values()->all())->toBe(collect($sections)->sort()->values()->all())
        ->and(app(PublicServerHour::class))->not->toBeInstanceOf(PracticePublicServerHour::class);
});

it('links every practice trooper to the practice game, so no identity warning shows', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');

    $unlinked = inTutorial($leader->id, fn () => Trooper::query()->whereNotIn('id', TrooperGameIdentity::query()->select('trooper_id'))->count());

    expect($unlinked)->toBe(0);
});

it('fails loudly when a tutorial request reaches the real database', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');

    // The real connection by name, whichever database the suite runs on (SQLite locally, MySQL in CI).
    $real = config('database.default');
    expect(fn () => inTutorial($leader->id, fn () => DB::connection($real)->table('users')->count()))
        ->toThrow(RealDatabaseTouched::class);
    // Out of the tutorial again, the real connection works as before.
    expect(DB::table('users')->count())->toBeGreaterThan(0);
});

it('sends nothing out: jobs are dropped and every connector gets the mock', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    Bus::fake();

    $status = inTutorial($leader->id, function () {
        dispatch(new PushStaffReportToSheetJob(new PushStaffReportToSheet(1)));
        $connector = new class extends Connector
        {
            public function resolveBaseUrl(): string
            {
                return 'https://example.invalid';
            }
        };
        $request = new class extends SaloonRequest
        {
            protected Method $method = Method::GET;

            public function resolveEndpoint(): string
            {
                return '/anything';
            }
        };

        return $connector->send($request)->status();
    });

    expect($status)->toBe(503)
        ->and(app(TutorialSandbox::class)->heldBackCalls())->toBeGreaterThan(0);
    Bus::assertNotDispatched(PushStaffReportToSheetJob::class);
});

it('keeps each person in their own practice copy', function () {
    $first = User::factory()->commanding($this->section)->create();
    $second = User::factory()->commanding(Unit::factory()->create(['type' => UnitType::Section]))->create();

    $this->actingAs($first)->post('/tutorial');
    $section = practiceSectionId($first->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();
    markDemo($this, $first->id, $section, $week);
    $this->postJson("/rollcall/{$section}/confirm", ['week' => $week])->assertOk();

    $this->actingAs($second)->post('/tutorial');

    $sandbox = app(TutorialSandbox::class);
    expect($sandbox->path($first->id))->not->toBe($sandbox->path($second->id))
        ->and(inTutorial($second->id, fn () => AuditLogEntry::query()->where('action', 'practice.confirmed')->count()))->toBe(0)
        ->and(inTutorial($second->id, fn () => User::query()->whereKey($first->id)->exists()))->toBeFalse()
        ->and(inTutorial($first->id, fn () => AuditLogEntry::query()->where('action', 'practice.confirmed')->count()))->toBe(1);
});

it('puts the two maintainers in every fresh practice copy, also after a start over', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');

    $names = fn () => inTutorial($leader->id, fn () => Trooper::query()->whereIn('username', PracticeWorld::MAINTAINERS)->pluck('username')->sort()->values()->all());
    expect($names())->toBe(['Grayson.J', 'Laui.M']);

    $this->post('/tutorial/restart')->assertRedirect();
    expect($names())->toBe(['Grayson.J', 'Laui.M']);
});

it('starts over from fresh practice data', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();
    markDemo($this, $leader->id, $section, $week);
    $this->postJson("/rollcall/{$section}/confirm", ['week' => $week])->assertOk();

    $this->post('/tutorial/restart');

    expect(inTutorial($leader->id, fn () => AuditLogEntry::query()->where('action', 'practice.confirmed')->count()))->toBe(0);
});

it('confirms the week the tutorial is built on, which on a Saturday is the closing week until its report is due', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-14 12:00:00', 'UTC'));
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();
    expect($week)->toBe('2026-11-07');
    markDemo($this, $leader->id, $section, $week);

    $this->postJson("/rollcall/{$section}/confirm", ['week' => $week])->assertOk();
});

it('creates the roll call on a Saturday before its report is due, with the date the form fills in', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-14 12:00:00', 'UTC'));
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();
    expect($week)->toBe('2026-11-07');

    $start = null;
    $this->get("/rollcall/{$section}?week={$week}")->assertInertia(function ($page) use (&$start) {
        $start = $page->toArray()['props']['practiceSlot']['week']['start'];
    });
    $start = CarbonImmutable::parse($start)->utc();
    expect(WeekOf::start($start)->toDateString())->toBe($week);

    // The Create form places the shown weekday and time in the week (startInWeek in practiceSlot.js).
    $placed = CarbonImmutable::parse($week, 'UTC')->addDays(($start->dayOfWeek + 1) % 7)->addMinutes($start->hour * 60 + $start->minute);
    $this->postJson("/rollcall/{$section}/create", ['week' => $week, 'moved_to' => $placed->toIso8601ZuluString()])->assertOk();
});

it('returns to the guides home and the real portal on exit', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $real = DB::getDefaultConnection();
    $this->actingAs($leader)->from('/docs')->post('/tutorial');

    $this->delete('/tutorial')->assertRedirect('/docs');

    expect(app(TutorialSandbox::class)->exists($leader->id))->toBeFalse()
        ->and(DB::getDefaultConnection())->toBe($real);
    $this->get('/home')->assertOk()->assertInertia(fn ($page) => $page->where('tutorialMode', null)->where('scopeTop.0.id', $this->section->id));
});

it('ends the tutorial and the session once the person holds no role in the portal', function () {
    config()->set('portal.sign_in_requires_role', true);
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial')->assertRedirect();
    $this->get('/home')->assertOk();

    Trooper::query()->where('cav_id', $leader->cav_id)->update(['cav_position_id' => null]);

    $this->get('/home')->assertRedirect(route('login'))->assertSessionHas('error', PortalRole::MESSAGE);
    $this->assertGuest();
});

it('cannot be combined with view as', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->post('/tutorial');

    $this->post('/view-as', ['kind' => 'unit', 'id' => $this->section->id])->assertRedirect();
    expect(session('view_as'))->toBeNull();
});

it('lists the steps for the echelon the person holds', function (array $persona, array $steps) {
    $persona = new TutorialPersona(
        admin: $persona['admin'] ?? false,
        leads: $persona['leads'] ?? null,
        hqStaff: $persona['hq'] ?? null,
        username: 'Someone.X', forumUserId: 1, cavId: 1, rankShort: 'SGT', rank: 'Sergeant',
    );

    expect(TutorialSteps::idsFor($persona))->toBe($steps);
})->with([
    'section leader' => [['leads' => UnitType::Section], ['rollcall', 'weekly-report', 'roster']],
    'platoon leader' => [['leads' => UnitType::Platoon, 'hq' => UnitType::Platoon], ['rollcall', 'weekly-report', 'staff-report', 'roster']],
    'company HQ staff' => [['hq' => UnitType::Company], ['staff-report', 'roster']],
    'trooper' => [[], ['roster']],
    'admin' => [['admin' => true], ['rollcall', 'weekly-report', 'roster', 'admin']],
]);

it('opens every step page of a platoon leader and an Admin in the tutorial', function (bool $admin) {
    $platoon = Unit::factory()->create(['type' => UnitType::Platoon]);
    $leader = User::factory()->commanding($platoon)->create();
    Trooper::query()->where('cav_id', $leader->cav_id)->first()->forceFill(['primary_section_id' => $platoon->id])->save();
    if ($admin) {
        $leader->forceFill(['is_admin' => true])->save();
    }

    $this->actingAs($leader)->post('/tutorial')->assertRedirect();
    $steps = $this->get('/home')->assertOk()->viewData('page')['props']['tutorialMode']['steps'];

    expect(array_column($steps, 'id'))->toBe($admin
        ? ['rollcall', 'weekly-report', 'staff-report', 'roster', 'admin']
        : ['rollcall', 'weekly-report', 'staff-report', 'roster']);
    foreach ($steps as $step) {
        $r = $this->get($step['href']);
        if ($r->status() === 302) {
            $r = $this->get($r->headers->get('Location'));
        } expect($r->status())->toBe(200, $step['href']);
    }
})->with(['platoon leader' => false, 'Admin' => true]);

it('serves the blue tutorial icons in the tutorial and the usual ones outside it', function () {
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->get('/home')->assertSee('href="/favicon-32x32.png?v=', false);
    $this->post('/tutorial');
    $this->get('/home')->assertSee('href="/tutorial-icons/favicon-32x32.png?v=', false);
    expect(file_exists(public_path('tutorial-icons/favicon.ico')))->toBeTrue();
    // A public/tutorial folder would shadow the POST /tutorial route on the web server.
    expect(is_dir(public_path('tutorial')))->toBeFalse();
});

it('notes starting, starting over and leaving the tutorial in the real audit log, against the person', function () {
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->post('/tutorial');
    $this->post('/tutorial/restart');
    $this->delete('/tutorial');

    $entries = AuditLogEntry::query()->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe(['tutorial.started', 'tutorial.restarted', 'tutorial.exited'])
        ->and($entries->pluck('actor_id')->unique()->all())->toBe([$leader->id])
        ->and($entries->pluck('target_id')->map(fn ($id) => (int) $id)->unique()->all())->toBe([$leader->id]);
});

// The fixing problems tutorial (TutorialTrack::FixProblems).

function fixTroopers(int $userId): array
{
    return inTutorial($userId, fn () => [
        'madeUp' => app(TutorialPracticeRepository::class)->trooperByUsername(PracticeWorld::MADE_UP)->id,
        'owes' => app(TutorialPracticeRepository::class)->trooperByUsername(PracticeWorld::OWES_MAKEUP)->id,
        'guest' => app(TutorialPracticeRepository::class)->trooperByUsername(PracticeWorld::GUEST)->id,
        'other' => app(TutorialPracticeRepository::class)->unitByCallsign(PracticeWorld::OTHER_SECTION)->id,
    ]);
}

it('starts the fixing problems tutorial for a section leader, on its own steps', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $section = null;

    $this->actingAs($leader)->post('/tutorial', ['track' => 'fix-problems'])->assertRedirect();
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();

    $this->get("/rollcall/{$section}?week={$week}")->assertOk()->assertInertia(fn ($page) => $page
        ->where('tutorialMode.title', 'Fixing problems tutorial')
        ->where('tutorialMode.steps', fn ($steps) => collect($steps)->pluck('id')->all() === ['makeup', 'guest', 'blocked-report']));

    // Starting over keeps the tutorial it runs.
    $this->post('/tutorial/restart')->assertRedirect();
    $this->get("/rollcall/{$section}?week={$week}")->assertInertia(fn ($page) => $page->where('tutorialMode.title', 'Fixing problems tutorial'));
});

it('offers the fixing problems tutorial only to someone who leads a unit', function () {
    config(['portal.docs' => true]);
    $trooper = User::factory()->serving()->create();

    $this->actingAs($trooper)->post('/tutorial', ['track' => 'fix-problems'])->assertRedirect()->assertSessionHas('notice');
    expect(session('tutorial'))->toBeNull();
    $this->get('/docs')->assertInertia(fn ($page) => $page->where('fixTutorial', false));

    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->get('/docs')->assertInertia(fn ($page) => $page->where('fixTutorial', true));
});

it('walks a platoon leader through a make-up, a guest, a blocked report and a missing one', function () {
    $platoon = Unit::factory()->create(['type' => UnitType::Platoon]);
    $leader = User::factory()->commanding($platoon)->create();
    $this->actingAs($leader)->post('/tutorial', ['track' => 'fix-problems'])->assertRedirect();
    $section = practiceSectionId($leader->id);
    $week = WeekOf::reporting(CarbonImmutable::now())->toDateString();
    $ids = fixTroopers($leader->id);
    $steps = function () use ($section, $week) {
        $steps = null;
        $this->get("/rollcall/{$section}?week={$week}")->assertInertia(function ($page) use (&$steps) {
            $steps = collect($page->toArray()['props']['tutorialMode']['steps'])->keyBy('id');
        });

        return $steps;
    };

    expect($steps()->keys()->all())->toBe(['makeup', 'guest', 'blocked-report', 'missing-report'])
        ->and($steps()['makeup']['highlight'])->toContain('[data-trooper="'.$ids['madeUp'].'"]');

    // The make-up.
    $this->postJson("/rollcall/{$section}", ['week' => $week, 'marks' => [['trooper_id' => $ids['madeUp'], 'status' => 'makeup', 'makeup' => ['kind' => 'server_hour', 'note' => 'Training server, SSG Smith present']]]])->assertOk();
    expect($steps()['makeup']['done'])->toBeTrue();

    // The guest, who gets a make-up on 2nd Section's roll call.
    $this->postJson("/rollcall/{$section}/guests", ['week' => $week, 'trooper_id' => $ids['guest']])->assertOk();
    expect($steps()['guest']['done'])->toBeTrue()
        ->and(inTutorial($leader->id, fn () => Attendance::query()->where('trooper_id', $ids['guest'])
            ->whereHas('sectionPractice', fn ($q) => $q->where('section_id', $ids['other'])->where('week_start', WeekOf::reporting(CarbonImmutable::now('UTC'))))
            ->value('status')))->toBe(AttendanceStatus::Makeup);

    // The blocked report: refused until the practice is confirmed, then sent with Trial.B's miss and make-up answered.
    $send = fn () => $this->post("/reports/{$section}/{$week}/send", [
        'reason' => 'Weekly report',
        'notes' => '',
        'unaccounted' => [['trooper_id' => $ids['owes'], 'reason' => 'no_reason']],
        'makeup_checks' => [['trooper_id' => $ids['owes'], 'done' => false]],
    ]);
    $this->get("/reports/{$section}/{$week}")->assertOk();
    $send();
    expect($steps()['blocked-report']['checklist'][2]['done'])->toBeFalse()
        ->and($steps()['blocked-report']['highlight'])->toStartWith('[data-check="confirmed"] a, [data-testid="confirm-practice"], [data-testid="menu-confirm-practice"]');
    $this->postJson("/rollcall/{$section}/confirm", ['week' => $week])->assertOk();
    // Confirmed: Reports from the roll call, the section on the roll-up, then the reason before the send.
    expect(array_column($steps()['blocked-report']['checklist'], 'label')[0])->toBe('Confirm the practice')
        ->and($steps()['blocked-report']['highlight'])->toContain('body:has([data-step]) [data-testid="nav-Reports"]')
        ->and($steps()['blocked-report']['highlight'])->toContain('[data-report-unit="'.$section.'"] [data-testid="open-report"]')
        ->and($steps()['blocked-report']['highlight'])->toContain('[data-check="unaccounted"]:not([data-done])')
        ->and($steps()['blocked-report']['highlight'])->toContain('body:has([data-check="unaccounted"][data-done]) :is(');
    $send()->assertSessionHasNoErrors();
    expect($steps()['blocked-report']['checklist'][2]['done'])->toBeTrue()
        ->and($steps()['blocked-report']['done'])->toBeTrue();

    // The missing report: the copy is ticked in the browser, the roll call from the visit.
    $missing = $steps()['missing-report'];
    expect($missing['checklist'][0]['click'])->toBe('[data-report-unit="'.$ids['other'].'"] [data-testid="copy-reminder"], [data-reminder-unit="'.$ids['other'].'"]')
        ->and($missing['highlight'])->toContain('[data-row-id="'.$ids['other'].'"]')
        ->and($missing['highlight'])->toContain('[data-report-unit="'.$ids['other'].'"] :is([data-testid="copy-reminder"], [data-testid="open-rollcall"])')
        ->and($missing['highlight'])->toContain('body:not(:has([data-check])) nav[aria-label="Report mode"] a[href="/reports"]');
    $this->get("/rollcall/{$ids['other']}?week={$week}")->assertOk();
    // Opening the roll call first leaves the copy to do, so the way to it stays blue.
    expect($steps()['missing-report']['checklist'][1]['done'])->toBeTrue()
        ->and($steps()['missing-report']['done'])->toBeFalse()
        ->and($steps()['missing-report']['highlight'])->toContain('[data-testid="copy-reminder"]');
});

it('ignores a track that is not a single word, starting the basics tutorial', function () {
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->post('/tutorial', ['track' => ['fix-problems']])->assertRedirect();
    expect(session('tutorial')['track'] ?? null)->toBe('basics');
});

it('lets nobody save or remove a patch in the tutorial, whose practice copy holds no files', function () {
    Storage::fake(UnitPatchFiles::DISK);
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->post('/tutorial')->assertRedirect();
    $section = practiceSectionId($leader->id);

    $this->post("/units/{$section}/patch", ['patch' => UploadedFile::fake()->createWithContent('patch.png', PatchFixtures::png(16, 16))])->assertForbidden();
    $this->delete("/units/{$section}/patch")->assertForbidden();
    expect(Storage::disk(UnitPatchFiles::DISK)->allFiles())->toBe([]);

    // Unit settings offers no patch upload there either.
    $this->get("/unit-settings/{$section}")->assertInertia(fn ($page) => $page->where('can.editPatch', false)->where('settings.patch', null));
});
