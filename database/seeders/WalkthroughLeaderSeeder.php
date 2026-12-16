<?php

namespace Database\Seeders;

use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Database\Seeders\Concerns\RefusesOutsideDevEnvironments;
use Illuminate\Database\Seeder;

/**
 * The leader the video walkthrough is filmed as (#890, tests/walkthrough): SGT Narrator.S, who leads a section of their
 * own, so the hands-on tutorial places them as a section leader on its made-up practice section. The name is made up
 * and plainly so, like the tutorial's own. Refuses to run outside local, testing and e2e: the leader holds real scope by
 * billet.
 */
class WalkthroughLeaderSeeder extends Seeder
{
    use RefusesOutsideDevEnvironments;

    public const LEADER = 'Narrator.S';

    public function run(): void
    {
        $this->refuseOutsideDevEnvironments();

        if (User::query()->where('username', self::LEADER)->exists()) {
            return;
        }

        $section = app(UnitRepository::class)->create(UnitType::Section, 'Walkthrough Section', 'W/1', null);
        User::factory()
            ->commanding($section, ['username' => self::LEADER, 'rank' => 'Sergeant', 'rank_short' => 'SGT'])
            ->create(['username' => self::LEADER]);
    }
}
