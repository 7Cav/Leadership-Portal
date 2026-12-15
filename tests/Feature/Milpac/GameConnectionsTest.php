<?php

use App\Milpac\GameConnections;
use App\Models\PracticeCapturePlayer;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;

/**
 * #175 — a trooper's game connections panel: every kept game, the ID they are linked by, the last week seen.
 */
it('lists every game with the linked ID and the last week a capture saw them', function () {
    $trooper = Trooper::factory()->create();
    TrooperGameIdentity::factory()->create(['trooper_id' => $trooper->id, 'platform_id' => '76561198000000001']);

    foreach (['2026-10-03', '2026-10-17'] as $week) {
        $practice = SectionPractice::factory()->create(['week_start' => "{$week} 00:00:00"]);
        PracticeCapturePlayer::query()->create([
            'section_practice_id' => $practice->id, 'game_id' => game('hll')->id,
            'player_name' => 'Somebody', 'platform_id' => '76561198000000001', 'trooper_id' => $trooper->id,
        ]);
    }

    $panel = app(GameConnections::class)->for($trooper, true);
    $hll = collect($panel['games'])->firstWhere('slug', 'hll');
    $arma = collect($panel['games'])->firstWhere('slug', 'arma');

    expect($panel['canEdit'])->toBeTrue()
        ->and($hll['linked']['platformId'])->toBe('76561198000000001')
        ->and($hll['lastSeenWeek'])->toBe('2026-10-17')
        ->and($hll['editable'])->toBeTrue()
        ->and($arma['linked'])->toBeNull()
        ->and($arma['lastSeenWeek'])->toBeNull();
});

it('offers no change out of scope', function () {
    $panel = app(GameConnections::class)->for(Trooper::factory()->create(), false);

    expect(collect($panel['games'])->pluck('editable')->unique()->all())->toBe([false]);
});
