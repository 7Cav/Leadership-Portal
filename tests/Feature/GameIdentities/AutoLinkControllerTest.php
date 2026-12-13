<?php

use App\Commands\GameIdentities\AutoLink\AutoLinkResult;
use App\Commands\GameIdentities\AutoLink\AutoLinkStatus;
use App\Commands\GameIdentities\AutoLink\LinkMissingIdentitiesHandler;
use App\Jobs\LinkMissingIdentitiesJob;
use App\Models\AuditLogEntry;
use App\Models\GameIdentityRejection;
use App\Models\IdentitySource;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

// #1002: Find missing IDs and Undo on Game identities, and the console command.

beforeEach(function () {
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'path' => '930/']);
    $this->leader = User::factory()->commanding($this->section)->create();
    $this->trooper = Trooper::factory()->create(['username' => 'Ortega.M']);
    $this->trooper->forceFill(['primary_section_id' => $this->section->id])->save();
});

function autoLinked(Trooper $trooper, IdentitySource $source = IdentitySource::Auto): TrooperGameIdentity
{
    return TrooperGameIdentity::factory()->create(['trooper_id' => $trooper->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000001', 'source' => $source]);
}

it('queues Find missing IDs for a leader, and the page says it is queued', function () {
    Queue::fake();

    $this->actingAs($this->leader)->post('/game-identities/auto-link')->assertRedirect();

    Queue::assertPushed(LinkMissingIdentitiesJob::class, fn (LinkMissingIdentitiesJob $job) => $job->triggeredBy === $this->leader->id);
    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page->where('autoLink.status', 'queued'));
});

it('shows the result of the run the viewer started, and nobody else\'s', function () {
    AutoLinkStatus::finished($this->leader->id, new AutoLinkResult([], [], []));
    $other = User::factory()->commanding(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']))->create();

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('autoLink.status', 'done')
        ->where('autoLink.summary', 'Linked 0 troopers, left 0 for a leader.'));
    $this->actingAs($other)->get('/game-identities')->assertInertia(fn (Assert $page) => $page->where('autoLink', null));
});

it('refuses Find missing IDs to someone who may change nobody', function () {
    Queue::fake();

    $this->actingAs(User::factory()->serving()->create())->post('/game-identities/auto-link')->assertForbidden();

    Queue::assertNothingPushed();
});

it('undoes an automatic link: the identity goes, the pair is rejected, and it is audited', function () {
    autoLinked($this->trooper);

    $this->actingAs($this->leader)->delete("/game-identities/{$this->trooper->id}/hll/auto")->assertRedirect();

    expect(TrooperGameIdentity::query()->count())->toBe(0);
    $rejection = GameIdentityRejection::query()->sole();
    expect($rejection->trooper_id)->toBe($this->trooper->id)
        ->and($rejection->platform_id)->toBe('76561190000000001')
        ->and($rejection->rejected_by)->toBe($this->leader->id);
    expect(AuditLogEntry::query()->where('action', 'game_identity.auto_rejected')->sole()->actor_id)->toBe($this->leader->id);
});

it('does not undo a link a leader made', function () {
    autoLinked($this->trooper, IdentitySource::Typed);

    $this->actingAs($this->leader)->delete("/game-identities/{$this->trooper->id}/hll/auto")->assertSessionHasErrors('undo');

    expect(TrooperGameIdentity::query()->count())->toBe(1)->and(GameIdentityRejection::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'game_identity.auto_rejected')->count())->toBe(0);
});

it('refuses an Undo outside the leader\'s scope', function () {
    autoLinked($this->trooper);
    $other = User::factory()->commanding(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']))->create();

    $this->actingAs($other)->delete("/game-identities/{$this->trooper->id}/hll/auto")->assertForbidden();

    expect(TrooperGameIdentity::query()->count())->toBe(1);
});

it('queues the link from the console, and lists a dry run without writing', function () {
    Queue::fake();

    $this->artisan('portal:link-game-identities')->expectsOutput('Game identity link queued.')->assertSuccessful();
    Queue::assertPushed(LinkMissingIdentitiesJob::class, fn (LinkMissingIdentitiesJob $job) => $job->triggeredBy === 'system');

    $this->artisan('portal:link-game-identities --dry-run')->expectsOutputToContain('Would link 0 troopers')->assertSuccessful();
});

it('is scheduled nightly', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'portal:link-game-identities'));

    expect($event?->expression)->toBe('45 4 * * *');
});

it('shows the result once the queued run has finished, and a failure however the job failed', function () {
    app()->instance(LinkMissingIdentitiesHandler::class, app(LinkMissingIdentitiesHandler::class));
    (new LinkMissingIdentitiesJob($this->leader->id))->handle(app(LinkMissingIdentitiesHandler::class));
    expect(AutoLinkStatus::of($this->leader->id)['status'])->toBe('done');

    (new LinkMissingIdentitiesJob($this->leader->id))->failed(new RuntimeException('timed out'));
    expect(AutoLinkStatus::of($this->leader->id)['status'])->toBe('failed');
});

it('waits for a run already going instead of failing on its first release', function () {
    $job = new LinkMissingIdentitiesJob(1);

    expect($job->retryUntil()->getTimestamp())->toBeGreaterThan(now()->addMinutes(30)->getTimestamp())
        ->and($job->maxExceptions)->toBe(1);
});
