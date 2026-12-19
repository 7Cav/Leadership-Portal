<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\TrooperFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The cached Cav roster (AD-5, AD-22): `Sync\SyncRosterHandler` is this table's sole writer of the
 * synced columns, upserting keyed by `cav_id` — the stable internal `id` PK is what `attendance` and
 * `weekly_reports` key off, and is never reissued by a resync.
 *
 * `primary_section_id` and `placement_source` are deliberately outside the synced columns: they are
 * populated by 2.5's mapping and 2.7's audited manual placement (the one audited exception to the
 * sync being the sole writer, touching only these two columns), so both are excluded from
 * `#[Fillable]` here to keep a future non-sync writer from being tempted to mass-assign them
 * alongside the synced fields. `placement_source` says which of the two set the section.
 *
 * Since 2026-10-24 `primary_section_id` holds the trooper's primary **unit**, not only a section: a section for the line,
 * the HQ node itself for platoon, company, battalion and regimental staff, or a group (a staff department, ELOA,
 * Reservists, New Recruits). The column keeps its name; anything that needs a section asks for a `section` type (see
 * {@see assignedWithin()}). `last_line_unit_id` is the ELOA "was": the line unit the sync moved them out of into ELOA,
 * written and cleared by the same placement step.
 *
 * `cav_position_id` *is* synced: the trooper's primary Cav billet, overwritten on every run, so
 * the roster-derived command scope (1.16, `unit_command_mappings`) follows a billet change.
 *
 * `username`, `forum_user_id` and `rank_short` are synced too (2.10): the forum identity 7Cav
 * names a member by. Render a trooper through `display_name`, never by hand. So is `rank_image_url`,
 * the rank insignia the rollcall template prints (3.10), only ever an https URL on 7cav.us.
 *
 * `secondary_billets` is synced too (18DEC26): the titles of the trooper's secondary billets, a list, read by the
 * sign-in rule alongside `billet` ({@see billets()}). Nothing places or commands by a secondary billet.
 *
 * `departed_at` is when the sync saw them leave every serving roster, cleared when they come back (2026-10-29): a
 * past week's rollcall keeps a trooper who left after it opened. Null for one who left before it was recorded.
 * `returned_at` is when the sync last saw a departed trooper come back to a serving roster (06DEC26), so the ICS page
 * knows a re-enlistment. Null for one who never left, or came back before it was recorded.
 */
#[Fillable(['cav_id', 'username', 'forum_user_id', 'discord_id', 'rank', 'rank_short', 'rank_image_url', 'billet', 'secondary_billets', 'mos', 'tis', 'tig', 'status', 'cav_position_id'])]
class Trooper extends Model
{
    /** Where Cav's milpac pages live; {@see milpacUrlFor()} adds the milpac id (`cav_id`) and the closing slash. */
    private const MILPAC_PROFILE_BASE = 'https://7cav.us/rosters/profile/';

    /**
     * The tutorial's practice troopers have made-up milpac ids in this range (`App\Tutorial\PracticeWorld`); no real
     * milpac id comes near it.
     */
    public const PRACTICE_CAV_IDS = [91_000_000, 91_999_999];

    /** A practice trooper's "View on 7cav.us" opens a maintainer's real milpac (Laui.M, Grayson.J), never a made-up id. */
    public const MAINTAINER_MILPACS = ['Laui.M' => 3099, 'Grayson.J' => 4374];

    /** @use HasFactory<TrooperFactory> */
    use HasFactory;

    /**
     * This trooper's page on 7cav.us. A practice trooper links to a maintainer's: their own for Laui.M and Grayson.J,
     * the two in turn for everyone else.
     */
    public function milpacUrl(): string
    {
        $id = (int) $this->cav_id;
        [$from, $to] = self::PRACTICE_CAV_IDS;

        if ($id >= $from && $id <= $to) {
            $id = self::MAINTAINER_MILPACS[$this->username] ?? array_values(self::MAINTAINER_MILPACS)[$id % 2];
        }

        return self::milpacUrlFor($id);
    }

    /**
     * Who the forum PM beside the trooper's name goes to (#1228): their forum username, or null when no forum account is
     * linked (no `forum_user_id`, as for a tutorial practice trooper, whose name is made up) or the username is blank.
     */
    public function pmRecipient(): ?string
    {
        $username = trim((string) $this->username);

        return $this->forum_user_id !== null && $username !== '' ? $username : null;
    }

    /**
     * Every billet title the trooper holds: the primary first, then the secondaries as Cav lists them, blanks and
     * repeats left out.
     *
     * @return list<string>
     */
    public function billets(): array
    {
        $titles = [];
        foreach ([$this->billet, ...((array) ($this->secondary_billets ?? []))] as $title) {
            $title = is_string($title) ? trim($title) : '';
            if ($title !== '' && ! in_array($title, $titles, true)) {
                $titles[] = $title;
            }
        }

        return $titles;
    }

    /**
     * The 7cav.us milpac page for a milpac id (`cav_id`): `https://7cav.us/rosters/profile/3099/`. The one place the
     * address is built; every link the portal hands out comes from here or {@see milpacUrl()}. The old
     * `profile?uniqueid=` form 404s on 7cav.us.
     */
    public static function milpacUrlFor(int $cavId): string
    {
        return self::MILPAC_PROFILE_BASE.$cavId.'/';
    }

