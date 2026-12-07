<?php

use App\Models\AuditLogEntry;
use App\Models\SectionPractice;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

// 3.10 / AD-20, AD-16, AD-8: "Mark rollcall posted" records the leader's manual forum post.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'path' => '920/']);
    $this->leader = User::factory()->commanding($this->section)->create(['username' => 'Vasquez.R']);
});

it('records when and by whom the rollcall was posted, and shows it on the page', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])
        ->assertOk()
        ->assertJsonPath('posted', ['at' => '2026-10-08T16:20:00+00:00', 'by' => 'Vasquez.R', 'threadUrl' => null, 'canUndo' => false]);

    expect(AuditLogEntry::query()->where('action', 'rollcall.posted')->count())->toBe(1);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn ($page) => $page->where('practice.posted', ['at' => '2026-10-08T16:20:00+00:00', 'by' => 'Vasquez.R', 'threadUrl' => null, 'canUndo' => false]));
});

it('shows a week never marked posted as not posted', function () {
    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn ($page) => $page->where('practice.posted', null));
});

it('lets a past week and next week be marked posted, but never a week after next', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-09-26'])->assertOk();
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-10'])->assertOk();
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-17'])->assertStatus(422);

    expect(SectionPractice::query()->orderBy('week_start')->pluck('week_start')->map->toDateString()->all())->toBe(['2026-09-26', '2026-10-10']);
});

it('refuses a section outside the leader\'s scope (AD-8)', function () {
    $this->actingAs(User::factory()->serving()->create())->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])
        ->assertForbidden();

    expect(SectionPractice::query()->count())->toBe(0);
});

it('rejects a missing week, and answers an id outside scope with 403', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", [])->assertStatus(422);
    $this->actingAs($this->leader)->postJson('/rollcall/999999/posted', ['week' => '2026-10-03'])->assertForbidden();
});

it('refuses a unit that is not a section, even for an admin', function () {
    $platoon = Unit::factory()->create(['type' => UnitType::Platoon, 'path' => '921/']);

    $this->actingAs(User::factory()->admin()->create())->postJson("/rollcall/{$platoon->id}/posted", ['week' => '2026-10-03'])
        ->assertStatus(422);
});

it('makes no outbound call — the portal never posts to the forum (AD-20)', function () {
    Http::preventStrayRequests();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])->assertOk();
});

it('refuses to mark a week posted once its report has been sent, as locked (AD-12)', function () {
    WeeklyReport::factory()->sent()->create(['unit_id' => $this->section->id, 'week_start' => '2026-10-03']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])
        ->assertStatus(409)->assertJson(['locked' => true, 'message' => 'The report for this week has been sent, so its roll call is locked.']);

    expect(SectionPractice::query()->whereNotNull('rollcall_posted_at')->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'rollcall.posted')->count())->toBe(0);
});

it('keeps the forum thread the roll call was posted in, and a later mark without one keeps it (#703)', function () {
    config(['services.sevencav.base_url' => 'https://7cav.us']);
    $url = 'https://7cav.us/threads/1-1-a-roll-call.123/';

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03', 'thread_url' => " {$url} "])
        ->assertOk()->assertJsonPath('posted.threadUrl', $url);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])
        ->assertOk()->assertJsonPath('posted.threadUrl', $url);

    expect(SectionPractice::query()->sole()->rollcall_thread_url)->toBe($url);
});

it('refuses a thread link that is not on the forum, and writes nothing (#703)', function (string $link) {
    config(['services.sevencav.base_url' => 'https://7cav.us']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03', 'thread_url' => $link])
        ->assertStatus(422)->assertJsonPath('message', 'Paste the link to the roll call thread on the forum.');

    expect(SectionPractice::query()->count())->toBe(0);
})->with([
    'another site' => 'https://example.com/threads/1/',
    'a look-alike host' => 'https://7cav.us.example.com/threads/1/',
    'not https' => 'http://7cav.us/threads/1/',
    'not a link' => 'roll call thread',
]);

// #766: unticking "I edited the forum post" after a misclick puts back the stamp the tick replaced.
it('puts back the stamp a mark posted replaced, once, audited', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])->assertOk();
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-09 18:00:00', 'UTC'));
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])
        ->assertJsonPath('posted.at', '2026-10-09T18:00:00+00:00');

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted/undo", ['week' => '2026-10-03'])
        ->assertOk()
        ->assertJsonPath('posted', ['at' => '2026-10-08T16:20:00+00:00', 'by' => 'Vasquez.R', 'threadUrl' => null, 'canUndo' => false]);

    expect(AuditLogEntry::query()->where('action', 'rollcall.post_undone')->count())->toBe(1);

    // The undo is used up: a second one has nothing to put back, and changes nothing.
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted/undo", ['week' => '2026-10-03'])->assertStatus(422);
    expect(SectionPractice::query()->sole()->rollcall_posted_at->toIso8601String())->toBe('2026-10-08T16:20:00+00:00');
});

it('never undoes the first stamp, which is the post itself, and says so with canUndo', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])
        ->assertJsonPath('posted.canUndo', false);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted/undo", ['week' => '2026-10-03'])->assertStatus(422);
    expect(SectionPractice::query()->sole()->rollcall_posted_at)->not->toBeNull();

    // An edit after it can be undone, and the page knows it.
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])
        ->assertJsonPath('posted.canUndo', true);
    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}?week=2026-10-03")
        ->assertInertia(fn ($page) => $page->where('practice.posted.canUndo', true));
});

it('refuses an undo with nothing marked, outside scope, or once the report is sent', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted/undo", ['week' => '2026-10-03'])->assertStatus(422);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted", ['week' => '2026-10-03'])->assertOk();

    $this->actingAs(User::factory()->serving()->create())->postJson("/rollcall/{$this->section->id}/posted/undo", ['week' => '2026-10-03'])
        ->assertForbidden();

    WeeklyReport::factory()->sent()->create(['unit_id' => $this->section->id, 'week_start' => '2026-10-03']);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/posted/undo", ['week' => '2026-10-03'])
        ->assertStatus(409)->assertJson(['locked' => true]);

    expect(SectionPractice::query()->sole()->rollcall_posted_at)->not->toBeNull();
});
