<?php

use App\Commands\Attendance\ReadRollcallRepliesHandler;
use App\Commands\Attendance\RollcallTestSigner;
use App\Commands\Demo\DemoMode;
use App\Integration\Forum\ForumApi;
use App\Models\Attendance;
use App\Models\AuditLogEntry;
use App\Models\RollcallSignature;
use App\Models\SectionPractice;
use App\Models\SyncRun;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

// "Read replies now" on a posted roll call, and the Admins' test signer: one thread read on demand by a leader, and an
// Admin's own replies read as one trooper's. The forum is faked; nothing reaches the network.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $this->week = CarbonImmutable::parse('2026-10-03 00:00:00', 'UTC');

    config(['services.sevencav.api_key' => 'forum-key', 'portal.demo_tools' => true]);
    Cache::forever('portal:demo-mode', now()->subHour()->toIso8601String());
    app()->instance(ForumApi::class, new ForumApi([
        'client_id' => 'id', 'client_secret' => 'secret', 'redirect_uri' => 'https://portal.test/cb',
        'base_url' => 'https://7cav.us', 'authorize_url' => 'https://7cav.us/oauth2/authorize', 'scopes' => ['user:read'],
        'api_key' => 'forum-key',
    ]));

    $this->section = Unit::factory()->create(['type' => UnitType::Section]);
    $this->leader = User::factory()->commanding($this->section)->create();
    $this->alpha = Trooper::factory()->create(['username' => 'Alpha.A']);
    $this->alpha->forceFill(['primary_section_id' => $this->section->id])->save();
    $this->admin = User::factory()->admin()->create(['forum_user_id' => 4242, 'username' => 'Signal.S']);
    $this->practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]);
    $this->practice->forceFill(['rollcall_posted_at' => $this->week->addDay(), 'rollcall_thread_url' => 'https://7cav.us/threads/roll-call.500/'])->save();
});

/** The thread's one page: the opening post, then `$replies` as [post id, forum user id, username, message]. */
function rnForum(array $replies): MockClient
{
    MockClient::destroyGlobal();
    $post = fn (int $id, int $userId, string $name, string $message, bool $first = false) => [
        'post_id' => $id, 'user_id' => $userId, 'username' => $name, 'message' => $message,
        'post_date' => CarbonImmutable::parse('2026-10-04 18:00', 'UTC')->addMinutes($id)->getTimestamp(),
        'message_state' => 'visible', 'position' => $id - 100, 'is_first_post' => $first, 'view_url' => "https://7cav.us/posts/{$id}/",
    ];

    return MockClient::global(['7cav.us/api/threads/500/posts*' => MockResponse::make([
        'posts' => [$post(100, 999_999, 'Leader.L', 'Roll call', true), ...array_map(fn (array $r) => $post(...$r), $replies)],
        'pagination' => ['current_page' => 1, 'last_page' => 1],
    ])]);
}

function rnSignature(SectionPractice $practice, Trooper $trooper): ?RollcallSignature
{
    return Attendance::query()->where(['section_practice_id' => $practice->id, 'trooper_id' => $trooper->id])->first()?->rollcall;
}

