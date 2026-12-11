<?php

use App\Commands\Console\CheckConsoleSession;
use App\Commands\Console\ClaimConsoleSession;
use App\Commands\Console\CloseConsoleSession;
use App\Commands\Console\CloseSignedOutConsoleSessions;
use App\Commands\Console\ConsoleRefused;
use App\Commands\Console\OpenConsoleSession;
use App\Commands\Console\RecordConsoleLine;
use App\Commands\Console\SweepConsoleSessions;
use App\Models\AuditLogEntry;
use App\Models\ConsoleCommand;
use App\Models\ConsoleSession;
use App\Models\ConsoleSessionEnd;
use App\Models\User;
use App\Repositories\ConsoleSessionRepository;
use App\Support\Audit\ReasonRequiredException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;

// #834 — a developer console tab's life in Laravel: opened with a reason and a recent 7cav.us sign-in, claimed once by
// the bridge, every line audited before it runs, closed once however it ends.

function consoleUser(): User
{
    $user = User::factory()->serving()->admin()->create();
    $user->forceFill(['has_console_access' => true])->save();

    return $user;
}

function openConsole(User $user, string $web = 'web-session', ?CarbonImmutable $signedInAt = null, int $tab = 1)
{
    return app(OpenConsoleSession::class)->handle($user, 'LOA sync failed twice tonight', $tab, '203.0.113.48', 'Firefox', $signedInAt ?? CarbonImmutable::now()->subMinutes(3), $web);
}

function freshSession(int $id): ConsoleSession
{
    return app(ConsoleSessionRepository::class)->find($id);
}

beforeEach(fn () => CarbonImmutable::setTestNow('2026-12-11 19:42:00'));
afterEach(fn () => CarbonImmutable::setTestNow());

it('opens a session with the reason, address, browser and sign-in time, audited, and a token good for 60 seconds', function () {
    $user = consoleUser();

    $opened = openConsole($user, signedInAt: CarbonImmutable::parse('2026-12-11 19:38:00'));

    $session = $opened->session->fresh();
    $entry = AuditLogEntry::query()->sole();
    expect($session->reason)->toBe('LOA sync failed twice tonight')
        ->and($session->ip)->toBe('203.0.113.48')
        ->and($session->user_agent)->toBe('Firefox')
        ->and($session->sso_confirmed_at->toDateTimeString())->toBe('2026-12-11 19:38:00')
        ->and($session->expires_at->toDateTimeString())->toBe('2026-12-11 23:42:00')
        ->and($session->token_expires_at->toDateTimeString())->toBe('2026-12-11 19:43:00')
        ->and($session->token_hash)->toBe(hash('sha256', $opened->token))
        ->and($entry->action)->toBe('console.session_opened')
        ->and($entry->actor_id)->toBe($user->id)
        ->and($entry->reason)->toBe('LOA sync failed twice tonight')
        ->and(collect($entry->details['changes'])->pluck('field')->all())->toBe([
            'Tab 1', 'From 203.0.113.48', 'Browser Firefox', '7cav.us sign-in confirmed 2026-12-11 19:38:00Z',
        ]);
});

it('refuses to open without console access, or for an Admin flag that is gone', function () {
    $admin = User::factory()->serving()->admin()->create();
    $revoked = consoleUser();
    $revoked->forceFill(['is_admin' => false])->save();

    expect(fn () => openConsole($admin))->toThrow(ConsoleRefused::class)
        ->and(fn () => openConsole($revoked))->toThrow(ConsoleRefused::class)
        ->and(ConsoleSession::count())->toBe(0)
        ->and(AuditLogEntry::count())->toBe(0);
});

it('needs a sign-in from the last 15 minutes', function () {
    $user = consoleUser();

    expect(fn () => openConsole($user, signedInAt: CarbonImmutable::now()->subMinutes(15)))
        ->toThrow(fn (ConsoleRefused $refused) => expect($refused->why)->toBe(ConsoleRefused::SIGN_IN_STALE));
    expect(fn () => app(OpenConsoleSession::class)->handle($user, 'x', 1, null, null, null, 'web'))->toThrow(ConsoleRefused::class);

    expect(openConsole($user, signedInAt: CarbonImmutable::now()->subMinutes(14))->session)->toBeInstanceOf(ConsoleSession::class);
});

