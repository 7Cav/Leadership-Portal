<?php

use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\Requests\FetchDiscordLinksRequest;
use App\Integration\Cavbot\Requests\SendDirectMessagesRequest;
use App\Models\AuditLogEntry;
use App\Models\DiscordLink;
use App\Models\DiscordMessage;
use App\Models\SectionPractice;
use App\Models\SyncRun;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Sync\SyncDiscordLinksHandler;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

// Epic 9.1 "Ping on Discord": a leader pings one unsigned trooper to sign, or a section leader to post, through cavbot2.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $this->platoon = Unit::factory()->create(['type' => UnitType::Platoon, 'path' => '920/']);
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'path' => '920/930/', 'parent_id' => $this->platoon->id]);
    $this->leader = User::factory()->commanding($this->section)->create(['username' => 'Vasquez.R']);
    $this->platoonLeader = User::factory()->commanding($this->platoon)->create(['username' => 'Hicks.D']);

    $place = function (array $attributes) {
        $trooper = Trooper::factory()->create($attributes);
        $trooper->forceFill(['primary_section_id' => $this->section->id])->save();

        return $trooper;
    };

    $this->unsigned = $place(['username' => 'Able.A', 'forum_user_id' => 101]);
    $this->noForum = $place(['username' => null, 'forum_user_id' => null]);
});

function pingCavbot(): void
{
    config(['services.cavbot' => ['base_url' => 'https://bot.example.test', 'api_key' => 'secret']]);
    app()->forgetInstance(CavbotApi::class);
}

function postedRollcall(Unit $section): void
{
    SectionPractice::factory()->create([
        'section_id' => $section->id,
        'week_start' => '2026-10-03',
        'rollcall_posted_at' => now(),
        'rollcall_thread_url' => 'https://7cav.us/threads/roll-call.9/',
    ]);
}

function ping(User $user, array $body)
{
    return test()->actingAs($user)->postJson('/discord/ping', $body + ['week' => '2026-10-03']);
}

it('answers 404 without cavbot2', function () {
    postedRollcall($this->section);

    ping($this->leader, ['section' => $this->section->id, 'trooper' => $this->unsigned->id, 'reason' => 'rollcall-sign'])
        ->assertNotFound()->assertJson(['not_configured' => true]);
});

it('pings an unsigned trooper to sign, with the thread link, and audits it', function () {
    pingCavbot();
    postedRollcall($this->section);
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [101], 'unknown' => []])]);

    ping($this->leader, ['section' => $this->section->id, 'trooper' => $this->unsigned->id, 'reason' => 'rollcall-sign'])
        ->assertOk()->assertJsonPath('last.outcome', 'sent');

    $mock->assertSent(fn ($request, $response) => $response->getPendingRequest()->body()->all()['url'] === 'https://7cav.us/threads/roll-call.9/'
        && $response->getPendingRequest()->body()->all()['reason'] === 'rollcall-sign'
        && $response->getPendingRequest()->body()->all()['recipients'] === [['forum_user_id' => 101, 'username' => 'Able.A']]);
    expect(DiscordMessage::query()->sole()->sender_id)->toBe($this->leader->id)
        ->and(AuditLogEntry::query()->where('action', 'discord.ping.sign')->count())->toBe(1);
});

it('refuses a sign ping before the roll call is posted', function () {
    pingCavbot();
    $mock = MockClient::global([]);

    ping($this->leader, ['section' => $this->section->id, 'trooper' => $this->unsigned->id, 'reason' => 'rollcall-sign'])->assertStatus(422);
    $mock->assertNothingSent();
});

it('refuses a trooper with no forum account, or one known to have no Discord linked', function () {
    pingCavbot();
    postedRollcall($this->section);
    $mock = MockClient::global([]);
    DiscordLink::query()->create(['forum_user_id' => 101, 'linked' => false, 'checked_at' => now()]);

    ping($this->leader, ['section' => $this->section->id, 'trooper' => $this->noForum->id, 'reason' => 'rollcall-sign'])->assertStatus(422);
    ping($this->leader, ['section' => $this->section->id, 'trooper' => $this->unsigned->id, 'reason' => 'rollcall-sign'])->assertStatus(422);
    $mock->assertNothingSent();
});

it('lists the roll call\'s troopers with no Discord linked as a list, whichever of them it is', function () {
    pingCavbot();
    postedRollcall($this->section);
    $last = Trooper::factory()->create(['username' => 'Zulu.Z', 'forum_user_id' => 103]);
    $last->forceFill(['primary_section_id' => $this->section->id])->save();
    DiscordLink::query()->create(['forum_user_id' => 103, 'linked' => false, 'checked_at' => now()]);

    // Not the first trooper on the roll call: the page reads `unlinked` as an array, never an object keyed by position.
    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn ($page) => $page->where('discordPings.unlinked', [$last->id]));
});

it('asks to confirm a second ping within the hour, and stops at the daily limit', function () {
    pingCavbot();
    postedRollcall($this->section);
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [101], 'unknown' => []])]);
    $body = ['section' => $this->section->id, 'trooper' => $this->unsigned->id, 'reason' => 'rollcall-sign'];

    ping($this->leader, $body)->assertOk();
    ping($this->leader, $body)->assertStatus(409)->assertJson(['confirm' => true]);
    ping($this->leader, $body + ['confirm' => true])->assertOk();
    ping($this->leader, $body + ['confirm' => true])->assertOk();
    ping($this->leader, $body + ['confirm' => true])->assertStatus(429)->assertJson(['limit' => true]);
    $mock->assertSentCount(3);
});

it('says nothing was sent when cavbot2 is down, and logs nothing', function () {
    pingCavbot();
    postedRollcall($this->section);
    MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['message' => 'down'], 503)]);

    ping($this->leader, ['section' => $this->section->id, 'trooper' => $this->unsigned->id, 'reason' => 'rollcall-sign'])
        ->assertStatus(503)->assertJson(['unavailable' => true]);
    expect(DiscordMessage::query()->count())->toBe(0);
});

it('lets the platoon leader ping the section leader to post, but not the section leader', function () {
    pingCavbot();
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [], 'unknown' => []])]);

    ping($this->leader, ['section' => $this->section->id, 'reason' => 'rollcall-post'])->assertForbidden();
    ping($this->platoonLeader, ['section' => $this->section->id, 'reason' => 'rollcall-post'])->assertOk();

    $mock->assertSentCount(1);
    expect(AuditLogEntry::query()->where('action', 'discord.ping.post')->count())->toBe(1);
});

it('refuses another section\'s trooper outside the leader\'s scope', function () {
    pingCavbot();
    $other = Unit::factory()->create(['type' => UnitType::Section, 'path' => '940/']);

    ping($this->leader, ['section' => $other->id, 'trooper' => $this->unsigned->id, 'reason' => 'rollcall-sign'])->assertForbidden();
});

it('remembers which forum accounts have Discord linked from the daily check', function () {
    pingCavbot();
    MockClient::global([FetchDiscordLinksRequest::class => MockResponse::make(['linked' => [101], 'unlinked' => []])]);

    expect(SyncDiscordLinksHandler::isConfigured())->toBeTrue();
    $this->artisan('portal:sync-discord-links --now')->assertSuccessful();

    expect(DiscordLink::query()->find(101)?->linked)->toBeTrue()
        ->and(SyncRun::query()->where('source', SyncRun::SOURCE_DISCORD_LINKS)->sole()->status)->not->toBeNull();
});

it('refuses the link check without cavbot2', function () {
    $this->artisan('portal:sync-discord-links --now')->assertFailed();
});
