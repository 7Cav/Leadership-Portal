<?php

namespace App\Repositories\SectionPracticeRepository;

use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\RollcallPostCheck;
use App\Models\SectionPractice;
use App\Models\SectionPracticeSlot;
use App\Models\TrooperStatus;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\PracticeHeldState;
use App\Repositories\PracticeWeekStatus;
use App\Repositories\RollcallFlow;
use App\Repositories\SectionPracticeRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class Eloquent implements SectionPracticeRepository
{
    /** A post check cleared: not read yet for the thread the practice links now. */
    private const NO_POST_CHECK = ['rollcall_post_check' => null, 'rollcall_post_check_detail' => null, 'rollcall_post_checked_at' => null];

    public function findOrCreate(int $sectionId, CarbonInterface $weekStart, bool $keepDemo = false, ?int $flowVersion = null): SectionPractice
    {
        $weekStart = WeekOf::requireStart($weekStart);

        if (! Unit::query()->whereKey($sectionId)->where('type', UnitType::Section->value)->exists()) {
            throw new InvalidArgumentException("Unit {$sectionId} is not a section; practices are per section (AD-14).");
        }

        $key = ['section_id' => $sectionId, 'week_start' => $weekStart];

        try {
            // A new week takes the roll call flow it starts under (#703); a found one keeps its own.
            $practice = SectionPractice::query()->createOrFirst($key, ['flow_version' => $flowVersion ?? RollcallFlow::forWeek($weekStart)]);
        } catch (UniqueConstraintViolationException $e) {
            // createOrFirst's own re-read is a plain (snapshot) read: inside a MySQL REPEATABLE
            // READ transaction that has already read, it cannot see a row a racing submit committed
            // after that snapshot, so it rethrows. A locking read always sees the latest committed
            // row, so the insert-or-find holds inside the audited transaction too.
            $practice = SectionPractice::query()->where($key)->sharedLock()->first() ?? throw $e;
        }

        // Found a generated demo practice (#115): a real mark is about to hang off it, so it is
        // real from now on — a demo purge or regeneration must leave it and that week alone.
        if ($practice->is_demo && ! $keepDemo) {
            $practice->forceFill(['is_demo' => false])->save();
        }

        return $practice;
    }

    public function find(int $sectionId, CarbonInterface $weekStart): ?SectionPractice
    {
        return SectionPractice::query()
            ->with(['rollcallPostedBy', 'confirmedBy'])
            ->where('section_id', $sectionId)
            ->where('week_start', WeekOf::requireStart($weekStart))
            ->first();
    }

    public function forSections(array $sectionIds, CarbonInterface $weekStart): Collection
    {
        $weekStart = WeekOf::requireStart($weekStart);

        if ($sectionIds === []) {
            return collect();
        }

        return SectionPractice::query()
            ->whereIn('section_id', $sectionIds)
            ->where('week_start', $weekStart)
            ->get()
            ->keyBy('section_id')
            ->toBase();
    }

    public function heldStates(array $sectionIds, CarbonInterface $weekStart, ?CarbonInterface $now = null): array
    {
        $weekStart = WeekOf::requireStart($weekStart);
        $ids = array_values(array_unique(array_map('intval', $sectionIds)));

        if ($ids === []) {
            return [];
        }

        $now ??= CarbonImmutable::now();
        $practices = $this->forSections($ids, $weekStart);
        $slots = SectionPracticeSlot::query()->whereIn('section_id', $ids)->get()->keyBy('section_id');
        // A leader's mark holds a practice: never LOA or Excused, and never an automatic makeup (as the roster reads it).
        $marked = $practices->isEmpty() ? collect() : Attendance::query()
            ->whereIn('section_practice_id', $practices->pluck('id'))
            ->whereNotIn('status', [AttendanceStatus::Loa->value, AttendanceStatus::Excused->value])
            ->where(fn ($query) => $query->where('status', '!=', AttendanceStatus::Makeup->value)
                ->orWhereNull('source')
                ->orWhere('source', '!=', AttendanceSource::Auto->value))
            ->distinct()
            ->pluck('section_practice_id')
            ->flip();

        $out = [];
        foreach ($ids as $id) {
            $practice = $practices->get($id);
            $out[$id] = PracticeHeldState::of($weekStart, $practice, $slots->get($id), $practice !== null && $marked->has($practice->id), $now);
        }

        return $out;
    }

    public function weekStatuses(int $sectionId, CarbonInterface $firstWeek, CarbonInterface $lastWeek, array $excused = []): Collection
    {
        $firstWeek = WeekOf::requireStart($firstWeek);
        $lastWeek = WeekOf::requireStart($lastWeek);

        // A mark of a trooper whose leave covers that week is not counted: the caller counts them once, mark or not.
        $excusedSql = [];
        $bindings = [];
        foreach ($excused as $date => $trooperIds) {
            if ($trooperIds === []) {
                continue;
            }
            $excusedSql[] = '(section_practices.week_start = ? and attendance.trooper_id in ('.implode(', ', array_fill(0, count($trooperIds), '?')).'))';
            $bindings = [...$bindings, WeekOf::requireStart(CarbonImmutable::parse($date, 'UTC'))->toDateTimeString(), ...array_map('intval', $trooperIds)];
        }
        $notExcused = $excusedSql === [] ? '' : ' and not ('.implode(' or ', $excusedSql).')';

        return SectionPractice::query()
            ->where('section_practices.section_id', $sectionId)
            ->whereBetween('section_practices.week_start', [$firstWeek, $lastWeek])
            ->leftJoin('attendance', 'attendance.section_practice_id', '=', 'section_practices.id')
            // Only marks of troopers placed in the section now count, the same population the
            // rollcall screen lists; any row's change still makes a posted rollcall stale.
            ->leftJoin('troopers', function ($join) {
                $join->on('troopers.id', '=', 'attendance.trooper_id')
                    ->on('troopers.primary_section_id', '=', 'section_practices.section_id')
                    ->whereIn('troopers.status', TrooperStatus::servingValues());
            })
            ->groupBy('section_practices.id', 'section_practices.week_start', 'section_practices.rollcall_posted_at')
            ->withCasts(['marked' => 'integer', 'last_marked_at' => 'immutable_datetime'])
            ->select(['section_practices.id', 'section_practices.week_start', 'section_practices.rollcall_posted_at'])
            ->selectRaw("coalesce(sum(case when troopers.id is not null and attendance.status is not null{$notExcused} then 1 else 0 end), 0) as marked", $bindings)
            ->selectRaw('max(attendance.updated_at) as last_marked_at')
            ->get()
            ->mapWithKeys(fn (SectionPractice $practice) => [$practice->week_start->toDateString() => new PracticeWeekStatus(
                weekStart: $practice->week_start,
                marked: $practice->marked,
                posted: $practice->rollcall_posted_at !== null
                    && ($practice->last_marked_at === null || $practice->last_marked_at->lessThanOrEqualTo($practice->rollcall_posted_at)),
            )])
            ->toBase();
    }

    public function markRollcallPosted(SectionPractice $practice, int $userId, ?string $threadUrl = null, bool $clearThread = false): SectionPractice
    {
        $link = $threadUrl ?? ($clearThread ? null : $practice->rollcall_thread_url);

        $practice->forceFill([
            // The stamp this replaces, so a mistaken "I edited the forum post" can be undone.
            'rollcall_post_undo' => [
                'at' => $practice->rollcall_posted_at?->toIso8601String(),
                'by' => $practice->rollcall_posted_by,
                'threadUrl' => $practice->rollcall_thread_url,
            ],
            'rollcall_posted_at' => now(),
            'rollcall_posted_by' => $userId,
            'rollcall_thread_url' => $link,
            // A new link is a new thread to check, and no link has nothing to check; the same one keeps what was found in it.
            ...($link === $practice->rollcall_thread_url ? [] : self::NO_POST_CHECK),
        ])->save();

        return $practice->load('rollcallPostedBy');
    }

    public function undoRollcallPosted(SectionPractice $practice): ?SectionPractice
    {
        $undo = $practice->rollcall_post_undo;

        // Only a stamp that replaced an earlier post, an edit, is undone: the first one is the post itself.
        if (! is_array($undo) || ($undo['at'] ?? null) === null) {
            return null;
        }

        $practice->forceFill([
            'rollcall_posted_at' => $undo['at'] ?? null,
            'rollcall_posted_by' => $undo['by'] ?? null,
            'rollcall_thread_url' => $undo['threadUrl'] ?? null,
            'rollcall_post_undo' => null,
            ...self::NO_POST_CHECK,
        ])->save();

        return $practice->load('rollcallPostedBy');
    }

    public function postedWithThreadFrom(CarbonInterface $firstWeek): Collection
    {
        return SectionPractice::query()
            ->whereNotNull('rollcall_posted_at')
            ->whereNotNull('rollcall_thread_url')
            ->where('is_demo', false)
            ->where('week_start', '>=', WeekOf::requireStart($firstWeek))
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    public function recordPostCheck(SectionPractice $practice, string $threadUrl, RollcallPostCheck $check, ?string $detail = null): bool
    {
        return SectionPractice::query()
            ->whereKey($practice->id)
            ->where('rollcall_thread_url', $threadUrl)
            ->whereNotNull('rollcall_posted_at')
            ->update([
                'rollcall_post_check' => $check->value,
                'rollcall_post_check_detail' => $detail === null ? null : mb_substr($detail, 0, 255),
                'rollcall_post_checked_at' => now(),
            ]) > 0;
    }

    public function postedLinkingThread(int $threadId, int $exceptId): Collection
    {
        // `/threads/{slug}.{id}/` or `/threads/{id}/`: the id follows a dot or the path segment.
        return SectionPractice::query()
            ->with('section')
            ->whereKeyNot($exceptId)
            ->whereNotNull('rollcall_posted_at')
            ->where('is_demo', false)
            ->where(fn ($query) => $query
                ->where('rollcall_thread_url', 'like', "%.{$threadId}%")
                ->orWhere('rollcall_thread_url', 'like', "%/threads/{$threadId}%"))
            ->orderBy('week_start')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    public function confirm(SectionPractice $practice, int $userId, bool $held = true): SectionPractice
    {
        $practice->forceFill(['confirmed_at' => now(), 'confirmed_by' => $userId, 'not_held' => ! $held])->save();

        return $practice->load('confirmedBy');
    }

    public function unconfirm(SectionPractice $practice): SectionPractice
    {
        if ($practice->confirmed_at !== null) {
            $practice->forceFill(['confirmed_at' => null, 'confirmed_by' => null, 'not_held' => false])->save();
        }

        return $practice;
    }

    public function findById(int $id): ?SectionPractice
    {
        return SectionPractice::query()->find($id);
    }

    public function lockById(int $id): ?SectionPractice
    {
        return SectionPractice::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function stampCapture(SectionPractice $practice, string $serverRef, \DateTimeInterface $capturedAt, string $captureSource, ?\DateTimeInterface $windowStart = null, ?\DateTimeInterface $windowEnd = null): SectionPractice
    {
        $practice->forceFill([
            'server_ref' => $serverRef,
            'captured_at' => $capturedAt,
            'capture_source' => $captureSource,
            'window_start' => $windowStart,
            'window_end' => $windowEnd,
        ])->save();

        return $practice;
    }

    public function changeWeek(SectionPractice $practice, ?\DateTimeInterface $movedTo, bool $cancelled): SectionPractice
    {
        $practice->forceFill([
            'slot_moved_to' => $cancelled ? null : $movedTo,
            'slot_cancelled' => $cancelled,
        ])->save();

        return $practice;
    }

    public function markCreated(SectionPractice $practice, int $userId): SectionPractice
    {
        if ($practice->rollcall_created_at === null) {
            $practice->forceFill(['rollcall_created_at' => CarbonImmutable::now(), 'rollcall_created_by' => $userId])->save();
        }

        return $practice;
    }

    public function hasPracticesFor(Unit $unit): bool
    {
        return SectionPractice::query()->where('section_id', $unit->getKey())->exists();
    }

    public function deleteIfUnused(SectionPractice $practice): bool
    {
        $nothingIn = fn (string $table) => fn ($query) => $query->selectRaw('1')
            ->from($table)
            ->whereColumn("{$table}.section_practice_id", 'section_practices.id');

        return SectionPractice::query()
            ->whereKey($practice->id)
            ->whereNull('server_ref')
            ->whereNull('captured_at')
            ->whereNull('rollcall_posted_at')
            ->whereNull('confirmed_at')
            // A week whose practice was moved or cancelled keeps that (#392).
            ->whereNull('slot_moved_to')
            ->where('slot_cancelled', false)
            ->whereNotExists($nothingIn('attendance'))
            ->whereNotExists($nothingIn('cross_section_sightings'))
            ->whereNotExists($nothingIn('practice_capture_players'))
            ->whereNotExists($nothingIn('sync_runs'))
            ->delete() > 0;
    }
}
