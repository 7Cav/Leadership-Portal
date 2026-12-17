<?php

namespace App\Milpac;

use App\Models\CommandRole;
use App\Models\Trooper;
use App\Models\Unit;

/**
 * One slot of an HQ ({@see HqFromAbove}): the trooper, the billet they fill here and the unit whose HQ they really
 * sit in. For a slot filled from above, `$from` is the HQ the trooper came from ("Acting CO, via DEVCOM HQ").
 */
final readonly class HqSlot
{
    public function __construct(
        public Trooper $trooper,
        public CommandRole $role,
        public Unit $from,
    ) {}

    /** The tag the roster lists them under: "Acting CO". */
    public function tag(): string
    {
        return "Acting {$this->role->value}";
    }

    /** Where they come from, as the roster and Org structure name it: "DEVCOM HQ". */
    public function via(): string
    {
        // The regiment's callsign is stored 7CAV and shown 7Cav.
        $name = $this->from->callsign === '7CAV' ? '7Cav' : ($this->from->callsign ?? $this->from->name);

        return "{$name} HQ";
    }
}
