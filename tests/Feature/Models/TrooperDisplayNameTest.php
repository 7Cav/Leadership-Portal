<?php

use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use Illuminate\Support\Facades\Schema;

// Story 2.10 — 7Cav identifies a member as `RANK Lastname.I`; every screen renders the cached
// trooper through this one accessor so the fallback for a missing forum account is not
// reinvented per screen.

it('renders the short rank and forum username', function () {
    $trooper = new Trooper(['cav_id' => 42, 'rank_short' => 'SGT', 'username' => 'Vasquez.R']);

    expect($trooper->display_name)->toBe('SGT Vasquez.R');
});

it('falls back to the cav id when the trooper has no forum username', function () {
    $trooper = new Trooper(['cav_id' => 42, 'rank_short' => 'SGT', 'username' => null]);

    expect($trooper->display_name)->toBe('SGT #42')
        ->and((new Trooper(['cav_id' => 42, 'rank_short' => 'SGT', 'username' => '']))->display_name)->toBe('SGT #42');
});

it('drops the rank rather than rendering a leading space when the short rank is missing', function () {
    expect((new Trooper(['cav_id' => 42, 'rank_short' => null, 'username' => 'Vasquez.R']))->display_name)->toBe('Vasquez.R')
        ->and((new Trooper(['cav_id' => 42, 'rank_short' => null, 'username' => null]))->display_name)->toBe('#42');
});

it('has an index on forum_user_id so a portal user can be matched to their trooper', function () {
    $indexed = collect(Schema::getIndexes('troopers'))
        ->contains(fn (array $index) => $index['columns'] === ['forum_user_id']);

    expect($indexed)->toBeTrue()
        ->and(Schema::hasColumns('troopers', ['username', 'forum_user_id', 'rank_short']))->toBeTrue()
        ->and(Schema::hasColumn('troopers', 'real_name'))->toBeFalse();
});

it('reads an assistant section leader as the ASL even when they are the one holding the section\'s command billet', function () {
    $section = new Unit(['type' => UnitType::Section, 'name' => '1st Section', 'callsign' => '1/1/A/1-7']);
    $asl = Trooper::factory()->create(['billet' => 'Assistant Section Leader 1/1/A/1-7']);
    $sl = Trooper::factory()->create(['billet' => 'Section Leader 1/1/A/1-7']);
    $trooper = Trooper::factory()->create(['billet' => 'Rifleman']);

    // The assistant is the section's named commander only while the Section Leader billet is vacant.
    expect($asl->roleUnder($section, $asl))->toBe('ASL')
        ->and($sl->roleUnder($section, $sl))->toBe('SL')
        ->and($asl->roleUnder($section, $sl))->toBe('ASL')
        ->and($trooper->roleUnder($section, $sl))->toBeNull()
        ->and($trooper->roleUnder($section, null))->toBeNull();
});

it('reads an assistant section leader as the ASL only of the section their billet names', function () {
    $section = new Unit(['type' => UnitType::Section, 'name' => '1st Section', 'callsign' => '1/2/B/2-7']);
    $elsewhere = Trooper::factory()->create(['billet' => 'Assistant Section Leader 2/3/A/2-7']);
    $here = Trooper::factory()->create(['billet' => 'Assistant Section Leader 1/2/B/2-7 (Acting)']);
    $unnamed = Trooper::factory()->create(['billet' => 'Assistant Section Leader']);

    expect($elsewhere->roleUnder($section, null))->toBeNull()
        ->and($here->roleUnder($section, null))->toBe('ASL')
        // A billet that names no unit is all there is to go on, so it still counts.
        ->and($unnamed->roleUnder($section, null))->toBe('ASL')
        // A section with no callsign cannot be told apart from another, so the title alone counts.
        ->and($elsewhere->roleUnder(new Unit(['type' => UnitType::Section, 'name' => 'Loose']), null))->toBe('ASL');
});
