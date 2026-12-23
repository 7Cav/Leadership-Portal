<?php

namespace App\Repositories\SyncRunRepository;

use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Repositories\SyncFailStreak;
use App\Repositories\SyncRunRepository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class Eloquent implements SyncRunRepository
{
    /**
     * The most of `sync_runs.error` a run keeps. The column is a MySQL `text` (64KB), and a strict MySQL refuses a
     * longer value outright, so an unbounded summary would fail the close and leave the run `in_progress`. 2,000
     * characters is the LOA sync's own cap, and at four bytes a character it stays well inside the column.
     */
    private const ERROR_LENGTH = 2000;

    public function open(string $source, int|string $triggeredBy, ?int $sectionPracticeId = null, ?int $unitId = null): SyncRun
    {
        return SyncRun::query()->forceCreate([
            'source' => $source,
            'started_at' => now(),
            'status' => SyncRunStatus::InProgress,
            'triggered_by' => (string) $triggeredBy,
            'section_practice_id' => $sectionPracticeId,
            'unit_id' => $unitId,
        ]);
    }

    public function complete(SyncRun $run, int $inserted, int $updated, int $inactivated, int $errored, ?string $error = null, int $needsReview = 0): void
    {
        $run->forceFill([
            'finished_at' => now(),
            'status' => $errored > 0 ? SyncRunStatus::Partial : SyncRunStatus::Success,
            'inserted' => $inserted,
            'updated' => $updated,
            'inactivated' => $inactivated,
            'errored' => $errored,
            'needs_review' => $needsReview,
            'error' => $error === null ? null : mb_substr($error, 0, self::ERROR_LENGTH),
        ])->save();
    }

    public function saveCursor(SyncRun $run, array $cursor): void
    {
        $run->forceFill(['cursor' => $cursor])->save();
    }

    public function latestCursor(string $source): ?array
    {
        return SyncRun::query()
            ->where('source', $source)
            ->whereNotNull('cursor')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->value('cursor');
    }

    public function fail(SyncRun $run, string $error, bool $internal = false): void
    {
        $run->forceFill([
            'finished_at' => now(),
            'status' => SyncRunStatus::Failure,
            'error' => mb_substr($error, 0, self::ERROR_LENGTH),
            'internal_error' => $internal,
        ])->save();
    }

    public function failOrphaned(string $source, ?int $sectionPracticeId = null): int
    {
        return SyncRun::query()
            ->where('source', $source)
            ->when($sectionPracticeId !== null, fn ($query) => $query->where('section_practice_id', $sectionPracticeId))
            ->where('status', SyncRunStatus::InProgress)
            ->update([
                'finished_at' => now(),
                'status' => SyncRunStatus::Failure,
                'error' => 'The run stopped before it could record a result (the worker was likely killed).',
            ]);
    }

    public function latestForUnit(string $source, int $unitId): ?SyncRun
    {
        return SyncRun::query()
            ->where('source', $source)
            ->where('unit_id', $unitId)
            ->whereNotNull('finished_at')
            ->where('status', '!=', SyncRunStatus::InProgress)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();
    }

    public function latestFinished(string $source): ?SyncRun
    {
        return SyncRun::query()
            ->where('source', $source)
            ->whereNotNull('finished_at')
            ->where('status', '!=', SyncRunStatus::InProgress)
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->first();
    }

    public function latestSuccessful(string $source): ?SyncRun
    {
        return SyncRun::query()
            ->where('source', $source)
            ->where('status', SyncRunStatus::Success)
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->first();
    }

    public function failStreak(string $source): SyncFailStreak
    {
        $own = fn () => SyncRun::query()
            ->where('source', $source)
            ->whereNull('section_practice_id')
            ->whereNull('unit_id');

        $lastGood = $own()->where('status', SyncRunStatus::Success)->max('id');

        $bad = $own()
            ->whereIn('status', [SyncRunStatus::Failure, SyncRunStatus::Partial])
            ->when($lastGood !== null, fn (Builder $query) => $query->where('id', '>', $lastGood));

        $failures = (clone $bad)->count();

        if ($failures === 0) {
            return new SyncFailStreak;
        }

        $first = (clone $bad)->orderBy('id')->value('started_at');
        $latest = (clone $bad)->orderByDesc('id')->first(['error']);

        return new SyncFailStreak(
            failures: $failures,
            failingSince: CarbonImmutable::parse($first, 'UTC')->toDateTimeImmutable(),
            failed: (clone $bad)->where('status', SyncRunStatus::Failure)->count(),
            latestError: $latest?->error,
        );
    }

    public function firstSuccessfulAt(string $source): ?CarbonImmutable
    {
        $at = SyncRun::query()
            ->where('source', $source)
            ->whereIn('status', [SyncRunStatus::Success, SyncRunStatus::Partial])
            ->min('started_at');

        return $at === null ? null : CarbonImmutable::parse($at, 'UTC');
    }

    public function latestForPractice(string $source, int $sectionPracticeId): ?SyncRun
    {
        return SyncRun::query()
            ->where('source', $source)
            ->where('section_practice_id', $sectionPracticeId)
            ->whereNotNull('finished_at')
            ->where('status', '!=', SyncRunStatus::InProgress)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();
    }

    public function existsForPractice(string $source, int $sectionPracticeId): bool
    {
        return SyncRun::query()->where('source', $source)->where('section_practice_id', $sectionPracticeId)->exists();
    }

    public function pageOf(array $sources, int $perPage, int $page, ?CarbonImmutable $since = null, ?string $status = null, bool $hideQuiet = false): LengthAwarePaginator
    {
        return SyncRun::query()
            ->whereIn('source', $sources)
            ->when($since !== null, fn ($query) => $query->where('started_at', '>=', $since))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($hideQuiet, fn ($query) => $query->whereNot(fn ($quiet) => $this->quiet($quiet)))
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function quietCountOf(array $sources, ?CarbonImmutable $since = null, ?string $status = null): int
    {
        return SyncRun::query()
            ->whereIn('source', $sources)
            ->when($since !== null, fn ($query) => $query->where('started_at', '>=', $since))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->where(fn ($quiet) => $this->quiet($quiet))
            ->count();
    }

    /** A quiet run: it succeeded, and added, updated, left and skipped nothing. */
    /** @param  Builder<SyncRun>  $query */
    private function quiet(Builder $query): void
    {
        $query->where('status', SyncRunStatus::Success->value)
            ->where('inserted', 0)
            ->where('updated', 0)
            ->where('inactivated', 0)
            ->where('errored', 0);
    }

    public function findOf(array $sources, int $id): ?SyncRun
    {
        return SyncRun::query()->whereIn('source', $sources)->find($id);
    }
}
