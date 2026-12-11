<?php

use App\Commands\Console\OpenConsoleSession;
use App\Http\Controllers\Auth\ForumAuthController;
use App\Models\AuditLogEntry;
use App\Models\ConsoleSession;
use App\Models\ConsoleSessionEnd;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

// #834 — Settings › Developer console: a 404 for everyone without the grant, a reason and a recent 7cav.us sign-in to
// open a tab, End session, and the Logs panel's feed.

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-11 19:42:00');
    $this->developer = User::factory()->serving()->admin()->create(['username' => 'Hale.R']);
    $this->developer->forceFill(['has_console_access' => true])->save();
});
afterEach(fn () => CarbonImmutable::setTestNow());

function signedInMinutesAgo(int $minutes): array
{
    return [
        ForumAuthController::SSO_CONFIRMED_KEY => CarbonImmutable::now()->subMinutes($minutes)->toIso8601String(),
        ForumAuthController::CONSOLE_KEY => 'console-key-of-this-portal-session',
    ];
}

it('is a 404 for anyone without console access, Admins included, and hides the nav entry', function () {
    $admin = User::factory()->serving()->admin()->create();
    $leader = User::factory()->serving()->create();

    foreach ([$admin, $leader] as $user) {
        $this->actingAs($user)->get('/settings/console')->assertNotFound();
        $this->actingAs($user)->postJson('/settings/console/sessions', ['reason' => 'x', 'tab' => 1])->assertNotFound();
        $this->actingAs($user)->getJson('/settings/console/logs')->assertNotFound();
        $this->actingAs($user)->get('/home')->assertInertia(fn ($page) => $page->where('hasConsoleAccess', false));
    }

    expect(ConsoleSession::count())->toBe(0);
});

it('is a 404 for a holder whose Admin flag is gone', function () {
    $this->developer->forceFill(['is_admin' => false])->save();

    $this->actingAs($this->developer)->get('/settings/console')->assertNotFound();
});

it('opens for the holder, saying whether their sign-in is recent enough', function () {
    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(4))->get('/settings/console')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Settings/DeveloperConsole')
            ->where('signIn.fresh', true)
            ->where('signIn.freshMinutes', 15)
            ->where('resume', null)
            ->where('limits', ['idleMinutes' => 30, 'warnMinutes' => 2, 'limitHours' => 4])
            ->where('hasConsoleAccess', true));

    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(134))->get('/settings/console')
        ->assertInertia(fn ($page) => $page->where('signIn.fresh', false));
});

it('is a 404 while previewing with view as', function () {
    $section = Unit::factory()->create(['type' => UnitType::Section]);
    $this->actingAs($this->developer)->post('/view-as', ['kind' => 'unit', 'id' => $section->id])->assertSessionHasNoErrors();

    $this->actingAs($this->developer)->get('/settings/console')->assertNotFound();
});

it('is a 404 while acting as someone', function () {
    $person = User::factory()->serving()->create();
    $this->actingAs($this->developer)->post('/act-as', ['kind' => 'user', 'id' => $person->id])->assertRedirect('/home');

    $this->actingAs($this->developer)->get('/settings/console')->assertNotFound();
    // Every console route, not only the page: nothing opens, ends or reads the logs as someone else.
    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(1))->postJson('/settings/console/sessions', ['reason' => 'x', 'tab' => 1])->assertNotFound();
    $this->actingAs($this->developer)->postJson('/settings/console/confirm', ['reason' => 'x'])->assertNotFound();
    $this->actingAs($this->developer)->getJson('/settings/console/logs')->assertNotFound();
    expect(ConsoleSession::count())->toBe(0);
});

it('opens a tab with a recent sign-in, and hands over a single-use token', function () {
    $response = $this->actingAs($this->developer)->withSession(signedInMinutesAgo(4))
        ->postJson('/settings/console/sessions', ['reason' => 'LOA sync failed twice tonight', 'tab' => 1])
        ->assertOk()
        ->assertJsonStructure(['session', 'token', 'tab', 'openedAt', 'expiresAt']);

    $session = ConsoleSession::query()->sole();
    expect($session->id)->toBe($response->json('session'))
        ->and($session->token_hash)->toBe(hash('sha256', $response->json('token')))
        ->and($session->ip)->toBe('127.0.0.1')
        ->and(AuditLogEntry::query()->where('action', 'console.session_opened')->count())->toBe(1);
});

it('asks for a sign-in confirmation when the last one is older than 15 minutes', function () {
    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(20))
        ->postJson('/settings/console/sessions', ['reason' => 'Check the queue', 'tab' => 1])
        ->assertStatus(409)
        ->assertJson(['refused' => 'sign-in-stale']);

    expect(ConsoleSession::count())->toBe(0);
});

