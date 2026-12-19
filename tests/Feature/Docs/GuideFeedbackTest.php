<?php

use App\Authorization\ViewAs;
use App\Authorization\ViewAsKind;
use App\Authorization\ViewAsTarget;
use App\Docs\GuideLibrary;
use App\Docs\GuideParser;
use App\Models\GuideFeedback;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\UnitCommandMapping;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Inertia\Testing\AssertableInertia as Assert;

// "Did this answer your question?" under a guide: every press is logged with who pressed it, and only an Admin sees
// the share of each answer (each person counted once, by their latest press) and the log.

beforeEach(function () {
    config(['portal.docs' => true]);
    app()->instance(GuideLibrary::class, new GuideLibrary(new GuideParser, base_path('tests/Fixtures/docs'), base_path('tests/Fixtures/docs')));

    $repo = app(UnitRepository::class);
    $regiment = $repo->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $section = $repo->create(UnitType::Section, '1st Section', '1/1/A/1-7', $regiment->id);

    Trooper::factory()->create(['cav_id' => 900, 'status' => TrooperStatus::Combat]);
    $this->trooper = User::factory()->create(['cav_id' => 900, 'username' => 'Taylor.C']);

    UnitCommandMapping::factory()->create(['unit_id' => $section->id, 'cav_position_id' => 5900]);
    Trooper::factory()->create(['cav_id' => 901, 'cav_position_id' => 5900, 'status' => TrooperStatus::Combat]);
    $this->leader = User::factory()->create(['cav_id' => 901, 'username' => 'Jay.JH']);

    $this->admin = User::factory()->admin()->create();
});

it('logs who pressed Yes or No on a guide', function () {
    $this->actingAs($this->leader)->post('/docs/weekly-rollcall/run-rollcall/feedback', ['answer' => 'yes'])->assertRedirect();
    $this->actingAs($this->trooper)->post('/docs/basics/sign-in/feedback', ['answer' => 'no'])->assertRedirect();

    expect(GuideFeedback::query()->orderBy('id')->get()->map(fn (GuideFeedback $row) => [$row->user_id, $row->guide, $row->helpful])->all())->toBe([
        [$this->leader->id, 'weekly-rollcall/run-rollcall', true],
        [$this->trooper->id, 'basics/sign-in', false],
    ]);
});

it('refuses an answer that is not Yes or No, and a guide the reader may not read', function () {
    $this->actingAs($this->leader)->post('/docs/weekly-rollcall/run-rollcall/feedback', ['answer' => 'maybe'])->assertSessionHasErrors('answer');
    $this->actingAs($this->trooper)->post('/docs/weekly-rollcall/run-rollcall/feedback', ['answer' => 'yes'])->assertNotFound();
    $this->actingAs($this->leader)->post('/docs/basics/no-such-guide/feedback', ['answer' => 'yes'])->assertNotFound();

    config(['portal.docs' => false]);
    $this->actingAs($this->leader)->post('/docs/basics/sign-in/feedback', ['answer' => 'yes'])->assertNotFound();

    expect(GuideFeedback::query()->count())->toBe(0);
});

it('shows an Admin each answer as a share with its count and every press, newest first', function () {
    $this->travelTo('2026-12-18 10:00:00');
    $this->actingAs($this->leader)->post('/docs/basics/sign-in/feedback', ['answer' => 'no']);
    $this->travelTo('2026-12-18 11:00:00');
    $this->actingAs($this->trooper)->post('/docs/basics/sign-in/feedback', ['answer' => 'yes']);
    // The leader changes their mind: only their latest press counts, both stay in the log.
    $this->travelTo('2026-12-18 12:00:00');
    $this->actingAs($this->leader)->post('/docs/basics/sign-in/feedback', ['answer' => 'yes']);
    $this->actingAs($this->admin)->post('/docs/admin/games/feedback', ['answer' => 'no']);

    $this->actingAs($this->admin)->get('/docs/basics/sign-in')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('ratings.total', 2)
        ->where('ratings.yes', ['count' => 2, 'percent' => 100])
        ->where('ratings.no', ['count' => 0, 'percent' => 0])
        ->has('ratings.log', 3)
        ->where('ratings.log.0.user', 'Jay.JH')
        ->where('ratings.log.0.answer', 'yes')
        ->where('ratings.log.0.at', '2026-12-18T12:00:00+00:00')
        ->where('ratings.log.1.user', 'Taylor.C')
        ->where('ratings.log.2.answer', 'no'));
});

