<?php

namespace App\Authorization;

use App\Commands\Demo\DemoMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Whether demo mode is on, and since when ({@see DemoMode} turns it on and off). Read by the shell
 * as well as the commands, so it lives here. Only where the demo tools are (`portal.demo_tools`).
 */
class DemoModeState
{
    public const KEY = 'portal:demo-mode';

    public function isOn(): bool
    {
        return (bool) config('portal.demo_tools') && filled(Cache::get(self::KEY));
    }

    /** When demo mode was last turned on: what a demo wipe may remove was made at or after it. Null while off. */
    public function since(): ?CarbonImmutable
    {
        $value = $this->isOn() ? Cache::get(self::KEY) : null;

        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }
}