it('reads one posted thread now for the section\'s leader, and says what it set', function () {
    rnForum([[101, (int) $this->alpha->forum_user_id, 'Alpha.A', 'Will attend']]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03'])
        ->assertOk()
        ->assertJson(['signed' => 1, 'cleared' => 0, 'unrecognised' => 0]);

    $run = SyncRun::query()->where('source', SyncRun::SOURCE_ROLLCALL_REPLIES)->sole();

    expect(rnSignature($this->practice, $this->alpha))->toBe(RollcallSignature::WillAttend)
        ->and($run->triggered_by)->toBe((string) $this->leader->id)
        ->and($run->section_practice_id)->toBe($this->practice->id)
        ->and(AuditLogEntry::query()->where('action', 'rollcall.replies.read')->count())->toBe(1);
});

it('refuses a section outside the actor\'s scope, a week not posted with a thread, and a sent week', function () {
    rnForum([]);
    $other = User::factory()->commanding(Unit::factory()->create(['type' => UnitType::Section]))->create();

    $this->actingAs($other)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03'])->assertForbidden();
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-09-26'])->assertUnprocessable();

    WeeklyReport::factory()->sent()->create(['unit_id' => $this->section->id, 'week_start' => $this->week]);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03'])
        ->assertStatus(409)->assertJson(['locked' => true]);
});

it('is refused while another read of the replies runs', function () {
    rnForum([]);
    $lock = Cache::lock(ReadRollcallRepliesHandler::LOCK, 60);
    $lock->get();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03'])
        ->assertStatus(409)->assertJson(['busy' => true]);

    $lock->release();
});

it('reads an Admin\'s replies as the trooper they stand in for, and only on that roll call', function () {
    rnForum([[101, 4242, 'Signal.S', 'Will attend']]);

    // Without a stand-in the Admin's reply is nobody's.
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03'])->assertJson(['signed' => 0]);

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/replies/test-signer", ['week' => '2026-10-03', 'trooper_id' => $this->alpha->id])
        ->assertOk()
        ->assertJsonPath('testSigner.trooperId', $this->alpha->id);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03'])->assertJson(['signed' => 1]);

    expect(rnSignature($this->practice, $this->alpha))->toBe(RollcallSignature::WillAttend)
        ->and(AuditLogEntry::query()->where('action', 'rollcall.test-signer.set')->count())->toBe(1);

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/replies/test-signer", ['week' => '2026-10-03', 'trooper_id' => null])
        ->assertOk()->assertJson(['testSigner' => null]);

    expect(app(RollcallTestSigner::class)->for($this->practice->id))->toBeNull()
        ->and(AuditLogEntry::query()->where('action', 'rollcall.test-signer.cleared')->count())->toBe(1);
});

it('lets only an Admin set a test signer, and only for a trooper on the roll call', function () {
    $outsider = Trooper::factory()->create();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/test-signer", ['week' => '2026-10-03', 'trooper_id' => $this->alpha->id])->assertForbidden();
    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/replies/test-signer", ['week' => '2026-10-03', 'trooper_id' => $outsider->id])->assertUnprocessable();

    expect(app(RollcallTestSigner::class)->for($this->practice->id))->toBeNull();
});

it('lapses after a day', function () {
    app(RollcallTestSigner::class)->set($this->practice->id, $this->admin->id, 4242, $this->alpha->id);

    Carbon::setTestNow(now()->addHours(RollcallTestSigner::HOURS)->addMinute());

    expect(app(RollcallTestSigner::class)->for($this->practice->id))->toBeNull();
});

it('shows the test signer to Admins only on the roll call page', function () {
    app(RollcallTestSigner::class)->set($this->practice->id, $this->admin->id, 4242, $this->alpha->id);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}?week=2026-10-03")
        ->assertInertia(fn (Assert $page) => $page
            ->where('practice.replies.canRead', true)
            ->where('practice.replies.autoRead', true)
            ->where('practice.replies.canTestSign', false)
            ->where('practice.replies.testSigner', null));

    $this->actingAs($this->admin)->get("/rollcall/{$this->section->id}?week=2026-10-03")
        ->assertInertia(fn (Assert $page) => $page
            ->where('practice.replies.canTestSign', true)
            ->where('practice.replies.testSigner.trooperId', $this->alpha->id)
            ->where('practice.replies.testSigner.mine', true));
});

it('offers, sets and reads no test signer while demo mode is off', function () {
    rnForum([[101, 4242, 'Signal.S', 'Will attend']]);
    app(RollcallTestSigner::class)->set($this->practice->id, $this->admin->id, 4242, $this->alpha->id);
    Cache::forget('portal:demo-mode');

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/replies/test-signer", ['week' => '2026-10-03', 'trooper_id' => $this->alpha->id])
        ->assertUnprocessable();
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03'])->assertJson(['signed' => 0]);
    $this->actingAs($this->admin)->get("/rollcall/{$this->section->id}?week=2026-10-03")
        ->assertInertia(fn (Assert $page) => $page
            ->where('practice.replies.canTestSign', false)
            ->where('practice.replies.autoRead', false)
            ->where('practice.replies.testSigner', null));
});

it('leaves no trace of a demo mode repeated read that changed nothing', function () {
    rnForum([]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03', 'auto' => true])
        ->assertOk()->assertJson(['signed' => 0]);

    expect(SyncRun::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'rollcall.replies.read')->count())->toBe(0);

    rnForum([[101, (int) $this->alpha->forum_user_id, 'Alpha.A', 'Will attend']]);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/replies/read", ['week' => '2026-10-03', 'auto' => true])
        ->assertJson(['signed' => 1]);

    expect(SyncRun::query()->sole()->inserted)->toBe(1)
        ->and(AuditLogEntry::query()->where('action', 'rollcall.replies.read')->count())->toBe(1);
});

it('lets only an Admin turn demo mode on and off on Demo data, audited', function () {
    Cache::forget('portal:demo-mode');

    $this->actingAs($this->leader)->post('/settings/demo-data/mode', ['on' => true])->assertForbidden();
    $this->actingAs($this->admin)->post('/settings/demo-data/mode', ['on' => true])->assertRedirect('/settings/demo-data');
    $this->actingAs($this->admin)->get('/settings/demo-data')->assertInertia(fn (Assert $page) => $page->where('demoMode', true));
    $this->actingAs($this->admin)->post('/settings/demo-data/mode', ['on' => false])->assertRedirect('/settings/demo-data');

    expect(app(DemoMode::class)->isOn())->toBeFalse()
        ->and(AuditLogEntry::query()->whereIn('action', ['demo-mode.on', 'demo-mode.off'])->count())->toBe(2);

    config(['portal.demo_tools' => false]);
    $this->actingAs($this->admin)->post('/settings/demo-data/mode', ['on' => true])->assertNotFound();
});

it('tells the shell demo mode is on, so it hides the screenshare-sensitive links', function () {
    $this->actingAs($this->admin)->get('/settings/demo-data')->assertInertia(fn (Assert $page) => $page->where('features.demoMode', true));

    Cache::forget('portal:demo-mode');
    $this->actingAs($this->admin)->get('/settings/demo-data')->assertInertia(fn (Assert $page) => $page->where('features.demoMode', false));
});
