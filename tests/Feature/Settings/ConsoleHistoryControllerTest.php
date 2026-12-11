<?php

use App\Commands\Console\CloseConsoleSession;
use App\Commands\Console\OpenConsoleSession;
use App\Commands\Console\RecordConsoleLine;
use App\Models\ConsoleSessionEnd;
use App\Models\User;
use App\Repositories\ConsoleSessionRepository;
use Carbon\CarbonImmutable;

// #834 — Administration › Console history: every Admin reads every console session and the lines entered in it.

beforeEach(function () {
    $this->admin = User::factory()->serving()->admin()->create();
    $this->hale = User::factory()->serving()->admin()->create(['username' => 'Hale.R']);
    $this->hale->forceFill(['has_console_access' => true])->save();
    $this->laine = User::factory()->serving()->admin()->create(['username' => 'Laine.D']);
    $this->laine->forceFill(['has_console_access' => true])->save();

    $open = function (User $user, string $at, string $reason) {
        CarbonImmutable::setTestNow($at);

        return app(OpenConsoleSession::class)->handle($user, $reason, 1, '203.0.113.48', 'Firefox', CarbonImmutable::now(), 'web-'.$user->id)->session;
    };

    $this->older = $open($this->hale, '2026-12-08 21:05:00', 'Check the roster sync');
    app(RecordConsoleLine::class)->handle(app(ConsoleSessionRepository::class)->find($this->older->id), 'php artisan portal:sync-roster --now');
    CarbonImmutable::setTestNow('2026-12-08 21:23:00');
    app(CloseConsoleSession::class)->handle(app(ConsoleSessionRepository::class)->find($this->older->id), ConsoleSessionEnd::Idle);
    $this->newer = $open($this->laine, '2026-12-09 08:15:00', 'Look at the slow Reports page');
    CarbonImmutable::setTestNow('2026-12-09 08:20:00');
});
afterEach(fn () => CarbonImmutable::setTestNow());

it('is for every Admin, and only Admins', function () {
    $this->actingAs(User::factory()->serving()->create())->get('/settings/console-history')->assertForbidden();

    $this->actingAs($this->admin)->get('/settings/console-history')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Settings/ConsoleHistory'));
});

it('lists the sessions newest first: who, why, how long, lines, how it ended', function () {
    $this->actingAs($this->admin)->get('/settings/console-history')
        ->assertInertia(fn ($page) => $page
            ->where('sessions.total', 2)
            ->where('sessions.data.0.who', 'Laine.D')
            ->where('sessions.data.0.ended', null)
            ->where('sessions.data.0.lasted', '5 min')
            ->where('sessions.data.1.who', 'Hale.R')
            ->where('sessions.data.1.reason', 'Check the roster sync')
            ->where('sessions.data.1.lasted', '18 min')
            ->where('sessions.data.1.lines', 1)
            ->where('sessions.data.1.ended', 'idle')
            ->where('people', [['id' => $this->hale->id, 'name' => 'Hale.R'], ['id' => $this->laine->id, 'name' => 'Laine.D']])
            ->where('selected', null));
});

it('filters by person and by dates', function () {
    $this->actingAs($this->admin)->get("/settings/console-history?user_id={$this->hale->id}")
        ->assertInertia(fn ($page) => $page->where('sessions.total', 1)->where('sessions.data.0.who', 'Hale.R'));

    $this->actingAs($this->admin)->get('/settings/console-history?from=2026-12-09&to=2026-12-09')
        ->assertInertia(fn ($page) => $page->where('sessions.total', 1)->where('sessions.data.0.who', 'Laine.D'));

    $this->actingAs($this->admin)->get('/settings/console-history?from=yesterday')->assertSessionHasErrors('from');
});

it('shows one session’s reason, sign-in, address and every line in order', function () {
    $this->actingAs($this->admin)->get("/settings/console-history?session={$this->older->id}")
        ->assertInertia(fn ($page) => $page
            ->where('selected.id', $this->older->id)
            ->where('selected.reason', 'Check the roster sync')
            ->where('selected.ip', '203.0.113.48')
            ->where('selected.signIn', '2026-12-08T21:05:00+00:00')
            ->where('selected.endedLabel', 'Closed after 30 minutes without input')
            ->has('selected.commands', 1)
            ->where('selected.commands.0.line', 'php artisan portal:sync-roster --now')
            ->where('selected.commands.0.at', '2026-12-08T21:05:00+00:00'));
});
