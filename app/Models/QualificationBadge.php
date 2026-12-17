<?php

namespace App\Models;

/**
 * A skill badge a roll call can show beside a trooper (`{{qualification}}`), by the award's name on the milpac. Which
 * badges count for a trooper follows their MOS (the S1 approved MOS list on the 7Cav wiki): an aviation MOS shows wings,
 * an armor or cavalry MOS the Cavalry Spurs, a medic the medical badges. Each ladder lists the badges from the highest
 * down, since a higher badge replaces the one below it on the uniform (S1 Uniforms SOP), and the roll call shows the
 * highest one held. The award names are the ones on the wiki's Awards and Decorations page and the milpac.
 *
 * Each case is the award's name on the milpac. Some badges go by another name on the wiki (the Senior and Master
 * Aviator Badge, the Combat Medical Badge): those names are accepted too ({@see names()}), so the badge is found
 * whichever one an award carries.
 *
 * A badge missing here is shown for nobody, so adding one is adding a case and putting it in a ladder.
 */
enum QualificationBadge: string
{
    case MasterAviator = 'Master Army Aviator Badge';
    case SeniorAviator = 'Senior Army Aviator Badge';
    case ArmyAviator = 'Army Aviator Badge';
    case MasterAircrew = 'Master Aircrew Badge';
    case SeniorAircrew = 'Senior Aircrew Badge';
    case Aircrew = 'Aircrew Badge';
    case CavalrySpurs = 'Cavalry Spurs';
    case CombatMedical = 'Combat Field Medical Badge';
    case ExpertFieldMedical = 'Expert Field Medical Badge';

    /** Other names a badge goes by, as the wiki and the S1 Uniforms SOP write them. */
    private const OTHER_NAMES = [
        'Master Army Aviator Badge' => ['Master Aviator Badge'],
        'Senior Army Aviator Badge' => ['Senior Aviator Badge'],
        'Combat Field Medical Badge' => ['Combat Medical Badge'],
    ];

    /** The aviation MOS codes: aviation officer, rotary and fixed wing aviators, jet pilots and the enlisted rotary crew. */
    private const AVIATION = ['15A', '153A', '155A', '155F', '15T'];

    /** The armor and cavalry MOS codes: armor officer, Bradley crew, cavalry scout and tank crew. */
    private const ARMOR = ['19A', '19C', '19D', '19K'];

    /** The medical MOS codes: medical officer and combat medic. */
    private const MEDICAL = ['67A', '68W'];

    /** Whether the badge is a set of wings: an Aviator or Aircrew badge, which an aviator callsign asks for (17DEC26). */
    public function isWings(): bool
    {
        return in_array($this, [self::MasterAviator, self::SeniorAviator, self::ArmyAviator, self::MasterAircrew, self::SeniorAircrew, self::Aircrew], true);
    }

    /**
     * The badges that count for a trooper with this MOS, highest first. Empty for an MOS with no badge, or none.
     *
     * @return list<self>
     */
    public static function ladderFor(?string $mos): array
    {
        $mos = strtoupper(trim((string) $mos));

        return match (true) {
            in_array($mos, self::AVIATION, true) => [
                self::MasterAviator, self::SeniorAviator, self::ArmyAviator,
                self::MasterAircrew, self::SeniorAircrew, self::Aircrew,
            ],
            in_array($mos, self::ARMOR, true) => [self::CavalrySpurs],
            in_array($mos, self::MEDICAL, true) => [self::CombatMedical, self::ExpertFieldMedical],
            default => [],
        };
    }

    /**
     * Every award name that stands for this badge: its milpac name first, then the other names it goes by.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return [$this->value, ...self::OTHER_NAMES[$this->value] ?? []];
    }

    /**
     * Every award name the sync keeps, for all badges.
     *
     * @return list<string>
     */
    public static function allNames(): array
    {
        return array_merge(...array_map(fn (self $badge) => $badge->names(), self::cases()));
    }

    /**
     * The badge an award name on the milpac stands for, ignoring case and spacing; null for any other award.
     */
    public static function fromAwardName(string $name): ?self
    {
        $wanted = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));

        foreach (self::cases() as $badge) {
            foreach ($badge->names() as $known) {
                if (mb_strtolower($known) === $wanted) {
                    return $badge;
                }
            }
        }

        return null;
    }
}
