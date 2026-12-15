<?php

use App\Commands\Attendance\ReadRollcallRepliesHandler;
use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\Requests\SendDirectMessagesRequest;
use App\Integration\Forum\ForumApi;
use App\Models\Attendance;
use App\Models\RollcallSignature;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

// The leaders' alerts from the roll call thread's replies: a trooper's new "can't attend" or make-up reply goes to the
// section's SL and ASL in the bell, and on Discord through cavbot2 when it is set up. The forum and cavbot2 are faked;
// nothing reaches the network.

beforeEach(function () {
    // Thursday 08OCT26 16:20Z, inside the Cav week that opened Saturday 03OCT26 (Week Ending 09OCT26).
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $this->week = CarbonImmutable::parse('2026-10-03 00:00:00', 'UTC');

    config(['services.sevencav.api_key' => 'forum-key']);
    app()->instance(ForumApi::class, new ForumApi([
        'client_id' => 'id', 'client_secret' => 'secret', 'redirect_uri' => 'https://portal.test/cb',
        'base_url' => 'https://7cav.us', 'authorize_url' => 'https://7cav.us/oauth2/authorize', 'scopes' => ['user:read'],
        'api_key' => 'forum-key',
    ]));

    $this->platoon = Unit::factory()->create(['type' => UnitType::Platoon, 'callsign' => '1/A/1-7']);
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'callsign' => '1/1/A/1-7', 'parent_id' => $this->platoon->id]);
    $this->sl = User::factory()->commanding($this->section, ['billet' => 'Section Leader 1/1/A/1-7'])->create();
    $this->asl = User::factory()->commanding($this->section, ['billet' => 'Assistant Section Leader 1/1/A/1-7'])->create();
    $this->alpha = raTrooper($this->section, 'Alpha.A');
    $this->bravo = raTrooper($this->section, 'Bravo.B');
    $this->charlie = raTrooper($this->section, 'Charlie.C');

    $this->practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]);
    $this->practice->forceFill(['rollcall_posted_at' => $this->week->addDay(), 'rollcall_thread_url' => 'https://7cav.us/threads/roll-call.500/'])->save();
});

function raTrooper(Unit $section, string $username): Trooper
{
    $trooper = Trooper::factory()->create(['username' => $username]);
    $trooper->forceFill(['primary_section_id' => $section->id])->save();

    return $trooper;
}

/**
 * Fake the forum's thread 500 with one page: the opening post, then `$replies` as [post id, trooper, message]. cavbot2
 * answers with `$cavbot` when given.
 */
function raForum(array $replies, ?MockResponse $cavbot = null): MockClient
{
    MockClient::destroyGlobal();
    $post = fn (int $id, int $userId, string $name, string $message, bool $first = false) => [
        'post_id' => $id, 'user_id' => $userId, 'username' => $name, 'message' => $message,
        'post_date' => CarbonImmutable::parse('2026-10-04 18:00', 'UTC')->addMinutes($id)->getTimestamp(),
        'message_state' => 'visible', 'position' => $id - 100, 'is_first_post' => $first, 'view_url' => "https://7cav.us/posts/{$id}/",
    ];

    return MockClient::global([
        '7cav.us/api/threads/500/posts*' => MockResponse::make([
            'posts' => [
                $post(100, 999_999, 'Leader.L', 'Roll call', true),
                ...array_map(fn (array $r) => $post($r[0], (int) $r[1]->forum_user_id, (string) $r[1]->username, $r[2]), $replies),
            ],
            'pagination' => ['current_page' => 1, 'last_page' => 1],
        ]),
        SendDirectMessagesRequest::class => $cavbot ?? MockResponse::make(['sent' => [], 'unknown' => []]),
    ]);
}

function raCavbotOn(): void
{
    app()->instance(CavbotApi::class, new CavbotApi(['base_url' => 'https://bot.example.test', 'api_key' => 'secret']));
}

function raRead(): void
{
    app(ReadRollcallRepliesHandler::class)->handle();
}

/** @return list<string> the user's bell messages, oldest first */
function raBell(User $user): array
{
    return $user->notifications()->reorder('created_at')->get()
        ->map(fn ($n) => $n->data['message'])->values()->all();
}

it('tells the SL and ASL about a new "can\'t attend" or make-up reply, linked to the trooper\'s card', function () {
    raForum([
        [101, $this->alpha, 'Can\'t attend, work'],
        [102, $this->bravo, 'Requesting a make-up please'],
        [103, $this->charlie, 'Will attend'],
    ]);

    raRead();

    $expected = [
        "{$this->alpha->display_name} can't attend 1/1/A/1-7's practice, Week Ending 09OCT26.",
        "{$this->bravo->display_name} asked for a make-up for 1/1/A/1-7's practice, Week Ending 09OCT26.",
    ];
    $first = $this->sl->notifications()->get()->firstWhere('data.message', $expected[0]);

    expect(raBell($this->sl))->toEqualCanonicalizing($expected)
        ->and(raBell($this->asl))->toEqualCanonicalizing($expected)
        ->and($first->data['kind'])->toBe('rollcall_reply')
        ->and($first->data['url'])->toBe("/rollcall/{$this->section->id}?week=2026-10-03&focus={$this->alpha->id}")
        // The read itself is unchanged.
        ->and(Attendance::query()->where('trooper_id', $this->alpha->id)->sole()->rollcall)->toBe(RollcallSignature::CannotAttend);
});

