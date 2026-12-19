<?php

use App\Commands\Auth\RecordSignIn;
use App\Commands\Retention\PurgeDepartedDataHandler;
use App\Models\Attendance;
use App\Models\AuditLogEntry;
use App\Models\Game;
use App\Models\GameIdentityRejection;
use App\Models\Loa;
use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\TrooperPlacement;
use App\Models\TrooperStatus;
use App\Models\User;
use App\Repositories\DepartedCutoffs;
use App\Repositories\DepartedDataRepository;
use App\Repositories\DepartedPurgeCounts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// #1089: departed troopers' data past its retention period is removed, or anonymised where past weeks' totals read it.
// Every period is null until S1 agrees it, and null means never.

beforeEach(function () {
    Carbon::setTestNow('2026-12-15 04:32:00');
});

/** Set every retention period (days), or one at a time. */
function retainFor(array $days): void
{
    config(['portal.retention' => array_merge([
        'game_identities_days' => null,
        'loa_details_days' => null,
        'identity_days' => null,
        'unadmitted_users_days' => null,
    ], $days)]);
}

function retainAllFor(int $days): void
{
    retainFor(array_fill_keys(['game_identities_days', 'loa_details_days', 'identity_days', 'unadmitted_users_days'], $days));
}

/**
 * A trooper with a bit of everything the purge looks at: a game identity and a rejected one, an LOA read from the
 * forum, a placement and a practice mark.
 *
 * @return array{trooper: Trooper, identity: TrooperGameIdentity, rejection: GameIdentityRejection, loa: Loa, attendance: Attendance, placement: TrooperPlacement}
 */
function trooperWithHistory(array $state): array
{
    $trooper = Trooper::factory()->create($state);

    return [
        'trooper' => $trooper,
        'identity' => TrooperGameIdentity::factory()->create(['trooper_id' => $trooper->id]),
        'rejection' => GameIdentityRejection::query()->create([
            'trooper_id' => $trooper->id,
            'game_id' => Game::query()->where('slug', 'hll')->value('id'),
            'platform_id' => '76561190000000001',
            'rejected_by' => User::factory()->create()->id,
        ]),
        'loa' => Loa::factory()->create([
            'trooper_id' => $trooper->id,
            'starts_at' => '2025-01-06',
            'ends_at' => '2025-01-20',
            'raw_username' => $trooper->username,
            'raw_start_date' => '06JAN25',
            'raw_end_date' => '20JAN25',
            'raw_excerpt' => 'Family matters, back on the 20th.',
        ]),
        'attendance' => Attendance::factory()->create(['trooper_id' => $trooper->id]),
        'placement' => TrooperPlacement::query()->create(['trooper_id' => $trooper->id, 'unit_id' => null, 'placed_from' => '2024-06-01', 'placed_until' => '2025-02-01', 'source' => 'sync']),
    ];
}

function departedDaysAgo(int $days): array
{
    return ['status' => TrooperStatus::Inactive, 'departed_at' => CarbonImmutable::now()->subDays($days)];
}

it('schedules portal:purge-departed daily beside the other prunes', function () {
    $this->artisan('list');

    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'portal:purge-departed'));

    expect($event)->not->toBeNull()
        ->and($event->getExpression())->toBe('32 4 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(60);
});

it('removes nothing while no period is set, which is the default', function () {
    // Unset or empty (the `.env.example` default, which CI copies) both mean never.
    expect(PurgeDepartedDataHandler::periods())->toBe([
        'periods' => array_fill_keys(array_keys(PurgeDepartedDataHandler::MINIMUM_DAYS), null),
        'invalid' => [],
    ]);

    $gone = trooperWithHistory(departedDaysAgo(5000));
    $old = User::factory()->create(['updated_at' => now()->subYears(5)]);

    $this->artisan('portal:purge-departed')
        ->expectsOutput('No retention period is set (portal.retention), so nothing was removed.')
        ->assertSuccessful();

    expect(TrooperGameIdentity::query()->count())->toBe(1)
        ->and($gone['trooper']->fresh()->username)->toBe($gone['trooper']->username)
        ->and(User::query()->find($old->id))->not->toBeNull()
        ->and(SyncRun::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->count())->toBe(0);
});

