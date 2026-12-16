<?php

namespace App\Milpac;

use App\Models\CommandRole;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitDesignationOrder;
use App\Repositories\UnitLead;
use App\Repositories\UnitLeadRepository;
use App\Repositories\UnitRepository;
use Illuminate\Support\Collection;

/**
 * The order of battle the wiki shows from the portal (#888): a company, platoon or section and every line unit under
 * it, in the order 7Cav reads them, each with its lead (or a vacancy) and its serving troopers by billet, rank and name.
 *
 * Public by design, so it carries only what the 7cav.us milpacs already show anyone: a trooper's billet, rank and
 * username. Nothing the portal works out about a trooper (attendance, leave, flags, game identities, notes) and no
 * internal id goes out, and departed troopers and groups (ELOA, Reservists, New Recruits, staff departments) are left
 * out. Read-only, through Repositories; who may read it is the route's switch, not decided here.
 */
final class WikiOrbat
{
    /** The echelons a wiki page asks for: a company page, or one of its platoons or sections. */
    public const TYPES = [UnitType::Company, UnitType::Platoon, UnitType::Section];

    public function __construct(
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly UnitLeadRepository $leads,
        private readonly BilletTags $tags,
    ) {}

    /**
     * The order of battle under `$root`: `unit` (its designation, name and nickname) and `rows`, one per billet in
     * reading order, each `{element, designation, nickname, depth, billet, rank, rankShort, name, vacant}`. A
     * value that is missing is an empty string, never null, so a wiki extension that reads each key as a column keeps the
     * columns of a row together. A unit with
     * nobody in it and no lead to hold still gets one row, with no billet, so it shows as an element.
     *
     * @return array{unit: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function of(Unit $root): array
    {
        $tree = $this->units->tree();
        $units = UnitDesignationOrder::sort(
            $tree->filter(fn (Unit $u) => $u->isLine() && str_starts_with((string) $u->path, (string) $root->path))->values(),
            $tree,
        );
        $ids = $units->pluck('id')->all();
        $placed = $this->troopers->servingPlacedIn($ids)->groupBy('primary_section_id');
        $leads = $this->leads->leadsOf($ids);
        $leadable = $this->leads->leadableUnitIds()->flip();
        $tags = $this->tags->of($placed->flatten(1));
        $rootDepth = substr_count((string) $root->path, '/');

        $rows = [];
        foreach ($units as $unit) {
            $element = [
                'element' => $unit->name,
                'designation' => (string) $unit->callsign,
                'nickname' => filled($unit->label) ? $unit->label : '',
                'depth' => substr_count((string) $unit->path, '/') - $rootDepth,
            ];
            $lead = $leads->get($unit->id);
            /** @var Collection<int, Trooper> $members */
            $members = $placed->get($unit->id, collect())->reject(fn (Trooper $t) => $t->id === $lead?->trooper->id);
            $own = [];

            if ($lead !== null) {
                $own[] = [...$element, ...$this->person($lead->trooper, $lead->source === UnitLead::ACTING ? 'Acting '.self::leadTitle($unit) : null), 'vacant' => false];
            } elseif ($leadable->has($unit->id)) {
                $own[] = [...$element, 'billet' => self::leadTitle($unit), 'rank' => '', 'rankShort' => '', 'name' => '', 'vacant' => true];
            }

            $order = array_flip(array_map(fn (CommandRole $role) => $role->value, CommandRole::cases()));
            $sorted = $members->sort(fn (Trooper $a, Trooper $b) => [$order[$tags->get($a->id)] ?? 99, strtolower((string) $a->username), $a->id]
                <=> [$order[$tags->get($b->id)] ?? 99, strtolower((string) $b->username), $b->id]);
            foreach ($sorted as $trooper) {
                $own[] = [...$element, ...$this->person($trooper), 'vacant' => false];
            }

            $rows = [...$rows, ...($own === [] ? [[...$element, 'billet' => '', 'rank' => '', 'rankShort' => '', 'name' => '', 'vacant' => false]] : $own)];
        }

        return [
            'unit' => ['designation' => (string) $root->callsign, 'name' => $root->name, 'nickname' => filled($root->label) ? $root->label : ''],
            'rows' => $rows,
        ];
    }

    /** What a unit's leader is called, without the designation: `Section Leader`. */
    public static function leadTitle(Unit $unit): string
    {
        return trim(str_replace((string) ($unit->callsign ?? $unit->name), '', $unit->billet()));
    }

    /** @return array{billet: string, rank: string, rankShort: string, name: string} */
    private function person(Trooper $trooper, ?string $billet = null): array
    {
        return [
            'billet' => $billet ?? (string) $trooper->billet,
            'rank' => (string) $trooper->rank,
            'rankShort' => (string) $trooper->rank_short,
            // The forum username 7Cav names a member by, as the milpac roster lists them. None without a forum account.
            'name' => (string) $trooper->username,
        ];
    }
}
