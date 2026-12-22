<?php

use App\Commands\Syncs\SyncFailureAlerts;
use App\Models\SyncAlert;
use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\User;
use App\Notifications\SyncFailing;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

// The sync failure alert: a sync whose runs keep failing, or keep finishing with problems, is told to S6 (the S6 1IC and
// S6 2IC) in the bell, once per streak, and again when a run is clean.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-16 16:15:00', 'UTC'));

    $holder = Trooper::factory()->create(['billet' => 'S6 1IC', 'username' => 'Kade.R']);
    $this->s6 = User::factory()->create(['cav_id' => $holder->cav_id, 'username' => 'Kade.R']);
    $second = Trooper::factory()->create(['billet' => 'S6 2IC', 'username' => 'Moss.T']);
    $this->s6Second = User::factory()->create(['cav_id' => $second->cav_id, 'username' => 'Moss.T']);
    $gone = Trooper::factory()->create(['billet' => 'S6 1IC', 'status' => TrooperStatus::Inactive]);
    $this->gone = User::factory()->create(['cav_id' => $gone->cav_id]);
    $other = Trooper::factory()->create(['billet' => 'Rifleman']);
    $this->other = User::factory()->create(['cav_id' => $other->cav_id]);

    // One run of `$source` an hour, starting now, then the clock moves on to the next.
    $this->run = function (string $source, SyncRunStatus $status, ?string $error = null, array $extra = []): SyncRun {
        $run = SyncRun::factory()->create([
            'source' => $source,
            'status' => $status,
            'error' => $error,
            'errored' => $status === SyncRunStatus::Partial ? 1 : 0,
            'started_at' => now(),
            'finished_at' => now()->addMinute(),
            ...$extra,
        ]);
        Carbon::setTestNow(now()->addHour());

        return $run;
    };
    $this->check = fn () => app(SyncFailureAlerts::class)->handle();
});

function syncBell(User $user)
{
    return DatabaseNotification::query()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)->orderBy('created_at')->orderBy('id')->get();
}

it('tells the serving S6 1IC and 2IC once, when the LOA sync has failed three runs in a row', function () {
    $refused = 'Forum thread list failed (HTTP 403, do_not_have_permission)';
    ($this->run)('loa', SyncRunStatus::Success);
    ($this->run)('loa', SyncRunStatus::Failure, $refused);
    ($this->run)('loa', SyncRunStatus::Failure, $refused);
    ($this->check)();

    expect(syncBell($this->s6))->toHaveCount(0);

    ($this->run)('loa', SyncRunStatus::Failure, $refused);
    expect(($this->check)())->toBe(2);

    $row = syncBell($this->s6)->sole();
    expect($row->type)->toBe(SyncFailing::class)
        ->and($row->data['kind'])->toBe('sync_failing')
        ->and($row->data['message'])->toBe('The LOA sync has failed 3 runs in a row since 16DEC26 1715Z. Latest: Forum thread list failed (HTTP 403, do_not_have_permission)')
        ->and($row->data['url'])->toBe('/settings/roster-sync?tab=loa')
        ->and(syncBell($this->s6Second))->toHaveCount(1)
        ->and(syncBell($this->gone))->toHaveCount(0)
        ->and(syncBell($this->other))->toHaveCount(0);

    // More failed runs, and more checks, tell nobody again.
    ($this->run)('loa', SyncRunStatus::Failure, $refused);
    ($this->check)();
    ($this->check)();
    expect(syncBell($this->s6))->toHaveCount(1);
});

it('counts runs that finished with problems, as the sync stored only part of what it reads', function () {
    ($this->run)('calendar', SyncRunStatus::Partial, 'The calendar export listed no events, so no stored event was deleted.');
    ($this->run)('calendar', SyncRunStatus::Failure, 'Calendar export failed (HTTP 502)');
    ($this->run)('calendar', SyncRunStatus::Partial, 'The calendar export listed no events, so no stored event was deleted.');
    ($this->check)();

    expect(syncBell($this->s6)->sole()->data['message'])->toBe('The calendar sync has failed or finished with problems 3 runs in a row since 16DEC26 1615Z. Latest: The calendar export listed no events, so no stored event was deleted.');
});

it('words a streak of partial runs alone as problems, not failures', function () {
    foreach (range(1, 3) as $i) {
        ($this->run)('roster', SyncRunStatus::Partial, '2 roster rows could not be read');
    }
    ($this->check)();

    expect(syncBell($this->s6)->sole()->data['message'])->toBe('The roster sync has finished with problems 3 runs in a row since 16DEC26 1615Z. Latest: 2 roster rows could not be read')
        ->and(syncBell($this->s6)->sole()->data['url'])->toBe('/settings/roster-sync');
});