it('rounds the shares so they add up to 100', function () {
    foreach ([$this->leader, $this->trooper] as $user) {
        $this->actingAs($user)->post('/docs/basics/sign-in/feedback', ['answer' => 'yes']);
    }
    $this->actingAs($this->admin)->post('/docs/basics/sign-in/feedback', ['answer' => 'no']);

    $this->actingAs($this->admin)->get('/docs/basics/sign-in')->assertInertia(fn (Assert $page) => $page
        ->where('ratings.yes', ['count' => 2, 'percent' => 67])
        ->where('ratings.no', ['count' => 1, 'percent' => 33]));
});

it('shows readers who are not Admins no answers', function () {
    $this->actingAs($this->leader)->post('/docs/basics/sign-in/feedback', ['answer' => 'yes']);

    $this->actingAs($this->leader)->get('/docs/basics/sign-in')->assertInertia(fn (Assert $page) => $page->where('ratings', null));
    $this->actingAs($this->trooper)->get('/docs/basics/sign-in')->assertInertia(fn (Assert $page) => $page->where('ratings', null));
});

it('logs nothing during a view as, and shows the previewing Admin no answers', function () {
    app(ViewAs::class)->enter($this->admin, new ViewAsTarget(ViewAsKind::User, $this->trooper->id));

    // A view as is read only; the page does not send the press then.
    $this->actingAs($this->admin)->post('/docs/basics/sign-in/feedback', ['answer' => 'yes'])->assertForbidden();
    $this->actingAs($this->admin)->get('/docs/basics/sign-in')->assertInertia(fn (Assert $page) => $page->where('ratings', null));

    expect(GuideFeedback::query()->count())->toBe(0);
});

it('logs the same answer from the same person once, and logs it again only when it changes', function () {
    foreach (['yes', 'yes', 'no', 'no', 'yes'] as $answer) {
        $this->actingAs($this->leader)->post('/docs/basics/sign-in/feedback', ['answer' => $answer])->assertRedirect();
    }
    // Another guide and another person keep their own answers.
    $this->actingAs($this->leader)->post('/docs/weekly-rollcall/run-rollcall/feedback', ['answer' => 'yes']);
    $this->actingAs($this->trooper)->post('/docs/basics/sign-in/feedback', ['answer' => 'yes']);

    expect(GuideFeedback::query()->orderBy('id')->get()->map(fn (GuideFeedback $row) => [$row->user_id, $row->guide, $row->helpful])->all())->toBe([
        [$this->leader->id, 'basics/sign-in', true],
        [$this->leader->id, 'basics/sign-in', false],
        [$this->leader->id, 'basics/sign-in', true],
        [$this->leader->id, 'weekly-rollcall/run-rollcall', true],
        [$this->trooper->id, 'basics/sign-in', true],
    ]);
});

it('drops the repeated answers logged before repeats were skipped', function () {
    $rows = [
        [$this->leader->id, 'basics/sign-in', true],
        [$this->leader->id, 'basics/sign-in', true],
        [$this->trooper->id, 'basics/sign-in', true],
        [$this->leader->id, 'basics/sign-in', false],
        [$this->leader->id, 'basics/sign-in', false],
        [$this->leader->id, 'admin/games', false],
    ];
    foreach ($rows as [$user, $guide, $helpful]) {
        GuideFeedback::query()->create(['user_id' => $user, 'guide' => $guide, 'helpful' => $helpful, 'created_at' => now()]);
    }

    (require database_path('migrations/2026_12_19_100000_remove_repeated_guide_feedback.php'))->up();

    expect(GuideFeedback::query()->orderBy('id')->get()->map(fn (GuideFeedback $row) => [$row->user_id, $row->guide, $row->helpful])->all())->toBe([
        [$this->leader->id, 'basics/sign-in', true],
        [$this->trooper->id, 'basics/sign-in', true],
        [$this->leader->id, 'basics/sign-in', false],
        [$this->leader->id, 'admin/games', false],
    ]);
});
