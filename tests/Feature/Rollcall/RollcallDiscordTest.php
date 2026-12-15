<?php

use App\Commands\Attendance\DiscordMessageRefusedException;
use App\Commands\Attendance\MessageOnDiscord;
use App\Commands\Attendance\MessageOnDiscordHandler;
use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\Requests\SendDirectMessagesRequest;
use App\Models\Attendance;
use App\Models\AuditLogEntry;
use App\Models\Loa;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

// 0.9.0 "PM the unsigned": "Message on Discord" on the signatures step sends one DM per trooper through cavbot2, audited,
// only while cavbot2 is configured, and at most once an hour per kind for a section-week.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'path' => '930/']);
    $this->leader = User::factory()->commanding($this->section)->create(['username' => 'Vasquez.R']);

    $place = function (array $attributes) {
        $trooper = Trooper::factory()->create($attributes);
        $trooper->forceFill(['primary_section_id' => $this->section->id])->save();

        return $trooper;
    };

    $this->unsigned = $place(['username' => 'Able.A', 'forum_user_id' => 101]);
    $this->unlinked = $place(['username' => 'Baker.B', 'forum_user_id' => 102]);
    $this->signed = $place(['username' => 'Charlie.C', 'forum_user_id' => 103]);
    $this->onLeave = $place(['username' => 'Delta.D', 'forum_user_id' => 104]);
    $this->recruit = $place(['username' => 'Echo.E', 'forum_user_id' => 105, 'tis' => '2026-10-04']);
    $this->noForum = $place(['username' => null, 'forum_user_id' => null]);

    Loa::factory()->create(['trooper_id' => $this->onLeave->id, 'starts_at' => '2026-10-01', 'ends_at' => '2026-10-20']);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}", [
        'week' => '2026-10-03',
        'marks' => [['trooper_id' => $this->signed->id, 'rollcall' => 'will_attend']],
    ])->assertOk();
});

function configureCavbot(): void
{
    config(['services.cavbot' => ['base_url' => 'https://bot.example.test', 'api_key' => 'secret']]);
    app()->forgetInstance(CavbotApi::class);
}

function messageOnDiscord(User $user, int $unitId, string $kind = 'unsigned', string $week = '2026-10-03')
{
    return test()->actingAs($user)->postJson("/rollcall/{$unitId}/discord/{$kind}", ['week' => $week]);
}

it('offers Discord on the page only while cavbot2 is configured', function () {
    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn ($page) => $page->where('discord', false));

    configureCavbot();

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn ($page) => $page->where('discord', true));
});

it('answers 404 and sends nothing while cavbot2 is not configured', function () {
    $mock = MockClient::global([]);

    messageOnDiscord($this->leader, $this->section->id)->assertNotFound()->assertJson(['not_configured' => true]);

    $mock->assertNothingSent();
    expect(AuditLogEntry::query()->where('action', 'like', 'rollcall.discord.%')->count())->toBe(0);
});

it('refuses a leader outside the section\'s write scope', function () {
    configureCavbot();
    $mock = MockClient::global([]);

    messageOnDiscord(User::factory()->serving()->create(), $this->section->id)->assertForbidden();

    $mock->assertNothingSent();
});

it('messages the unsigned only, names who has no Discord linked or no forum account, and audits the send', function () {
    configureCavbot();
    $mock = MockClient::global([
        SendDirectMessagesRequest::class => MockResponse::make(['sent' => [101], 'unknown' => [102]]),
    ]);

    messageOnDiscord($this->leader, $this->section->id)
        ->assertOk()
        ->assertJson([
            'sent' => 1,
            'unknown' => [$this->unlinked->display_name],
            'noForumAccount' => [$this->noForum->display_name],
            'message' => "Sent to 1. 1 has no Discord linked: {$this->unlinked->display_name}. 1 has no forum account, so was left out: {$this->noForum->display_name}.",
        ]);

    // Signed, on leave and excused as a recruit are not asked to sign; the trooper with no forum account cannot be reached.
    $mock->assertSent(function ($request, $response) {
        $body = $response->getPendingRequest()->body()->all();

        return $response->getPendingRequest() instanceof PendingRequest
            && $body['recipients'] === [['forum_user_id' => 101, 'username' => 'Able.A'], ['forum_user_id' => 102, 'username' => 'Baker.B']]
            && $body['reason'] === 'rollcall-unsigned'
            && $body['message'] === 'Please sign your section\'s roll call for the week ending 09OCT26.'
            && $body['url'] === route('rollcall.show', ['unit' => $this->section->id, 'week' => '2026-10-03']);
    });

    $entry = AuditLogEntry::query()->where('action', 'rollcall.discord.unsigned')->sole();
    expect($entry->actor_id)->toBe($this->leader->id)
        ->and($entry->target_type)->toBe('SectionPractice');
});

it('links the forum thread when the roll call was posted with one', function () {
    configureCavbot();
    SectionPractice::query()->sole()->forceFill(['rollcall_posted_at' => now(), 'rollcall_thread_url' => 'https://7cav.us/threads/roll-call.9/'])->save();
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [101, 102], 'unknown' => []])]);

    messageOnDiscord($this->leader, $this->section->id)->assertOk()->assertJsonPath('message', "Sent to 2. 1 has no forum account, so was left out: {$this->noForum->display_name}.");

    $mock->assertSent(fn ($request, $response) => $response->getPendingRequest()->body()->all()['url'] === 'https://7cav.us/threads/roll-call.9/');
});

