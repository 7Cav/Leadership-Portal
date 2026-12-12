<?php

namespace App\Rollcall;

use App\Models\FireteamAssignment;
use App\Models\FireteamOrder;
use App\Models\FireteamRole;
use App\Models\FireteamSetting;
use App\Models\Trooper;
use App\Models\Unit;
use App\Repositories\FireteamRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitRepository;
use Illuminate\Support\Collection;

/**
 * What the rollcall needs to list a section leader-first (the owner's order, 2026-10-16): each trooper's role and
 * fireteam, and how the post shows fireteams. The ordering and the fireteam names are worked out once, in the browser
 * (`resources/js/lib/fireteams.js`), for the post and the screen alike.
 *
 * A trooper's role is `sl` or `asl` from the roster ({@see Trooper::roleUnder()}, the same rule as the roster and the
 * readiness matrix), else `ftl` when the section's leaders marked them a fireteam leader, else null. `leadsFireteam`
 * says the trooper leads a fireteam: every FTL, and an SL or ASL marked as one while their company lets the SL and ASL
 * lead a fireteam. When the company turns that off, their rows are kept but read as no fireteam, as is the FTL row of a
 * trooper who has since become the SL or ASL. A member's `fireteamLeaderId` is set only while that leader leads a
 * fireteam and is placed in the section, so a fireteam whose leader left reads as no fireteam. Each fireteam keeps its
 * letter (`fireteam`, 0 = Alpha) on its leader's row, so a new fireteam or a promotion never renames the others.
 *
 * Read-only.
 */
final class SectionFireteams
{
    /**
     * Companies whose fireteams are named with the WW2 phonetic alphabet (Able, Baker, Charlie, Dog...) instead of
     * today's (Alpha, Bravo...), by callsign: B/ACD is Baker Company, a WW2 unit (the owner, 2026-10-15). Kept here
     * only; once `CavDesignation::NAMED_COMPANIES` (#273) is merged this can read that list.
     */
    public const WW2_ALPHABET_COMPANIES = ['B/ACD'];

    /** One fireteam per letter of the alphabet, the same 26 as `resources/js/lib/fireteams.js` `ALPHABETS`. */
    public const MAX_FIRETEAMS = 26;

    public function __construct(
        private readonly UnitRepository $units,
        private readonly UnitCommandMappingRepository $commands,
        private readonly FireteamRepository $fireteams,
    ) {}

    /**
     * Each placed trooper's role, whether they lead a fireteam, the letter of the fireteam they lead (0 = Alpha, null
     * when they lead none) and the leader of the fireteam they are in, keyed by trooper id.
     *
     * @param  Collection<int, Trooper>  $placed  the troopers placed in the section now
     * @return array<int, array{role: ?string, leadsFireteam: bool, fireteam: ?int, fireteamLeaderId: ?int}>
     */
    public function roles(Unit $section, Collection $placed): array
    {
        $assignments = $this->fireteams->assignmentsIn($section->id);
        $roles = $this->leaders($section, $placed, $assignments);
        $letters = $this->resolveLetters($placed, $assignments, $roles)['letters'];

        return $placed->mapWithKeys(function (Trooper $trooper) use ($roles, $assignments, $letters) {
            $row = $assignments->get($trooper->id);
            $own = $roles->get($trooper->id);
            $leaderId = $own['role'] === null && $row?->role === FireteamRole::Member && ($roles->get($row->leader_trooper_id)['leadsFireteam'] ?? false)
                ? $row->leader_trooper_id
                : null;

            return [$trooper->id => [...$own, 'fireteam' => $letters[$trooper->id] ?? null, 'fireteamLeaderId' => $leaderId]];
        })->all();
    }

    /**
     * The letter of each fireteam the section has now, keyed by its leader's trooper id (0 = Alpha), and the leaders
     * whose rows do not keep their letter yet. A leader keeps the letter on their row; when two leaders' rows hold the
     * same letter the older row keeps it. Leaders with no letter of their own (rows from before letters were kept, or
     * the loser of such a clash) take the free letters in the order the post lists leaders: the SL, the ASL, then by
     * rank. Only troopers placed in the section and leading a fireteam count.
     *
     * @param  Collection<int, Trooper>  $placed
     * @return array{letters: array<int, int>, unkept: list<int>}
     */
    public function letters(Unit $section, Collection $placed): array
    {
        $assignments = $this->fireteams->assignmentsIn($section->id);

        return $this->resolveLetters($placed, $assignments, $this->leaders($section, $placed, $assignments));
    }

