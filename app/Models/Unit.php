<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A node in the chain of command (AD-18): adjacency list (`parent_id`) plus a cached
 * materialized `path`. Portal-owned (AD-22) — the write side (Commands/Units) is the sole
 * author; there is no synced writer.
 *
 * `path` and `parent_id` are not mass-assignable: both are computed by the Repository layer
 * inside a transaction, never taken from caller-supplied form data directly. Deliberately
 * not naming that class here — Deptrac forbids `Model → Repository` (AD-1), and pint's
 * `fully_qualified_strict_types` fixer turns any `{@see}` reference into a real `use` import,
 * which would quietly create that reverse edge.
 *
 * `kind` says whether the node is on the line or a group off it ({@see UnitKind}); it is written once, by the creating
 * repository call, and never mass-assigned. `label` is an optional team label an Admin sets by hand, shown next to the
 * name: nothing in Cav's data names it. `game_id` is the game the unit plays, an Admin's pick from the Games list;
 * a unit without one plays the game of the nearest unit above it that has one
 * (worked out by `UnitGame` in the repository layer). Not mass-assigned. `lead_position_id` is the billet whose holder
 * leads a regimental staff portfolio the import made (shown as its lead, or vacant); written by the import only.
 * `created_by` is the user who added the unit by hand, who may undo the add for {@see UNDO_ADD_MINUTES} minutes while it
 * is still empty; null for the import's units. Not mass-assigned. `deactivated_at` and `deactivated_by` say when an Admin
 * deactivated the unit and who; an inactive unit and everything under it are left out of every list of units
 * ({@see active()}). Not mass-assigned.
 */
#[Fillable(['type', 'name', 'callsign', 'label'])]
class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    /** How long after adding a unit its creator may undo the add. */
    public const UNDO_ADD_MINUTES = 60;

    /** Every unit gets the secret of its roll call result image URLs when it is created (#641). Never mass-assigned. */
    protected static function booted(): void
    {
        static::creating(function (Unit $unit) {
            $unit->rollcall_image_token ??= Str::random(40);
        });
    }

    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'type' => UnitType::class,
            'kind' => UnitKind::class,
            'lead_position_id' => 'integer',
            'game_id' => 'integer',
            'deactivated_at' => 'immutable_datetime',
            'deactivated_by' => 'integer',
        ];
    }

    /** Until when `$user` may undo adding this unit: null when they did not add it, or the hour is over. */
    public function undoAddUntil(User $user): ?CarbonImmutable
    {
        if ($this->created_by === null || $this->created_by !== $user->id || $this->created_at === null) {
            return null;
        }

        $until = CarbonImmutable::parse($this->created_at)->addMinutes(self::UNDO_ADD_MINUTES);

        return $until->isFuture() ? $until : null;
    }

    /**
     * What the unit's leader is called, with the unit: `Section Leader 2/1/A/1-7`. Cav's data names no billet title,
     * so it follows the unit's type. Used where an Admin acts as the billet (#379).
     */
    public function billet(): string
    {
        $title = match ($this->type) {
            UnitType::Regiment => 'Regimental Commander',
            UnitType::Battalion => 'Battalion Commander',
            UnitType::Company => 'Company Commander',
            UnitType::Platoon => 'Platoon Leader',
            UnitType::Section => 'Section Leader',
            default => 'Leader',
        };

        return $title.' '.($this->callsign ?? $this->name);
    }

    /**
     * Only the units no Admin deactivated, nor any unit above them: the subtree of an inactive unit is inactive with it.
     * A unit's `path` starts with the path of every unit above it (AD-18), so one `NOT EXISTS` finds an inactive
     * ancestor at any depth. Paths hold only digits and "/", so `LIKE` has no wildcard to trip on.
     *
     * @param  Builder<Unit>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        self::withoutInactive($query, null);
    }

    /**
     * {@see active()} as it stood until `$until`: only the units neither deactivated before then, nor under a unit
     * deactivated before then. How an ended week reads its sections (#1022): a unit deactivated during the week counts
     * nowhere in it, as it counted nowhere while the week ran, and one deactivated only after the week ended still
     * counts for it. Read from `deactivated_at` as it is now, so a unit reactivated since reads as never deactivated.
     *
     * @param  Builder<Unit>  $query
     */
    #[Scope]
    protected function activeThrough(Builder $query, CarbonInterface $until): void
    {
        self::withoutInactive($query, $until);
    }

    /**
     * @param  Builder<Unit>  $query
     */
    private static function withoutInactive(Builder $query, ?CarbonInterface $until): void
    {
        $path = $query->qualifyColumn('path');
        $prefix = in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
            ? "CONCAT(inactive_units.path, '%')"
            : "inactive_units.path || '%'";

        $query->whereNotExists(fn ($inactive) => $inactive
            ->selectRaw('1')
            ->from('units as inactive_units')
            ->whereNotNull('inactive_units.deactivated_at')
            ->when($until !== null, fn ($q) => $q->where('inactive_units.deactivated_at', '<', $until))
            ->whereRaw("{$path} LIKE {$prefix}"));
    }

    public function isLine(): bool
    {
        return $this->kind === null || $this->kind->isLine();
    }

    /**
     * Whether this unit may pick a game of its own: when no unit above it has one. A unit under one that does plays the
     * game it inherits; a game already set on it stays until it is cleared, and none can be newly set. `$ancestors` are
     * the units above this one, in any order.
     *
     * @param  iterable<Unit|null>  $ancestors
     */
    public function setsOwnGame(iterable $ancestors): bool
    {
        return self::gameLockOf($ancestors) === null;
    }

    /**
     * The nearest unit among `$ancestors` (nearest first) that has a game of its own, which locks every unit under it to
     * that game; null when none has one.
     *
     * @param  iterable<Unit|null>  $ancestors
     */
    public static function gameLockOf(iterable $ancestors): ?Unit
    {
        foreach ($ancestors as $ancestor) {
            if ($ancestor !== null && $ancestor->game_id !== null) {
                return $ancestor;
            }
        }

        return null;
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Unit::class, 'parent_id');
    }
}