it('needs a reason of at most 200 characters', function () {
    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(1))
        ->postJson('/settings/console/sessions', ['reason' => '', 'tab' => 1])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(1))
        ->postJson('/settings/console/sessions', ['reason' => str_repeat('x', 201), 'tab' => 1])->assertUnprocessable()->assertJsonValidationErrors('reason');

    expect(ConsoleSession::count())->toBe(0);
});

it('keeps the reason across the 7cav.us round trip and opens with it on the way back', function () {
    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(134))
        ->post('/settings/console/confirm', ['reason' => 'LOA sync failed twice tonight'], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('auth.reconfirm'));

    // Back from the forum with a fresh sign-in: the page gets the reason to open with, once.
    $this->withSession(signedInMinutesAgo(0))->get('/settings/console')
        ->assertInertia(fn ($page) => $page->where('resume', 'LOA sync failed twice tonight'));
    $this->get('/settings/console')->assertInertia(fn ($page) => $page->where('resume', null));
});

it('ends its own session, and not someone else’s', function () {
    $mine = $this->actingAs($this->developer)->withSession(signedInMinutesAgo(1))
        ->postJson('/settings/console/sessions', ['reason' => 'Check', 'tab' => 1])->json('session');

    $other = User::factory()->serving()->admin()->create();
    $other->forceFill(['has_console_access' => true])->save();
    $this->actingAs($other)->postJson("/settings/console/sessions/{$mine}/end")->assertNotFound();

    $this->actingAs($this->developer)->postJson("/settings/console/sessions/{$mine}/end")->assertOk()->assertExactJson(['ended' => 'by-user']);
    expect(ConsoleSession::query()->sole()->ended)->toBe(ConsoleSessionEnd::ByUser);
});

it('asks a portal session from before the console to confirm its sign-in, as it has no key to close tabs by', function () {
    $this->actingAs($this->developer)->withSession([ForumAuthController::SSO_CONFIRMED_KEY => CarbonImmutable::now()->toIso8601String()])
        ->postJson('/settings/console/sessions', ['reason' => 'Check', 'tab' => 1])
        ->assertStatus(409)
        ->assertJson(['refused' => 'sign-in-stale']);

    expect(ConsoleSession::count())->toBe(0);
});

it('closes the console tabs of the portal session that signs out', function () {
    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(1))
        ->postJson('/settings/console/sessions', ['reason' => 'Check', 'tab' => 1])->assertOk();
    $webSession = session()->getId();
    // A tab of another portal session (another browser) stays open.
    app(OpenConsoleSession::class)->handle($this->developer, 'Elsewhere', 1, null, null, CarbonImmutable::now(), 'another-portal-session');

    // As a browser does: the same session cookie on the next request.
    $this->withCookie(config('session.cookie'), $webSession)->post('/logout')->assertRedirect(route('login'));

    expect(ConsoleSession::query()->orderBy('id')->pluck('ended')->all())->toBe([ConsoleSessionEnd::SignedOut, null]);
});

it('still closes a tab opened before the session id changed, as a 7cav.us re-confirmation changes it', function () {
    $this->actingAs($this->developer)->withSession(signedInMinutesAgo(1))
        ->postJson('/settings/console/sessions', ['reason' => 'Check', 'tab' => 1])->assertOk();
    $store = app('session.store');
    $before = $store->getId();
    $store->regenerate();
    $store->save();
    expect($store->getId())->not->toBe($before);

    $this->withCookie(config('session.cookie'), $store->getId())->post('/logout')->assertRedirect(route('login'));

    expect(ConsoleSession::query()->sole()->ended)->toBe(ConsoleSessionEnd::SignedOut);
});

it('feeds the Logs panel from the shared daily file, then what was written after', function () {
    $directory = storage_path('app/logs');
    File::ensureDirectoryExists($directory);
    $file = $directory.'/laravel-2026-12-11.log';
    File::put($file, "[2026-12-11 19:31:07] queue.ERROR: SyncLoasJob failed {\"attempt\":3}\n");

    try {
        $first = $this->actingAs($this->developer)->getJson('/settings/console/logs')->assertOk();
        expect($first->json('file'))->toBe('laravel-2026-12-11.log')
            ->and($first->json('entries.0'))->toMatchArray(['level' => 'error', 'source' => 'queue', 'text' => 'SyncLoasJob failed', 'context' => '{"attempt":3}']);

        File::append($file, "[2026-12-11 19:35:00] scheduler.INFO: Running the LOA sync \n");
        $this->getJson('/settings/console/logs?date=2026-12-11&offset='.$first->json('offset'))
            ->assertOk()
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.source', 'scheduler');
    } finally {
        File::delete($file);
    }
});