it('refuses a blank reason', function () {
    expect(fn () => app(OpenConsoleSession::class)->handle(consoleUser(), '  ', 1, null, null, CarbonImmutable::now(), 'web'))
        ->toThrow(ReasonRequiredException::class);
});

it('opens another tab on the same page without a new sign-in, inside the first tab’s 4 hours', function () {
    $user = consoleUser();
    $opened = openConsole($user);
    $first = $opened->session;

    // Not beside a tab whose token is still waiting: only one the bridge has claimed and still hears from.
    CarbonImmutable::setTestNow('2026-12-11 22:00:00');
    expect(fn () => openConsole($user, signedInAt: CarbonImmutable::parse('2026-12-11 19:39:00'), tab: 2))->toThrow(ConsoleRefused::class);
    CarbonImmutable::setTestNow('2026-12-11 19:42:30');
    app(ClaimConsoleSession::class)->handle($first->id, $opened->token);
    CarbonImmutable::setTestNow('2026-12-11 22:00:00');
    expect(fn () => openConsole($user, signedInAt: CarbonImmutable::parse('2026-12-11 19:39:00'), tab: 2))->toThrow(ConsoleRefused::class);
    app(ConsoleSessionRepository::class)->seen(freshSession($first->id), CarbonImmutable::now()->subSeconds(5));

    $second = openConsole($user, signedInAt: CarbonImmutable::parse('2026-12-11 19:39:00'), tab: 2)->session;

    expect($second->tab)->toBe(2)
        ->and($second->expires_at->equalTo($first->expires_at))->toBeTrue()
        ->and($second->sso_confirmed_at->equalTo($first->sso_confirmed_at))->toBeTrue()
        // Not from another portal session, and not once the first is closed.
        ->and(fn () => openConsole($user, web: 'other', signedInAt: CarbonImmutable::parse('2026-12-11 19:39:00')))->toThrow(ConsoleRefused::class);

    app(CloseConsoleSession::class)->handle(freshSession($first->id), ConsoleSessionEnd::ByUser);
    app(CloseConsoleSession::class)->handle(freshSession($second->id), ConsoleSessionEnd::ByUser);
    expect(fn () => openConsole($user, signedInAt: CarbonImmutable::parse('2026-12-11 19:39:00'), tab: 3))->toThrow(ConsoleRefused::class);
});

it('claims a token once, and refuses a reused, expired or foreign one, logged', function () {
    Log::spy();
    $user = consoleUser();
    $a = openConsole($user);
    $b = openConsole($user, tab: 2);
    $claim = app(ClaimConsoleSession::class);

    expect(fn () => $claim->handle($a->session->id, $b->token))->toThrow(ConsoleRefused::class);

    $claimed = $claim->handle($a->session->id, $a->token);
    expect($claimed->connected_at)->not->toBeNull()
        ->and($claimed->token_hash)->toBeNull()
        ->and(fn () => $claim->handle($a->session->id, $a->token))->toThrow(ConsoleRefused::class);

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(61));
    expect(fn () => $claim->handle($b->session->id, $b->token))->toThrow(ConsoleRefused::class);

    Log::shouldHaveReceived('warning')->with('Console session claim refused: the token does not belong to this session.', ['console_session_id' => $a->session->id]);
    Log::shouldHaveReceived('warning')->with('Console session claim refused: the token was already used.', ['console_session_id' => $a->session->id]);
    Log::shouldHaveReceived('warning')->with('Console session claim refused: the token expired.', ['console_session_id' => $b->session->id]);
});

it('refuses a claim for a closed session, and for a user who lost access since, closing that one as revoked', function () {
    Log::spy();
    $user = consoleUser();
    $ended = openConsole($user);
    $revoked = openConsole($user, tab: 2);
    $claim = app(ClaimConsoleSession::class);
    app(CloseConsoleSession::class)->handle(freshSession($ended->session->id), ConsoleSessionEnd::ByUser);

    expect(fn () => $claim->handle($ended->session->id, $ended->token))->toThrow(ConsoleRefused::class);

    $user->forceFill(['has_console_access' => false])->save();
    expect(fn () => $claim->handle($revoked->session->id, $revoked->token))->toThrow(ConsoleRefused::class)
        ->and(freshSession($revoked->session->id)->ended)->toBe(ConsoleSessionEnd::Revoked);

    Log::shouldHaveReceived('warning')->with('Console session claim refused: the session is closed.', ['console_session_id' => $ended->session->id]);
    Log::shouldHaveReceived('warning')->with('Console session claim refused: the user no longer has console access.', ['console_session_id' => $revoked->session->id]);
});

