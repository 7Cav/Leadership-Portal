<?php

namespace App\Models;

/**
 * What a template versions (Story 3.5, AD-17). One table holds every kind, so the weekly report's layout can reuse
 * it later without a new schema. Backed so the stored `template_versions.artifact_type` and this type stay in lockstep;
 * a value neither recognises fails loudly rather than rendering the wrong artifact.
 *
 * The three ICS kinds (B/2-7 feedback, 06DEC26) are the forum message a section sends a trooper who has just arrived:
 * one for a new trooper, one for a trooper who re-enlisted, and one for a trooper who transferred in. Each is kept,
 * versioned, overridden and picked exactly as the roll call's is; only its codes differ (`App\Rollcall\IcsMessage`).
 */
enum ArtifactType: string
{
    /** The BBCode a section leader copies into the weekly rollcall thread. */
    case RollcallBbcode = 'rollcall_bbcode';

    /** The ICS a section sends a trooper new to the Cav. */
    case IcsNewTrooper = 'ics_new_trooper';

    /** The ICS a section sends a trooper who left the Cav and came back. */
    case IcsReenlistment = 'ics_reenlistment';

    /** The ICS a section sends a trooper who moved in from another unit. */
    case IcsTransfer = 'ics_transfer';

    public function label(): string
    {
        return match ($this) {
            self::RollcallBbcode => 'Roll call BBCode',
            self::IcsNewTrooper => 'ICS for a new trooper',
            self::IcsReenlistment => 'ICS for a re-enlistment',
            self::IcsTransfer => 'ICS for an incoming transfer',
        };
    }

    /** The short name a tab or a list shows. */
    public function short(): string
    {
        return match ($this) {
            self::RollcallBbcode => 'Roll call',
            self::IcsNewTrooper => 'New trooper',
            self::IcsReenlistment => 'Re-enlistment',
            self::IcsTransfer => 'Incoming transfer',
        };
    }

    public function isIcs(): bool
    {
        return $this !== self::RollcallBbcode;
    }

    /**
     * The ICS kinds, in the order the pages show them.
     *
     * @return list<self>
     */
    public static function ics(): array
    {
        return [self::IcsNewTrooper, self::IcsReenlistment, self::IcsTransfer];
    }
}