it('refuses a period that is not a whole number of days, never applies it, and fails the run', function (mixed $value) {
    retainAllFor(400);
    config(['portal.retention.game_identities_days' => $value]);
    $gone = trooperWithHistory(departedDaysAgo(5000));

    $this->artisan('portal:purge-departed')
        ->expectsOutputToContain('Refused retention periods, never applied: game_identities_days')
        ->assertFailed();

    expect(TrooperGameIdentity::query()->count())->toBe(1)
        ->and($gone['trooper']->fresh()->username)->toBeNull();
})->with([
    'zero' => [0], 'negative' => [-5], 'words' => ['abc'], 'a fraction' => [1.5],
    // `env()` makes "true" a boolean, which must not read as one day.
    'true' => [true], 'a leading zero' => ['0400'], 'an exponent' => ['1e3'], 'a unit' => ['400 days'],
]);

it('reads a period from the environment as whole days', function () {
    retainAllFor(400);
    config(['portal.retention.game_identities_days' => '30', 'portal.retention.identity_days' => ' 400 ']);
    $gone = trooperWithHistory(departedDaysAgo(450));

    $this->artisan('portal:purge-departed')->assertSuccessful();

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and($gone['trooper']->fresh()->username)->toBeNull();
});

it('refuses LOA details and identity periods of a year or less, which the LOA sync would undo', function (string $key) {
    retainFor([$key => 365]);
    $gone = trooperWithHistory(departedDaysAgo(5000));

    $this->artisan('portal:purge-departed')
        ->expectsOutputToContain("Refused retention periods, never applied: {$key}. Each must be a whole number of days, at least {$key} 366.")
        ->assertFailed();

    expect($gone['trooper']->fresh()->username)->toBe($gone['trooper']->username)
        ->and($gone['loa']->fresh()->raw_excerpt)->not->toBeNull();
})->with(['loa_details_days', 'identity_days']);

it('removes or anonymises a trooper past the period, and leaves one within it alone', function () {
    retainAllFor(400);
    $past = trooperWithHistory([...departedDaysAgo(401), 'discord_id' => '100000000000000002']);
    $within = trooperWithHistory(departedDaysAgo(399));

    $this->artisan('portal:purge-departed')->assertSuccessful();

    // Deleted: what no report reads.
    expect(TrooperGameIdentity::query()->find($past['identity']->id))->toBeNull()
        ->and(GameIdentityRejection::query()->find($past['rejection']->id))->toBeNull();

    // Anonymised: the trooper no longer says who they were; their milpac id, join date and departure stay.
    $trooper = $past['trooper']->fresh();
    expect($trooper->only(['username', 'forum_user_id', 'discord_id', 'rank', 'rank_short', 'rank_image_url', 'billet', 'mos', 'tig']))->each->toBeNull()
        ->and($trooper->cav_id)->toBe($past['trooper']->cav_id)
        ->and($trooper->tis?->toDateString())->toBe($past['trooper']->tis?->toDateString())
        ->and($trooper->status)->toBe(TrooperStatus::Inactive)
        ->and($trooper->display_name)->toBe("#{$trooper->cav_id}");

    // The LOA keeps its dates (past weeks' coverage reads them) and loses the forum text.
    $loa = $past['loa']->fresh();
    expect($loa->only(['raw_username', 'raw_start_date', 'raw_end_date', 'raw_excerpt']))->each->toBeNull()
        ->and($loa->trooper_id)->toBe($trooper->id)
        ->and($loa->starts_at->toDateString())->toBe('2025-01-06')
        ->and($loa->ends_at->toDateString())->toBe('2025-01-20');

    // Within the period: everything as it was.
    expect(TrooperGameIdentity::query()->find($within['identity']->id))->not->toBeNull()
        ->and(GameIdentityRejection::query()->find($within['rejection']->id))->not->toBeNull()
        ->and($within['trooper']->fresh()->username)->toBe($within['trooper']->username)
        ->and($within['loa']->fresh()->raw_excerpt)->toBe('Family matters, back on the 20th.');
});

