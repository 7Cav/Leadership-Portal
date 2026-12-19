<?php

namespace App\Repositories\DepartedDataRepository;

use App\Models\AuditLogEntry;
use App\Models\GameIdentityRejection;
use App\Models\Loa;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\TrooperStatus;
use App\Models\User;
use App\Repositories\DepartedCutoffs;
use App\Repositories\DepartedDataRepository;
use App\Repositories\DepartedPurgeCounts;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class Eloquent implements DepartedDataRepository
{
    /** The trooper columns that say who they were. `cav_id`, `tis`, the status and the placement stay (see the interface). */
    private const IDENTITY_COLUMNS = ['username', 'forum_user_id', 'discord_id', 'rank', 'rank_short', 'rank_image_url', 'billet', 'mos', 'tig'];

    /** The LOA columns copied from the forum post. The dates the portal read from it stay: past weeks' coverage uses them. */
    private const LOA_DETAIL_COLUMNS = ['raw_username', 'raw_start_date', 'raw_end_date', 'raw_excerpt'];

    public function departedBefore(CarbonInterface $cutoff, int $afterId, int $limit): array
    {
        return $this->departed($cutoff)
            ->where('troopers.id', '>', $afterId)
            ->orderBy('troopers.id')
            ->limit($limit)
            ->pluck('troopers.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function purge(array $trooperIds, DepartedCutoffs $cutoffs, bool $dryRun): DepartedPurgeCounts
    {
        if ($trooperIds === [] || $cutoffs->isEmpty()) {
            return new DepartedPurgeCounts;
        }

        $run = function () use ($trooperIds, $cutoffs, $dryRun) {
            $identities = $cutoffs->gameIdentities === null ? null
                : TrooperGameIdentity::query()->whereIn('trooper_id', $this->due($trooperIds, $cutoffs->gameIdentities));
            $rejections = $cutoffs->gameIdentities === null ? null
                : GameIdentityRejection::query()->whereIn('trooper_id', $this->due($trooperIds, $cutoffs->gameIdentities));

            $loas = $cutoffs->loaDetails === null ? null
                : Loa::query()->whereIn('trooper_id', $this->due($trooperIds, $cutoffs->loaDetails))->where($this->anyFilled(self::LOA_DETAIL_COLUMNS));

            $troopers = $cutoffs->identity === null ? null
                // Not through `due()`: MySQL refuses an UPDATE whose subquery reads the table it updates (error 1093).
                : $this->departed($cutoffs->identity)->whereIn('troopers.id', $trooperIds)->where($this->anyFilled(self::IDENTITY_COLUMNS));

            if ($dryRun) {
                return new DepartedPurgeCounts(
                    gameIdentities: ($identities?->count() ?? 0) + ($rejections?->count() ?? 0),
                    loas: $loas?->count() ?? 0,
                    troopers: $troopers?->count() ?? 0,
                );
            }

            return new DepartedPurgeCounts(
                gameIdentities: ($identities?->delete() ?? 0) + ($rejections?->delete() ?? 0),
                loas: $loas?->update(array_fill_keys(self::LOA_DETAIL_COLUMNS, null)) ?? 0,
                troopers: $troopers?->update(array_fill_keys(self::IDENTITY_COLUMNS, null)) ?? 0,
            );
        };

        return $dryRun ? $run() : DB::transaction($run);
    }

    public function unadmittedUsersBefore(CarbonInterface $cutoff, int $afterId, int $limit): array
    {
        return $this->unadmitted($cutoff)
            ->where('users.id', '>', $afterId)
            ->orderBy('users.id')
            ->limit($limit)
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function deleteUnadmittedUsers(array $userIds, CarbonInterface $cutoff, bool $dryRun): int
    {
        if ($userIds === []) {
            return 0;
        }

        $users = fn () => $this->unadmitted($cutoff)->whereIn('users.id', $userIds);

        if ($dryRun) {
            return $users()->count();
        }

        return DB::transaction(function () use ($users) {
            $ids = $users()->lockForUpdate()->pluck('users.id')->all();

            if ($ids === []) {
                return 0;
            }

            // Their own sign-in entries stay in the log, so the count of sign-ins and refusals holds, without saying who.
            AuditLogEntry::query()
                ->whereIn('actor_id', $ids)
                ->where('action', 'like', 'auth.%')
                ->update(['actor_id' => null, 'details' => null, 'page' => null]);

            DB::table('sessions')->whereIn('user_id', $ids)->delete();
            DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id', $ids)->delete();

            return User::query()->whereIn('id', $ids)->delete();
        });
    }

    /** @return Builder<Trooper> the departed troopers who left before `$cutoff` (see the interface). */
    private function departed(CarbonInterface $cutoff): Builder
    {
        return Trooper::query()
            ->whereNotIn('troopers.status', TrooperStatus::servingValues())
            ->whereNotNull('troopers.departed_at')
            ->where('troopers.departed_at', '<', $cutoff);
    }

    /**
     * Those of `$trooperIds` still departed before `$cutoff`, as a subquery: each write re-checks, in its own statement,
     * that nobody it touches came back.
     *
     * @param  list<int>  $trooperIds
     * @return Builder<Trooper>
     */
    private function due(array $trooperIds, CarbonInterface $cutoff): Builder
    {
        return $this->departed($cutoff)->whereIn('troopers.id', $trooperIds)->select('troopers.id');
    }

    /**
     * Never admitted, last seen before `$cutoff`, and never acted (see the interface). `audit_log.target_id` is a string
     * column, so the account's id is cast to compare it.
     *
     * @return Builder<User>
     */
    private function unadmitted(CarbonInterface $cutoff): Builder
    {
        $ownSignIn = fn (QueryBuilder $q) => $q->where('audit_log.action', 'like', 'auth.%')
            ->where('audit_log.target_type', class_basename(User::class))
            ->whereRaw('audit_log.target_id = CAST(users.id AS CHAR)');

        return User::query()
            ->whereNull('users.cav_id')
            ->where('users.is_admin', false)
            ->where('users.updated_at', '<', $cutoff)
            ->whereNotExists(fn (QueryBuilder $q) => $q->from('audit_log')
                ->where($ownSignIn)
                ->where('audit_log.created_at', '>=', $cutoff))
            ->whereNotExists(fn (QueryBuilder $q) => $q->from('audit_log')
                ->where(fn (QueryBuilder $who) => $who->whereColumn('audit_log.actor_id', 'users.id')->orWhereColumn('audit_log.on_behalf_of_id', 'users.id'))
                ->whereNot($ownSignIn));
    }

    /**
     * @param  list<string>  $columns
     * @return \Closure(Builder<Model>): void any of `$columns` still holds a value
     */
    private function anyFilled(array $columns): \Closure
    {
        return function (Builder $q) use ($columns) {
            foreach ($columns as $column) {
                $q->orWhereNotNull($column);
            }
        };
    }
}
