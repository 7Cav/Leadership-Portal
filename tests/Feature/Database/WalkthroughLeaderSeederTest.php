<?php

use App\Authorization\ScopeResolver;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Tutorial\TutorialPersonaResolver;
use Database\Seeders\WalkthroughLeaderSeeder;

// The video walkthrough (tests/walkthrough) is filmed as this leader, inside the hands-on tutorial.

it('seeds a sergeant who leads a section of their own, so the tutorial places them as its section leader', function () {
    app(WalkthroughLeaderSeeder::class)->run();

    $leader = User::query()->where('username', WalkthroughLeaderSeeder::LEADER)->sole();
    $section = Unit::query()->where('callsign', 'W/1')->sole();
    $trooper = Trooper::query()->where('cav_id', $leader->cav_id)->sole();
    $persona = app(TutorialPersonaResolver::class)->for($leader);

    expect(app(ScopeResolver::class)->writeScope($leader)->values()->all())->toBe([$section->id])
        ->and($trooper->rank_short)->toBe('SGT')
        ->and($persona->rankShort)->toBe('SGT')
        ->and($persona->leads)->toBe(UnitType::Section);
});

it('seeds the leader once, however often it runs', function () {
    app(WalkthroughLeaderSeeder::class)->run();
    app(WalkthroughLeaderSeeder::class)->run();

    expect(User::query()->where('username', WalkthroughLeaderSeeder::LEADER)->count())->toBe(1)
        ->and(Unit::query()->where('callsign', 'W/1')->count())->toBe(1);
});