it('keeps the rows past weeks\' totals count, so the totals do not move', function () {
    retainAllFor(400);
    $past = trooperWithHistory(departedDaysAgo(450));
    $marksBefore = Attendance::query()->where('section_practice_id', $past['attendance']->section_practice_id)->count();

    $this->artisan('portal:purge-departed')->assertSuccessful();

    expect(Attendance::query()->find($past['attendance']->id)?->trooper_id)->toBe($past['trooper']->id)
        ->and(Attendance::query()->where('section_practice_id', $past['attendance']->section_practice_id)->count())->toBe($marksBefore)
        ->and(TrooperPlacement::query()->find($past['placement']->id)?->trooper_id)->toBe($past['trooper']->id)
        ->and(Loa::query()->find($past['loa']->id))->not->toBeNull()
        ->and(Trooper::query()->find($past['trooper']->id))->not->toBeNull();
});

it('never touches a trooper who came back, nor one whose departure was never recorded', function () {
    retainAllFor(366);
    $returned = trooperWithHistory(['status' => TrooperStatus::Combat, 'departed_at' => null, 'returned_at' => now()->subDays(2)]);
    // Still marked departed long ago in a stale read, but serving again: the status decides.
    $servingWithStaleDate = trooperWithHistory(['status' => TrooperStatus::Reserve, 'departed_at' => now()->subYears(3)]);
    $undated = trooperWithHistory(['status' => TrooperStatus::Inactive, 'departed_at' => null]);

    $this->artisan('portal:purge-departed')->assertSuccessful();

    foreach ([$returned, $servingWithStaleDate, $undated] as $kept) {
        expect(TrooperGameIdentity::query()->find($kept['identity']->id))->not->toBeNull()
            ->and($kept['trooper']->fresh()->username)->toBe($kept['trooper']->username)
            ->and($kept['loa']->fresh()->raw_excerpt)->not->toBeNull();
    }
});

it('re-checks that a trooper is still departed in the write itself', function () {
    retainAllFor(366);
    $past = trooperWithHistory(departedDaysAgo(400));
    $repository = app(DepartedDataRepository::class);
    $ids = $repository->departedBefore(now()->subDays(30), 0, 10);

    // The roster sync brings them back between the read and the write.
    DB::table('troopers')->where('id', $past['trooper']->id)->update(['status' => TrooperStatus::Combat->value, 'departed_at' => null]);

    $cutoff = CarbonImmutable::now()->subDays(30);
    $counts = $repository->purge($ids, new DepartedCutoffs($cutoff, $cutoff, $cutoff), false);

    expect($ids)->toBe([$past['trooper']->id])
        ->and($counts->total())->toBe(0)
        ->and(TrooperGameIdentity::query()->count())->toBe(1)
        ->and($past['trooper']->fresh()->username)->toBe($past['trooper']->username);
});

it('applies each period on its own', function () {
    retainFor(['game_identities_days' => 100, 'identity_days' => 1000]);
    $past = trooperWithHistory(departedDaysAgo(500));

    $this->artisan('portal:purge-departed')->assertSuccessful();

    expect(TrooperGameIdentity::query()->find($past['identity']->id))->toBeNull()
        ->and($past['loa']->fresh()->raw_excerpt)->not->toBeNull()
        ->and($past['trooper']->fresh()->username)->toBe($past['trooper']->username);
});

it('writes one audit entry per run with the counts, as the system', function () {
    retainAllFor(400);
    trooperWithHistory(departedDaysAgo(450));
    trooperWithHistory(departedDaysAgo(500));

    $this->artisan('portal:purge-departed')
        ->expectsOutput('Game identities and rejections deleted: 4')
        ->expectsOutput('LOAs with forum text cleared: 2')
        ->expectsOutput('Troopers anonymised: 2')
        ->assertSuccessful();

    $entries = AuditLogEntry::query()->where('action', PurgeDepartedDataHandler::ACTION)->get();
    $run = SyncRun::query()->where('source', SyncRun::SOURCE_RETENTION)->sole();

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->actor_id)->toBeNull()
        ->and($entries[0]->target_type)->toBe('SyncRun')
        ->and($entries[0]->target_id)->toBe((string) $run->id)
        ->and(collect($entries[0]->details['changes'])->pluck('field')->all())->toContain('Game identities and rejections deleted: 4', 'Troopers anonymised: 2')
        ->and($run->status)->toBe(SyncRunStatus::Success);

    // A second run finds nothing left to remove, and says so in its own entry.
    $this->artisan('portal:purge-departed')->expectsOutput('Troopers anonymised: 0')->assertSuccessful();

    expect(AuditLogEntry::query()->where('action', PurgeDepartedDataHandler::ACTION)->count())->toBe(2);
});