it('tells S6 when a clean run ends the streak, and tells them again of a new one', function () {
    foreach (range(1, 3) as $i) {
        ($this->run)('loa', SyncRunStatus::Failure, 'Forum thread list failed (HTTP 403, do_not_have_permission)');
    }
    ($this->check)();
    expect(SyncAlert::query()->find('loa'))->not->toBeNull();

    ($this->run)('loa', SyncRunStatus::Success);
    ($this->check)();

    $back = syncBell($this->s6)->last();
    expect(syncBell($this->s6))->toHaveCount(2)
        ->and($back->data['kind'])->toBe('sync_recovered')
        ->and($back->data['message'])->toBe('The LOA sync works again: a run was clean, after it had gone wrong since 16DEC26 1615Z.')
        ->and(SyncAlert::query()->find('loa'))->toBeNull();

    // A clean check tells nobody; a new streak is told once more.
    ($this->check)();
    foreach (range(1, 3) as $i) {
        ($this->run)('loa', SyncRunStatus::Failure, 'Roster API refused the key');
    }
    ($this->check)();

    expect(syncBell($this->s6))->toHaveCount(3)
        ->and(syncBell($this->s6)->last()->data['kind'])->toBe('sync_failing');
});

it('notices a streak that ended and a new one that began between two checks', function () {
    foreach (range(1, 3) as $i) {
        ($this->run)('loa', SyncRunStatus::Failure, 'first');
    }
    ($this->check)();

    ($this->run)('loa', SyncRunStatus::Success);
    foreach (range(1, 3) as $i) {
        ($this->run)('loa', SyncRunStatus::Failure, 'second');
    }
    ($this->check)();

    // The last check sent both at the same moment, so their order in the bell is not fixed.
    $bell = syncBell($this->s6);
    expect($bell->pluck('data.kind')->sort()->values()->all())->toBe(['sync_failing', 'sync_failing', 'sync_recovered'])
        ->and($bell->pluck('data.message')->all())->toContain('The LOA sync has failed 3 runs in a row since 16DEC26 2015Z. Latest: second')
        ->and(SyncAlert::query()->sole()->failing_since->toIso8601String())->toBe('2026-12-16T20:15:00+00:00');
});

it('tells of a daily sync after its first bad run', function () {
    ($this->run)('qualifications', SyncRunStatus::Failure, 'Roster API answered HTTP 500');
    ($this->check)();

    expect(syncBell($this->s6)->sole()->data['message'])->toBe('The skill badge sync failed its run of 16DEC26 1615Z. Latest: Roster API answered HTTP 500');
});

it('leaves out runs for one practice or one unit, runs still going, and syncs it does not watch', function () {
    // A practice's own read of its replies, and a leader's sync of one unit: no FK, so any id does.
    foreach (range(1, 3) as $i) {
        ($this->run)('rollcall-replies', SyncRunStatus::Partial, 'one thread', ['section_practice_id' => 99]);
    }
    foreach (range(1, 3) as $i) {
        ($this->run)('roster-unit', SyncRunStatus::Failure, 'unit', ['unit_id' => 7]);
        ($this->run)('retention', SyncRunStatus::Failure, 'purge');
    }
    ($this->run)('roster', SyncRunStatus::Failure, 'down');
    ($this->run)('roster', SyncRunStatus::Failure, 'down');
    ($this->run)('roster', SyncRunStatus::InProgress);
    ($this->check)();

    expect(syncBell($this->s6))->toHaveCount(0);
});

it('remembers nothing when nobody holds the billets, so a holder who signs up later is still told', function () {
    User::query()->whereIn('id', [$this->s6->id, $this->s6Second->id])->delete();
    foreach (range(1, 3) as $i) {
        ($this->run)('loa', SyncRunStatus::Failure, 'down');
    }
    expect(($this->check)())->toBe(0)
        ->and(SyncAlert::query()->count())->toBe(0);
});

it('is off when the threshold is 0', function () {
    config(['portal.sync_alerts.after_failures' => 0]);
    foreach (range(1, 3) as $i) {
        ($this->run)('loa', SyncRunStatus::Failure, 'down');
        ($this->run)('qualifications', SyncRunStatus::Failure, 'down');
    }

    expect(($this->check)())->toBe(0)
        ->and(syncBell($this->s6))->toHaveCount(0);
});

it('cuts a long error short in the bell', function () {
    foreach (range(1, 3) as $i) {
        ($this->run)('loa', SyncRunStatus::Partial, str_repeat('Thread 1: unreadable. ', 40));
    }
    ($this->check)();

    expect(mb_strlen(syncBell($this->s6)->sole()->data['message']))->toBeLessThan(420)
        ->and(syncBell($this->s6)->sole()->data['message'])->toEndWith('...');
});

it('runs from the scheduler as portal:check-syncs', function () {
    foreach (range(1, 3) as $i) {
        ($this->run)('loa', SyncRunStatus::Failure, 'down');
    }

    $this->artisan('portal:check-syncs')->expectsOutput('Syncs checked, 2 bell message(s) sent.')->assertSuccessful();
    $this->artisan('portal:check-syncs')->expectsOutput('Syncs checked, nothing to tell.')->assertSuccessful();
});