it('does not tell anyone again when a re-read finds the same reply', function () {
    raForum([[101, $this->alpha, 'Cannot attend']]);

    raRead();
    raRead();

    expect(raBell($this->sl))->toHaveCount(1)->and(raBell($this->asl))->toHaveCount(1);
});

it('tells the leaders again when a trooper changes their answer', function () {
    raForum([[101, $this->alpha, 'Cannot attend']]);
    raRead();

    Carbon::setTestNow(now()->addHour());
    raForum([[101, $this->alpha, 'Cannot attend'], [104, $this->alpha, 'I\'ll need a make-up instead']]);
    raRead();

    expect(raBell($this->sl))->toBe([
        "{$this->alpha->display_name} can't attend 1/1/A/1-7's practice, Week Ending 09OCT26.",
        "{$this->alpha->display_name} asked for a make-up for 1/1/A/1-7's practice, Week Ending 09OCT26.",
    ]);
});

it('tells no one about a "will attend" reply, nor when a trooper turns a "can\'t attend" into one', function () {
    raForum([[101, $this->alpha, 'Will attend']]);
    raRead();

    expect(raBell($this->sl))->toBe([]);

    raForum([[101, $this->alpha, 'Will attend'], [102, $this->alpha, 'Sorry, cannot attend']]);
    raRead();
    raForum([[101, $this->alpha, 'Will attend'], [102, $this->alpha, 'Sorry, cannot attend'], [103, $this->alpha, 'Attending after all']]);
    raRead();

    expect(raBell($this->sl))->toHaveCount(1);
});

it('tells the platoon\'s leaders when the section has no SL or ASL with an account', function () {
    $this->sl->forceFill(['cav_id' => null])->save();
    $this->asl->forceFill(['cav_id' => null])->save();
    $pl = User::factory()->commanding($this->platoon, ['billet' => 'Platoon Leader 1/A/1-7'])->create();
    raForum([[101, $this->alpha, 'Cannot attend']]);

    raRead();

    expect(raBell($pl))->toHaveCount(1)->and(raBell($this->sl))->toBe([]);
});

it('sends no Discord message while cavbot2 is not set up', function () {
    $mock = raForum([[101, $this->alpha, 'Cannot attend']]);

    raRead();

    expect(raBell($this->sl))->toHaveCount(1);
    $mock->assertNotSent(SendDirectMessagesRequest::class);
});

it('sends each leader one Discord message for the read, listing every new reply', function () {
    raCavbotOn();
    $mock = raForum([[101, $this->alpha, 'Cannot attend'], [102, $this->bravo, 'make-up']]);

    raRead();

    $bodies = collect($mock->getRecordedResponses())
        ->map(fn ($response) => $response->getPendingRequest())
        ->filter(fn (PendingRequest $pending) => $pending->getRequest() instanceof SendDirectMessagesRequest)
        ->map(fn (PendingRequest $pending) => $pending->body()->all())
        ->values();

    expect($bodies)->toHaveCount(2)
        ->and($bodies->pluck('recipients.0.username')->all())->toEqualCanonicalizing([$this->sl->username, $this->asl->username])
        ->and($bodies[0]['recipients'][0]['forum_user_id'])->toBeInt()
        ->and($bodies[0]['message'])->toBe("2 new roll call replies:\n"
            ."- {$this->alpha->display_name} can't attend 1/1/A/1-7's practice, Week Ending 09OCT26.\n"
            ."- {$this->bravo->display_name} asked for a make-up for 1/1/A/1-7's practice, Week Ending 09OCT26.")
        ->and($bodies[0]['url'])->toEndWith("/rollcall/{$this->section->id}?week=2026-10-03")
        ->and($bodies[0]['reason'])->toBe('rollcall-reply');

    // A re-read sends nothing more.
    raRead();
    expect(collect($mock->getRecordedResponses())->filter(fn ($r) => $r->getPendingRequest()->getRequest() instanceof SendDirectMessagesRequest))->toHaveCount(2);
});

it('keeps the read and the bell when cavbot2 is down', function () {
    raCavbotOn();
    Log::spy();
    raForum([[101, $this->alpha, 'Cannot attend']], MockResponse::make(['message' => 'down'], 503));

    raRead();

    expect(Attendance::query()->where('trooper_id', $this->alpha->id)->sole()->rollcall)->toBe(RollcallSignature::CannotAttend)
        ->and(raBell($this->sl))->toHaveCount(1)
        ->and(raBell($this->asl))->toHaveCount(1);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'not sent on Discord'))->twice();
});

it('tells the leaders after a "Read replies now" too', function () {
    raForum([[101, $this->alpha, 'Cannot attend']]);

    $this->actingAs($this->sl)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03'])->assertOk();

    expect(raBell($this->sl))->toHaveCount(1)->and(raBell($this->asl))->toHaveCount(1);
});