it('counts on a dry run and writes nothing', function () {
    retainAllFor(400);
    $past = trooperWithHistory(departedDaysAgo(450));
    User::factory()->create(['updated_at' => now()->subYears(2)]);

    $this->artisan('portal:purge-departed --dry-run')
        ->expectsOutput('Game identities and rejections to delete: 2')
        ->expectsOutput('Troopers to anonymise: 1')
        ->expectsOutput('Never-admitted accounts to delete: 1')
        ->expectsOutput('Dry run: nothing was written.')
        ->assertSuccessful();

    expect(TrooperGameIdentity::query()->count())->toBe(1)
        ->and($past['loa']->fresh()->raw_excerpt)->not->toBeNull()
        ->and($past['trooper']->fresh()->username)->toBe($past['trooper']->username)
        ->and(User::query()->count())->toBe(2) // the old account and the rejection's leader
        ->and(SyncRun::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->count())->toBe(0);
});

it('takes the departed in chunks and reaches every one', function () {
    retainFor(['identity_days' => 400, 'unadmitted_users_days' => 30]);
    $troopers = Trooper::factory()->count(5)->create(departedDaysAgo(450));
    User::factory()->count(3)->create(['updated_at' => now()->subDays(60)]);
    $repository = app(DepartedDataRepository::class);

    $seen = [];
    $after = 0;
    while (($ids = $repository->departedBefore(now()->subDays(400), $after, 2)) !== []) {
        expect(count($ids))->toBeLessThanOrEqual(2);
        $seen = [...$seen, ...$ids];
        $after = max($ids);
    }

    expect($seen)->toBe($troopers->modelKeys());

    // The handler with a chunk of 2: three chunks of troopers and two of accounts, counted across all of them, on a dry
    // run (nothing removed between chunks) and for real.
    $this->app->when(PurgeDepartedDataHandler::class)->needs('$chunk')->give(2);

    $this->artisan('portal:purge-departed --dry-run')
        ->expectsOutput('Troopers to anonymise: 5')
        ->expectsOutput('Never-admitted accounts to delete: 3')
        ->assertSuccessful();
    $this->artisan('portal:purge-departed')
        ->expectsOutput('Troopers anonymised: 5')
        ->expectsOutput('Never-admitted accounts deleted: 3')
        ->assertSuccessful();

    expect(Trooper::query()->whereNotNull('username')->count())->toBe(0)
        ->and(SyncRun::query()->where('source', SyncRun::SOURCE_RETENTION)->sole()->cursor['counts'])->toContain('Troopers anonymised: 5');
});

it('applies the LOA details and identity periods each to its own kind', function () {
    retainFor(['loa_details_days' => 400, 'identity_days' => 800]);
    $middle = trooperWithHistory(departedDaysAgo(500));
    $oldest = trooperWithHistory(departedDaysAgo(900));

    $this->artisan('portal:purge-departed')->assertSuccessful();

    expect($middle['loa']->fresh()->raw_excerpt)->toBeNull()
        ->and($middle['trooper']->fresh()->username)->toBe($middle['trooper']->username)
        ->and($oldest['loa']->fresh()->raw_excerpt)->toBeNull()
        ->and($oldest['trooper']->fresh()->username)->toBeNull();
});

it('closes a run an earlier one left open', function () {
    retainFor(['game_identities_days' => 30]);
    $orphan = SyncRun::factory()->create(['source' => SyncRun::SOURCE_RETENTION, 'status' => SyncRunStatus::InProgress, 'started_at' => now()->subDay()]);

    $this->artisan('portal:purge-departed')->assertSuccessful();

    expect($orphan->fresh()->status)->toBe(SyncRunStatus::Failure);
});

