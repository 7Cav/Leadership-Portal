<?php

namespace App\Commands\Demo;

use App\Authorization\DemoModeState;
use App\Commands\Capture\CaptureSectionPracticeHandler;
use App\Integration\Crcon\Data\CrconPlayer;
use Illuminate\Support\Facades\Cache;

/**
 * The made-up server read demo mode hands the capture for one practice ({@see FakeServerPresenceHandler}): while it is
 * set, {@see CaptureSectionPracticeHandler} reads these players instead of the game server. Only
 * while demo mode is on; a run takes it, so it is read once.
 */
class DemoPresence
{
    public function __construct(private readonly DemoModeState $demoMode) {}

    /** @param  list<CrconPlayer>  $players */
    public function put(int $practiceId, array $players): void
    {
        Cache::put($this->key($practiceId), array_map(fn (CrconPlayer $p) => [$p->playerName, $p->platformId, $p->minutes], $players), now()->addHour());
    }

    /** @return list<CrconPlayer>|null */
    public function take(int $practiceId): ?array
    {
        if (! $this->demoMode->isOn()) {
            return null;
        }

        $rows = Cache::pull($this->key($practiceId));

        return is_array($rows) ? array_map(fn (array $row) => new CrconPlayer($row[0], $row[1], minutes: $row[2]), $rows) : null;
    }

    private function key(int $practiceId): string
    {
        return "demo-presence:{$practiceId}";
    }
}