    /**
     * @param  Collection<int, Trooper>  $placed
     * @param  Collection<int, FireteamAssignment>  $assignments
     * @return Collection<int, array{role: ?string, leadsFireteam: bool}>
     */
    private function leaders(Unit $section, Collection $placed, Collection $assignments): Collection
    {
        $leader = $this->commands->commandersOf([$section->id])->get($section->id);
        $slAslLead = $this->policyFor($section)['slAslLead'];

        return $placed->mapWithKeys(function (Trooper $trooper) use ($section, $leader, $assignments, $slAslLead) {
            $command = $trooper->roleUnder($section, $leader);
            $marked = $assignments->get($trooper->id)?->role === FireteamRole::Leader;

            return [$trooper->id => [
                'role' => $command !== null ? strtolower($command) : ($marked ? 'ftl' : null),
                'leadsFireteam' => $marked && ($command === null || $slAslLead),
            ]];
        });
    }

    /**
     * @param  Collection<int, Trooper>  $placed
     * @param  Collection<int, FireteamAssignment>  $assignments
     * @param  Collection<int, array{role: ?string, leadsFireteam: bool}>  $roles
     * @return array{letters: array<int, int>, unkept: list<int>}
     */
    private function resolveLetters(Collection $placed, Collection $assignments, Collection $roles): array
    {
        $leading = $placed->filter(fn (Trooper $trooper) => $roles->get($trooper->id)['leadsFireteam'] ?? false);
        $letters = [];
        $unlettered = [];

        foreach ($leading->sortBy(fn (Trooper $trooper) => $assignments->get($trooper->id)->id) as $trooper) {
            $team = $assignments->get($trooper->id)->team;

            if ($team !== null && $team < self::MAX_FIRETEAMS && ! in_array($team, $letters, true)) {
                $letters[$trooper->id] = $team;
            } else {
                $unlettered[] = $trooper;
            }
        }

        $group = ['sl' => 0, 'asl' => 1];
        usort($unlettered, fn (Trooper $a, Trooper $b) => ($group[$roles->get($a->id)['role']] ?? 2) <=> ($group[$roles->get($b->id)['role']] ?? 2)
            ?: ResultRows::bySeniority(self::sortRow($a), self::sortRow($b)));

        $free = array_values(array_diff(range(0, self::MAX_FIRETEAMS - 1), $letters));
        $unkept = [];

        foreach ($unlettered as $index => $trooper) {
            if (! isset($free[$index])) {
                break;
            }

            $letters[$trooper->id] = $free[$index];
            $unkept[] = $trooper->id;
        }

        return ['letters' => $letters, 'unkept' => $unkept];
    }

    /** @return array<string, mixed> the fields {@see ResultRows::bySeniority()} sorts by */
    private static function sortRow(Trooper $trooper): array
    {
        return ['id' => $trooper->id, 'cavId' => $trooper->cav_id, 'rankShort' => $trooper->rank_short, 'rank' => $trooper->rank, 'name' => $trooper->username];
    }

    /**
     * How the section's post shows fireteams: the effective `show`, `order` and `slAslLead` (the company's policy, else
     * the section's choice, else the default, {@see FireteamSetting::effective()}), the alphabet its fireteams are named
     * in, the section's own choices, and the company's policy (null without an owning company). `can` says what the
     * viewer may change.
     *
     * @return array<string, mixed>
     */
    public function options(Unit $section, bool $canEdit, bool $canEditPolicy): array
    {
        ['company' => $company, 'own' => $own, 'policy' => $policy] = $this->settings($section);
        $effective = FireteamSetting::effective($policy, $own);

        return [
            'show' => $effective['show'],
            'order' => $effective['order']->value,
            'slAslLead' => $effective['slAslLead'],
            'alphabet' => in_array($company?->callsign, self::WW2_ALPHABET_COMPANIES, true) ? 'ww2' : 'nato',
            'section' => ['show' => $own?->show_fireteams, 'order' => $own?->fireteam_order?->value],
            'company' => $company === null ? null : [
                'id' => $company->id,
                'designation' => $company->callsign ?? $company->name,
                'show' => $policy?->show_fireteams,
                'order' => $policy?->fireteam_order?->value,
                'slAslLead' => $policy?->sl_asl_lead_fireteams ?? false,
            ],
            'can' => ['edit' => $canEdit, 'editPolicy' => $canEditPolicy && $company !== null],
        ];
    }

    /**
     * The company whose policy covers the section, or null.
     */
    public function companyOf(Unit $section): ?Unit
    {
        return $this->units->owningCompany($section);
    }

    /**
     * @return array{show: bool, order: FireteamOrder, slAslLead: bool}
     */
    private function policyFor(Unit $section): array
    {
        ['own' => $own, 'policy' => $policy] = $this->settings($section);

        return FireteamSetting::effective($policy, $own);
    }

    /**
     * @return array{company: ?Unit, own: ?FireteamSetting, policy: ?FireteamSetting}
     */
    private function settings(Unit $section): array
    {
        $company = $this->units->owningCompany($section);

        return [
            'company' => $company,
            'own' => $this->fireteams->settingFor($section->id),
            'policy' => $company === null ? null : $this->fireteams->settingFor($company->id),
        ];
    }
}