it('deletes accounts never admitted after their last sign-in, keeping the log of it without the name', function () {
    retainFor(['unadmitted_users_days' => 90]);
    $signIn = app(RecordSignIn::class);

    $refusedLongAgo = User::factory()->create(['updated_at' => now()->subDays(200)]);
    Carbon::setTestNow(now()->subDays(200));
    $signIn->refused($refusedLongAgo, 'Not a serving member.', 'https://portal.test', null);
    Carbon::setTestNow('2026-12-15 04:32:00');
    DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $refusedLongAgo->id, 'payload' => '', 'last_activity' => now()->subDays(200)->timestamp]);
    DB::table('notifications')->insert(['id' => 'b7c1f6a0-0000-4000-8000-000000000001', 'type' => 'Test', 'notifiable_type' => (new User)->getMorphClass(), 'notifiable_id' => $refusedLongAgo->id, 'data' => '{}', 'created_at' => now()->subDays(200)]);

    // Created long ago, but refused again last week: their last sign-in is recent.
    $refusedRecently = User::factory()->create(['updated_at' => now()->subDays(200)]);
    $signIn->refused($refusedRecently, 'Not a serving member.', 'https://portal.test', null);

    $member = User::factory()->create(['cav_id' => 123456, 'updated_at' => now()->subDays(500)]);
    $admin = User::factory()->admin()->create(['updated_at' => now()->subDays(500)]);
    // Once acted in the portal (here: was made Admin, then not): their history names them.
    $actedOnce = User::factory()->create(['updated_at' => now()->subDays(500)]);
    AuditLogEntry::factory()->create(['actor_id' => $actedOnce->id, 'action' => 'user.admin_revoked', 'target_type' => 'User', 'target_id' => (string) $actedOnce->id, 'created_at' => now()->subDays(400)]);
    // Named only as the person an Admin acted for: the log names them too.
    $actedFor = User::factory()->create(['updated_at' => now()->subDays(500)]);
    AuditLogEntry::factory()->create(['actor_id' => $admin->id, 'on_behalf_of_id' => $actedFor->id, 'action' => 'weekly_report.sent', 'target_type' => 'WeeklyReport', 'target_id' => '1', 'created_at' => now()->subDays(400)]);

    $this->artisan('portal:purge-departed')->expectsOutput('Never-admitted accounts deleted: 1')->assertSuccessful();

    expect(User::query()->find($refusedLongAgo->id))->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $refusedLongAgo->id)->exists())->toBeFalse()
        ->and(User::query()->find($refusedRecently->id))->not->toBeNull()
        ->and(User::query()->find($member->id))->not->toBeNull()
        ->and(User::query()->find($admin->id))->not->toBeNull()
        ->and(User::query()->find($actedOnce->id))->not->toBeNull()
        ->and(User::query()->find($actedFor->id))->not->toBeNull()
        ->and(DB::table('notifications')->where('notifiable_id', $refusedLongAgo->id)->exists())->toBeFalse();

    $refusal = AuditLogEntry::query()->where('action', 'auth.refused')->where('target_id', (string) $refusedLongAgo->id)->sole();
    expect($refusal->actor_id)->toBeNull()
        ->and($refusal->details)->toBeNull()
        ->and($refusal->page)->toBeNull();
});

it('still writes the run\'s one audit entry when it stops on an error, with what it had done', function () {
    retainAllFor(400);
    trooperWithHistory(departedDaysAgo(450));
    $real = app(DepartedDataRepository::class);
    $this->app->instance(DepartedDataRepository::class, new class($real) implements DepartedDataRepository
    {
        public function __construct(private DepartedDataRepository $real) {}

        public function departedBefore($cutoff, int $afterId, int $limit): array
        {
            return $this->real->departedBefore($cutoff, $afterId, $limit);
        }

        public function purge(array $trooperIds, DepartedCutoffs $cutoffs, bool $dryRun): DepartedPurgeCounts
        {
            return $this->real->purge($trooperIds, $cutoffs, $dryRun);
        }

        public function unadmittedUsersBefore($cutoff, int $afterId, int $limit): array
        {
            throw new RuntimeException('database went away');
        }

        public function deleteUnadmittedUsers(array $userIds, $cutoff, bool $dryRun): int
        {
            return 0;
        }
    });

    expect(fn () => $this->artisan('portal:purge-departed')->run())->toThrow(RuntimeException::class, 'database went away');

    $entry = AuditLogEntry::query()->where('action', PurgeDepartedDataHandler::ACTION)->sole();
    expect(collect($entry->details['changes'])->pluck('field')->all())->toContain('Troopers anonymised: 1', 'Stopped on an unexpected error (RuntimeException); the chunks before it stay removed.')
        ->and(collect($entry->details['changes'])->pluck('field')->implode(' '))->not->toContain('database went away')
        ->and(SyncRun::query()->where('source', SyncRun::SOURCE_RETENTION)->sole()->status)->toBe(SyncRunStatus::Failure);
});