it('says nothing was sent when cavbot2 cannot be reached, and leaves no audit entry', function () {
    configureCavbot();
    MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['message' => 'down'], 503)]);

    messageOnDiscord($this->leader, $this->section->id)
        ->assertStatus(503)
        ->assertJson(['unavailable' => true, 'message' => 'CavBot could not be reached. Nothing was sent.']);

    expect(AuditLogEntry::query()->where('action', 'rollcall.discord.unsigned')->count())->toBe(0);
});

it('lets the leader send again straight after cavbot2 could not be reached', function () {
    configureCavbot();
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['message' => 'down'], 503)]);

    messageOnDiscord($this->leader, $this->section->id)->assertStatus(503);

    $mock->addResponse(MockResponse::make(['sent' => [101, 102], 'unknown' => []]), SendDirectMessagesRequest::class);
    messageOnDiscord($this->leader, $this->section->id)->assertOk();
    expect(AuditLogEntry::query()->where('action', 'rollcall.discord.unsigned')->count())->toBe(1);
});

it('refuses a second leader while the first message is still sending', function (bool $practiceRow) {
    configureCavbot();
    if (! $practiceRow) {
        Attendance::query()->delete();
        SectionPractice::query()->delete();
    }
    $second = User::factory()->commanding($this->section)->create(['username' => 'Hicks.D']);
    $refused = null;
    $asked = false;
    $mock = MockClient::global([SendDirectMessagesRequest::class => function () use ($second, &$refused, &$asked) {
        // The second leader asks once, while cavbot2 is still working through the first leader's message.
        if ($asked) {
            return MockResponse::make(['sent' => [101, 102], 'unknown' => []]);
        }
        $asked = true;

        try {
            app(MessageOnDiscordHandler::class)->handle($second, new MessageOnDiscord($this->section->id, new DateTimeImmutable('2026-10-03'), MessageOnDiscord::UNSIGNED));
        } catch (DiscordMessageRefusedException $e) {
            $refused = $e;
        }

        return MockResponse::make(['sent' => [101, 102], 'unknown' => []]);
    }]);

    messageOnDiscord($this->leader, $this->section->id)->assertOk();

    $mock->assertSentCount(1);
    expect($refused)->not->toBeNull()
        ->and($refused->reason)->toBe('recent')
        ->and($refused->getMessage())->toBe("The unsigned were messaged on Discord at 16\u{200A}20Z by Vasquez.R. Nothing was sent: wait an hour between messages.");
    expect(AuditLogEntry::query()->where('action', 'rollcall.discord.unsigned')->count())->toBe(1);
})->with(['with a practice row' => true, 'with no practice row yet' => false]);

it('refuses the same message within the hour, and sends it again after', function () {
    configureCavbot();
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [101, 102], 'unknown' => []])]);

    messageOnDiscord($this->leader, $this->section->id)->assertOk();

    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 17:10:00', 'UTC'));
    messageOnDiscord($this->leader, $this->section->id)
        ->assertStatus(409)
        ->assertJson(['recent' => true, 'message' => "The unsigned were messaged on Discord at 16\u{200A}20Z by Vasquez.R. Nothing was sent: wait an hour between messages."]);
    $mock->assertSentCount(1);

    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 17:21:00', 'UTC'));
    messageOnDiscord($this->leader, $this->section->id)->assertOk();
    $mock->assertSentCount(2);
});

it('messages the troopers who owe a make-up, apart from the unsigned', function () {
    configureCavbot();
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}", [
        'week' => '2026-10-03',
        'marks' => [['trooper_id' => $this->unsigned->id, 'rollcall' => 'makeup_requested']],
    ])->assertOk();
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [101], 'unknown' => []])]);

    messageOnDiscord($this->leader, $this->section->id, 'makeup')->assertOk()->assertJsonPath('message', 'Sent to 1.');

    $mock->assertSent(fn ($request, $response) => $response->getPendingRequest()->body()->all()['recipients'] === [['forum_user_id' => 101, 'username' => 'Able.A']]
        && $response->getPendingRequest()->body()->all()['reason'] === 'rollcall-makeup');
    expect(AuditLogEntry::query()->where('action', 'rollcall.discord.makeup')->count())->toBe(1);
});

it('refuses the unsigned message once the week\'s signatures have closed', function () {
    configureCavbot();
    $mock = MockClient::global([]);

    messageOnDiscord($this->leader, $this->section->id, 'unsigned', '2026-09-26')->assertStatus(409)->assertJson(['closed' => true]);
    // Next week's signatures open when it starts, as on the page.
    messageOnDiscord($this->leader, $this->section->id, 'unsigned', '2026-10-10')->assertStatus(409)->assertJson(['closed' => true]);

    $mock->assertNothingSent();
});

it('refuses when nobody owes a make-up', function () {
    configureCavbot();
    $mock = MockClient::global([]);

    messageOnDiscord($this->leader, $this->section->id, 'makeup')->assertStatus(422)->assertJson(['nobody' => true]);

    $mock->assertNothingSent();
});
