<?php

namespace App\Milpac;

use App\Models\CommandRole;
use App\Models\Trooper;
use App\Models\Unit;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitLead;
use App\Repositories\UnitLeadRepository;
use Illuminate\Support\Collection;

/**
 * Who fills an empty HQ from the HQ above it, for display only (17DEC26). A unit with a lead billet (a section,
 * platoon, company, battalion or the regiment) whose HQ has nobody in it, no lead ({@see UnitLeadRepository}) and no
 * serving holder of its command team, is run by the HQ above: that HQ's
 * team fills its slots in chain-of-command order. The first of them is its acting lead, the second its acting second in
 * command, and so on ({@see CommandRole::teamOf()}): DEVCOM's 1IC is an empty company's Acting CO and the 2IC its Acting
 * XO; a company's CO and XO are an empty platoon's Acting PL and Acting PSG. An HQ that is empty too passes on what it
 * was filled with, so each slot names the HQ the trooper really sits in. An Admin-assigned acting lead counts as
 * someone in the HQ, unless they are one of the HQ above's team (18DEC26): then they keep the lead slot and the rest of
 * that team fills the other slots. A group has no command team, so it is never
 * filled and fills nothing.
 *
 * It grants nothing: whoever leads the HQ above already has the unit in scope. Nothing is stored, so it ends on its own
 * once anyone fills the unit's own HQ. The order is fixed (seniority, then trooper id), so the same people always land
 * in the same slots.
 */
final class HqFromAbove
{
    public function __construct(
        private readonly UnitLeadRepository $leads,
        private readonly UnitCommandMappingRepository $commands,
    ) {}

    /**
     * The filled slots of each empty HQ among `$units`, keyed by unit id, lead first. Units that are not empty, or
     * that nothing above can fill, are left out. The units above them are read as needed, in a fixed number of queries.
     *
     * @param  Collection<int, Unit>  $units
     * @return Collection<int, list<HqSlot>>
     */
    public function of(Collection $units): Collection
    {
        if ($units->isEmpty()) {
            return collect();
        }

        $byId = $units->keyBy('id');
        $above = $units
            ->flatMap(fn (Unit $unit) => self::ancestorIds($unit))
            ->unique()
            ->reject(fn (int $id) => $byId->has($id))
            ->values();
        if ($above->isNotEmpty()) {
            foreach (Unit::query()->whereIn('id', $above->all())->get() as $unit) {
                $byId->put($unit->id, $unit);
            }
        }

        $ids = $byId->keys()->map(fn ($id) => (int) $id)->all();
        $leads = $this->leads->leadsOf($ids);
        $teams = $this->commands->teamsOf($ids);

        /** @var array<int, list<HqSlot>> $effective what each unit's HQ holds, its own team or what it was filled with */
        $effective = [];
        $filled = collect();

        // Top-down, so a unit's parent is always worked out first.
        $ordered = $byId->sortBy(fn (Unit $unit) => count(self::ancestorIds($unit)));
        foreach ($ordered as $unit) {
            $roles = CommandRole::teamOf($unit->type);
            if ($roles === []) {
                $effective[$unit->id] = [];

                continue;
            }

            $lead = $leads->get($unit->id);
            $team = $teams->get($unit->id, collect());
            $parent = $unit->parent_id === null ? [] : ($effective[(int) $unit->parent_id] ?? []);
            // An Admin's acting lead who sits in the HQ above (DEVCOM's 1IC made Delta Company's acting CO) is that HQ
            // running the unit: they keep the lead slot and the rest of that HQ fills the others, in order.
            $actingFromAbove = $lead?->source === UnitLead::ACTING && $team->isEmpty()
                ? collect($parent)->first(fn (HqSlot $slot) => $slot->trooper->id === $lead->trooper->id)
                : null;

            if ($actingFromAbove === null) {
                $own = self::ownTeam($unit, $lead?->trooper, $team);
                if ($own !== []) {
                    $effective[$unit->id] = $own;

                    continue;
                }
            }

            $order = $actingFromAbove === null ? $parent : [
                $actingFromAbove,
                ...array_values(array_filter($parent, fn (HqSlot $slot) => $slot !== $actingFromAbove)),
            ];
            $slots = [];
            foreach (array_slice($order, 0, count($roles)) as $i => $slot) {
                $slots[] = new HqSlot($slot->trooper, $roles[$i], $slot->from);
            }

            $effective[$unit->id] = $slots;
            if ($slots !== [] && $units->contains('id', $unit->id)) {
                $filled->put($unit->id, $slots);
            }
        }

        return $filled;
    }

    /**
     * The unit's own HQ in chain-of-command order: its lead first (a billet holder, portfolio officer or acting lead),
     * then the rest of its serving command team by seniority and trooper id. Empty when nobody is in it.
     *
     * @param  Collection<int, Trooper>  $team
     * @return list<HqSlot>
     */
    private static function ownTeam(Unit $unit, ?Trooper $lead, Collection $team): array
    {
        $leadRole = CommandRole::leadOf($unit->type);
        $slots = $lead === null || $leadRole === null ? [] : [new HqSlot($lead, $leadRole, $unit)];

        $rest = $team
            ->reject(fn (Trooper $trooper) => $trooper->id === $lead?->id)
            ->map(fn (Trooper $trooper) => [$trooper, CommandRole::fromBillet($trooper->billet, $unit->type)])
            ->filter(fn (array $pair) => $pair[1] !== null)
            ->sortBy(fn (array $pair) => [$pair[1]->seniority(), $pair[0]->id])
            ->map(fn (array $pair) => new HqSlot($pair[0], $pair[1], $unit))
            ->values()
            ->all();

        return [...$slots, ...$rest];
    }

    /**
     * The ids of every unit above `$unit`, read from its materialized path (AD-18), top first.
     *
     * @return list<int>
     */
    private static function ancestorIds(Unit $unit): array
    {
        $ids = array_map('intval', array_filter(explode('/', (string) $unit->path), fn (string $part) => $part !== ''));

        return array_values(array_filter($ids, fn (int $id) => $id !== $unit->id));
    }
}