it('records each line with its tab, as its own audit entry, and counts it', function () {
    $user = consoleUser();
    $session = openConsole($user, tab: 2)->session;
    $record = app(RecordConsoleLine::class);

    $record->handle(freshSession($session->id), 'php artisan queue:failed');
    $record->handle(freshSession($session->id), "App\\Models\\Loa::count()\u{202E}");

    $entries = AuditLogEntry::query()->where('action', 'console.command')->orderBy('id')->get();
    expect(ConsoleCommand::query()->orderBy('id')->pluck('line')->all())->toBe(['php artisan queue:failed', "App\\Models\\Loa::count()\u{202E}"])
        ->and(freshSession($session->id)->lines)->toBe(2)
        ->and($entries)->toHaveCount(2)
        ->and($entries[0]->actor_id)->toBe($user->id)
        ->and($entries[0]->target_type)->toBe('ConsoleCommand')
        ->and(collect($entries[0]->details['changes'])->pluck('field')->all())->toBe(['Tab 2', 'php artisan queue:failed']);
});

it('refuses a line for a closed session or a user who lost access, so the bridge never runs it', function () {
    $user = consoleUser();
    $open = openConsole($user)->session;
    $closed = openConsole($user, tab: 2)->session;
    app(CloseConsoleSession::class)->handle(freshSession($closed->id), ConsoleSessionEnd::ByUser);

    expect(fn () => app(RecordConsoleLine::class)->handle(freshSession($closed->id), 'ls'))->toThrow(ConsoleRefused::class);

    $user->forceFill(['has_console_access' => false])->save();
    expect(fn () => app(RecordConsoleLine::class)->handle(freshSession($open->id), 'ls'))->toThrow(ConsoleRefused::class)
        ->and(ConsoleCommand::count())->toBe(0);
});

it('refuses a line for a session closed after it was read, and leaves no entry', function () {
    $user = consoleUser();
    $session = freshSession(openConsole($user)->session->id);
    // The bridge's line call read the session while it was open; End session closes it before the line is written.
    app(CloseConsoleSession::class)->handle(freshSession($session->id), ConsoleSessionEnd::ByUser);

    expect(fn () => app(RecordConsoleLine::class)->handle($session, 'rm -rf storage'))->toThrow(ConsoleRefused::class)
        ->and(ConsoleCommand::count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'console.command')->count())->toBe(0)
        ->and(freshSession($session->id)->lines)->toBe(0);
});

it('refuses a line once the 4 hours are up, before anything has closed the session', function () {
    $session = openConsole(consoleUser())->session;

    CarbonImmutable::setTestNow('2026-12-11 23:42:00');

    expect(fn () => app(RecordConsoleLine::class)->handle(freshSession($session->id), 'ls'))->toThrow(ConsoleRefused::class)
        ->and(ConsoleCommand::count())->toBe(0);
});

it('closes once, with how it ended, how long and how many lines', function () {
    $user = consoleUser();
    $session = openConsole($user)->session;
    app(RecordConsoleLine::class)->handle(freshSession($session->id), 'ls');
    CarbonImmutable::setTestNow('2026-12-11 19:54:30');

    expect(app(CloseConsoleSession::class)->handle(freshSession($session->id), ConsoleSessionEnd::Idle))->toBeTrue()
        ->and(app(CloseConsoleSession::class)->handle(freshSession($session->id), ConsoleSessionEnd::ByUser))->toBeFalse();

    $entry = AuditLogEntry::query()->where('action', 'console.session_closed')->sole();
    expect(freshSession($session->id)->ended)->toBe(ConsoleSessionEnd::Idle)
        ->and(collect($entry->details['changes'])->pluck('field')->all())->toBe(['Closed after 30 minutes without input', 'Lasted 12 min', '1 line entered']);
});