    protected function casts(): array
    {
        return [
            'tis' => 'date',
            'tig' => 'date',
            'status' => TrooperStatus::class,
            'departed_at' => 'immutable_datetime',
            'returned_at' => 'immutable_datetime',
            'cav_position_id' => 'integer',
            'secondary_billets' => 'array',
            'forum_user_id' => 'integer',
            'placement_source' => PlacementSource::class,
        ];
    }

    /**
     * How 7Cav names a member, `SGT Vasquez.R` — or `SGT #1234` (the `cav_id`) for a trooper with
     * no forum account linked. A missing short rank is dropped rather than left as a leading space.
     *
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn (): string => implode(' ', array_filter(
            [$this->rank_short, filled($this->username) ? $this->username : "#{$this->cav_id}"],
            fn (?string $part) => filled($part),
        )));
    }

    /**
     * The trooper's role in `$section`, for the rollcall and its fireteams: `ASL` when their billet title says
     * assistant section leader of that section (all Cav tells us about the second-in-command), `SL` when they hold the
     * section's command billet (1.16's mapping, passed in as `$sectionLeader`), otherwise null. The assistant's billet
     * maps to the section too, so the title is read first: an assistant named while the Section Leader billet is vacant
     * is still the ASL. A billet that names another unit ("Assistant Section Leader 2/3/A/2-7" on 1/2/B/2-7's roll call,
     * for a trooper listed there for a week before they moved) is not this section's ASL; one that names no unit, or a
     * section with no callsign, is read by the title alone. The billet is the trooper's current one: Cav keeps no history.
     * The roster and the readiness matrix tag every echelon's command team instead (`Milpac\BilletTags`, #443), which
     * reads the same SL and ASL for a section.
     */
    public function roleUnder(Unit $section, ?self $sectionLeader): ?string
    {
        if ($this->billet !== null && preg_match('/\bassistant section leader\b/i', $this->billet) && $this->billetNames($section)) {
            return 'ASL';
        }

        return $sectionLeader !== null && $sectionLeader->id === $this->id ? 'SL' : null;
    }

    /** Whether the billet names `$unit` by its callsign, or names no unit at all (nor has the unit a callsign). */
    private function billetNames(Unit $unit): bool
    {
        preg_match_all('~(?<![\w/-])(?:[0-9A-Za-z]+/)+[0-9A-Za-z]+(?:-[0-9A-Za-z]+)*~', (string) $this->billet, $paths);

        return $paths[0] === [] || blank($unit->callsign)
            || in_array(mb_strtolower($unit->callsign), array_map('mb_strtolower', $paths[0]), true);
    }

    public function primarySection(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'primary_section_id');
    }

    public function lastLineUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'last_line_unit_id');
    }

    /**
     * Troopers currently assigned within `$unit`'s subtree: the measured population of the KPIs (AD-21). Primary unit
     * is a **section** anywhere under it (the materialized-path prefix, AD-18) and serving by `TrooperStatus::serving()`,
     * so never `Inactive` (gone from every Cav roster, AD-4). An LOA trooper is still assigned. HQ staff placed on a
     * platoon, company, battalion or the regiment, and everyone in a group, are on no rollcall, so they are left out
     * here: a non-leaf's live KPIs stay the sum of its sections' (decided 2026-10-24). {@see placedWithin()} counts
     * them. The cache holds only the current placement, so this is "assigned now", not a history.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function assignedWithin(Builder $query, Unit $unit): void
    {
        $query->whereIn('troopers.status', TrooperStatus::servingValues())
            ->whereIn('troopers.primary_section_id', Unit::query()->active()->select('id')
                ->where('path', 'like', "{$unit->path}%")
                ->where('type', UnitType::Section->value));
    }

    /**
     * Every serving trooper placed anywhere in `$unit`'s subtree, HQ staff and groups included: the headcount the org
     * page and roster show as strength (decided 2026-10-24). Not a KPI population, see {@see assignedWithin()}.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function placedWithin(Builder $query, Unit $unit): void
    {
        $query->whereIn('troopers.status', TrooperStatus::servingValues())
            ->whereIn('troopers.primary_section_id', Unit::query()->active()->select('id')->where('path', 'like', "{$unit->path}%"));
    }

    /**
     * The roster's population (2.8, #1026): every trooper placed anywhere in `$unit`'s subtree who is serving, or who
     * left on or after `$since`, the first week of the history the roster shows, so a departure inside that history
     * still reads "Left the Cav". `markDepartedExcept` keeps a departed trooper's `primary_section_id`, so without the
     * bound every departure would stay on the roster for good. A null `departed_at` (left before it was recorded) is
     * left out: when they left is unknown, so they stay off the roster as they stay off every past rollcall
     * (`TrooperPlacementRepository::sectionsByWeekWithin()`).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function onRosterWithin(Builder $query, Unit $unit, CarbonInterface $since): void
    {
        $query->where(fn (Builder $q) => $q->whereIn('troopers.status', TrooperStatus::servingValues())
            ->orWhere('troopers.departed_at', '>=', $since))
            ->whereIn('troopers.primary_section_id', Unit::query()->active()->select('id')->where('path', 'like', "{$unit->path}%"));
    }
}