it('keeps only the first close when two race on the same row', function () {
    $session = openConsole(consoleUser())->session;
    $stale = freshSession($session->id);

    app(CloseConsoleSession::class)->handle(freshSession($session->id), ConsoleSessionEnd::ByUser);

    expect(app(CloseConsoleSession::class)->handle($stale, ConsoleSessionEnd::Dropped))->toBeFalse()
        ->and(AuditLogEntry::query()->where('action', 'console.session_closed')->count())->toBe(1)
        ->and(freshSession($session->id)->ended)->toBe(ConsoleSessionEnd::ByUser);
});

it('tells the bridge to go on, and closes for revoked access or the 4-hour limit', function () {
    $user = consoleUser();
    $session = openConsole($user)->session;
    $check = app(CheckConsoleSession::class);

    expect($check->handle(freshSession($session->id)))->toBeNull()
        ->and(freshSession($session->id)->last_seen_at)->not->toBeNull();

    CarbonImmutable::setTestNow('2026-12-11 23:42:00');
    expect($check->handle(freshSession($session->id)))->toBe(ConsoleSessionEnd::Limit);

    CarbonImmutable::setTestNow('2026-12-11 20:00:00');
    $other = openConsole($user)->session;
    $user->forceFill(['has_console_access' => false])->save();
    expect($check->handle(freshSession($other->id)))->toBe(ConsoleSessionEnd::Revoked)
        // Already closed by something else: how it ended, unchanged.
        ->and($check->handle(freshSession($session->id)))->toBe(ConsoleSessionEnd::Limit);
});

it('closes the tabs of a portal session when it signs out, and only those', function () {
    $user = consoleUser();
    $mine = openConsole($user, web: 'mine')->session;
    $elsewhere = openConsole($user, web: 'elsewhere')->session;

    expect(app(CloseSignedOutConsoleSessions::class)->handle('mine'))->toBe(1)
        ->and(freshSession($mine->id)->ended)->toBe(ConsoleSessionEnd::SignedOut)
        ->and(freshSession($elsewhere->id)->isOpen())->toBeTrue();
});

it('sweeps up sessions nothing holds any more', function () {
    $user = consoleUser();
    $silentOpened = openConsole($user);
    $unclaimed = openConsole($user, tab: 2)->session;
    $heldOpened = openConsole($user, tab: 3);
    app(ClaimConsoleSession::class)->handle($silentOpened->session->id, $silentOpened->token);
    app(ClaimConsoleSession::class)->handle($heldOpened->session->id, $heldOpened->token);

    CarbonImmutable::setTestNow('2026-12-11 19:45:00');
    app(CheckConsoleSession::class)->handle(freshSession($heldOpened->session->id));

    expect(app(SweepConsoleSessions::class)->handle())->toBe(2)
        ->and(freshSession($silentOpened->session->id)->ended)->toBe(ConsoleSessionEnd::Dropped)
        ->and(freshSession($unclaimed->id)->ended)->toBe(ConsoleSessionEnd::Unclaimed)
        ->and(freshSession($heldOpened->session->id)->isOpen())->toBeTrue();

    // Past its 4 hours, a session the bridge still checks in for is closed by the sweep too.
    CarbonImmutable::setTestNow('2026-12-11 23:42:00');
    app(ConsoleSessionRepository::class)->seen(freshSession($heldOpened->session->id), CarbonImmutable::now());
    expect(app(SweepConsoleSessions::class)->handle())->toBe(1)
        ->and(freshSession($heldOpened->session->id)->ended)->toBe(ConsoleSessionEnd::Limit);
});

it('sweeps every minute from the schedule, never two at once', function () {
    $this->artisan('portal:console-sweep')->expectsOutput('Closed 0 console sessions nothing holds any more.')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'portal:console-sweep'));
    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('treats two sessions of the same user as two audited sessions', function () {
    $user = consoleUser();

    openConsole($user, web: 'one');
    openConsole($user, web: 'two');

    expect(ConsoleSession::count())->toBe(2)
        ->and(AuditLogEntry::query()->where('action', 'console.session_opened')->count())->toBe(2);
});
