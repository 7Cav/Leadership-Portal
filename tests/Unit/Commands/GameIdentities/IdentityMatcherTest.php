<?php

use App\Commands\GameIdentities\AutoLink\IdentityMatcher;
use App\Commands\GameIdentities\AutoLink\Sighting;
use Carbon\CarbonImmutable;

/** A sighting in session `$session`, `$daysAgo` days back. */
function autoLinkSighting(string $session, int $daysAgo, string $name, string $id, bool $gameId = true): Sighting
{
    return new Sighting($session, CarbonImmutable::parse('2026-12-13 20:00')->subDays($daysAgo), $name, $id, $gameId);
}

/** Run the matcher for candidates (id => username) against every serving username. */
function autoLinkMatch(array $candidates, array $sightings, array $serving = [], array $owned = [], array $dismissed = [], array $rejected = []): array
{
    $outcome = (new IdentityMatcher)->match($candidates, $serving + $candidates, $sightings, $owned, $dismissed, $rejected);

    return [$outcome->links, $outcome->doubtful];
}

it('links a trooper whose name and one ID are in two of their last five sessions', function () {
    [$links, $doubtful] = autoLinkMatch([7 => 'Gryspeert.J'], [
        autoLinkSighting('p1', 1, '[7Cav] SGT Gryspeert.J', '76561198000000001'),
        autoLinkSighting('p2', 8, 'Gryspeert.J [7Cav]', '76561198000000001'),
    ]);

    expect($links)->toBe([7 => ['platformId' => '76561198000000001', 'sessions' => 2]])
        ->and($doubtful)->toBe([]);
});

it('does not link on one session', function () {
    [$links, $doubtful] = autoLinkMatch([7 => 'Gryspeert.J'], [autoLinkSighting('p1', 1, '[7Cav] Gryspeert.J', 'abc')]);

    expect($links)->toBe([])->and($doubtful[7])->toContain('1 of');
});

it('ignores case, clan tags and the separator between surname and initial', function (string $name) {
    [$links] = autoLinkMatch([7 => 'Gryspeert.J'], [autoLinkSighting('p1', 1, $name, 'abc'), autoLinkSighting('p2', 2, $name, 'abc')]);

    expect($links)->toHaveKey(7);
})->with(['[7CAV] gryspeert.j', '7Cav|Gryspeert_J', 'PVT Gryspeert J', '=7Cav= GRYSPEERTJ']);

it('needs the whole username, not a longer name that starts with it', function (string $name) {
    [$links, $doubtful] = autoLinkMatch([7 => 'Gryspeert.J'], [autoLinkSighting('p1', 1, $name, 'abc'), autoLinkSighting('p2', 2, $name, 'abc')]);

    expect($links)->toBe([])->and($doubtful)->toBe([]);
})->with(['[7Cav] Gryspeert.Ja', '[7Cav] XGryspeert.J', '[7Cav] Gryspeert']);

it('counts only the five most recent sessions the name was seen in', function () {
    $sightings = [autoLinkSighting('old1', 40, 'Smith.J', 'abc'), autoLinkSighting('old2', 41, 'Smith.J', 'abc')];
    foreach (range(1, 5) as $n) {
        $sightings[] = autoLinkSighting("new{$n}", $n, 'Smith.J', $n === 1 ? 'abc' : 'xyz');
    }

    [$links, $doubtful] = autoLinkMatch([7 => 'Smith.J'], $sightings);

    // abc and xyz both sit in the last five: two IDs under one name is never a sure match.
    expect($links)->toBe([])->and($doubtful[7])->toContain('2 IDs');
});

it('links when the older sessions are the only other evidence and the recent five agree', function () {
    $sightings = [autoLinkSighting('old', 40, 'Smith.J', 'other')];
    foreach (range(1, 5) as $n) {
        $sightings[] = autoLinkSighting("new{$n}", $n, 'Smith.J', 'abc');
    }

    [$links] = autoLinkMatch([7 => 'Smith.J'], $sightings);

    expect($links[7])->toBe(['platformId' => 'abc', 'sessions' => 5]);
});

it('leaves a name two serving troopers fit as doubtful', function () {
    [$links, $doubtful] = autoLinkMatch([7 => 'Smith.J'], [
        autoLinkSighting('p1', 1, 'Smith.J', 'abc'),
        autoLinkSighting('p2', 2, 'Smith.J', 'abc'),
    ], serving: [9 => 'Smith.J']);

    expect($links)->toBe([])->and($doubtful[7])->toContain('another trooper');
});

it('leaves one name with two IDs as doubtful', function () {
    [$links, $doubtful] = autoLinkMatch([7 => 'Smith.J'], [
        autoLinkSighting('p1', 1, 'Smith.J', 'abc'),
        autoLinkSighting('p2', 2, 'Smith.J', 'abc'),
        autoLinkSighting('p3', 3, 'Smith.J', 'def'),
    ]);

    expect($links)->toBe([])->and($doubtful[7])->toContain('2 IDs');
});

it('treats two spellings of one ID as the same ID', function () {
    [$links] = autoLinkMatch([7 => 'Smith.J'], [autoLinkSighting('p1', 1, 'Smith.J', 'ABCdef'), autoLinkSighting('p2', 2, 'Smith.J', 'abcdef')]);

    expect($links[7]['sessions'])->toBe(2);
});

it('never links an ID that is not a game ID', function () {
    [$links, $doubtful] = autoLinkMatch([7 => 'Smith.J'], [
        autoLinkSighting('p1', 1, 'Smith.J', '123', gameId: false),
        autoLinkSighting('p2', 2, 'Smith.J', '123', gameId: false),
    ]);

    expect($links)->toBe([])->and($doubtful[7])->toContain('not a game ID');
});

it('never links an ID another trooper owns, a dismissed ID or a rejected pair', function (array $owned, array $dismissed, array $rejected, string $why) {
    [$links, $doubtful] = autoLinkMatch([7 => 'Smith.J'], [autoLinkSighting('p1', 1, 'Smith.J', 'abc'), autoLinkSighting('p2', 2, 'Smith.J', 'abc')], owned: $owned, dismissed: $dismissed, rejected: $rejected);

    expect($links)->toBe([])->and($doubtful[7])->toContain($why);
})->with([
    'owned' => [['abc'], [], [], 'another trooper has'],
    'dismissed' => [[], ['ABC'], [], 'dismissed'],
    'rejected' => [[], [], ['7|abc'], 'undid'],
]);

it('links neither trooper when two would get the same ID', function () {
    [$links, $doubtful] = autoLinkMatch([7 => 'Smith.J', 8 => 'Jones.K'], [
        autoLinkSighting('p1', 1, 'Smith.J', 'abc'),
        autoLinkSighting('p2', 2, 'Smith.J', 'abc'),
        autoLinkSighting('p3', 3, 'Jones.K', 'abc'),
        autoLinkSighting('p4', 4, 'Jones.K', 'abc'),
    ]);

    expect($links)->toBe([])->and(array_keys($doubtful))->toBe([7, 8]);
});

it('says nothing about a trooper who was never seen', function () {
    [$links, $doubtful] = autoLinkMatch([7 => 'Smith.J'], [autoLinkSighting('p1', 1, 'Jones.K', 'abc')]);

    expect($links)->toBe([])->and($doubtful)->toBe([]);
});

it('marks as unproven only the troopers whose sessions proved too little, which other sessions may settle', function () {
    $outcome = (new IdentityMatcher)->match(
        [7 => 'Gryspeert.J', 8 => 'Ortega.M', 9 => 'Smith.J', 10 => 'Jones.A'],
        [7 => 'Gryspeert.J', 8 => 'Ortega.M', 9 => 'Smith.J', 10 => 'Jones.A'],
        [
            // A service number in both sessions.
            autoLinkSighting('p1', 1, 'Gryspeert.J', '1234567', false),
            autoLinkSighting('p2', 2, 'Gryspeert.J', '1234567', false),
            // One session.
            autoLinkSighting('p1', 1, 'Ortega.M', 'abc'),
            // Two IDs under one name.
            autoLinkSighting('p1', 1, 'Smith.J', 'def'),
            autoLinkSighting('p2', 2, 'Smith.J', 'ghi'),
            // An ID a leader dismissed.
            autoLinkSighting('p1', 1, 'Jones.A', 'jkl'),
            autoLinkSighting('p2', 2, 'Jones.A', 'jkl'),
        ],
        dismissed: ['jkl'],
    );

    expect(array_keys($outcome->doubtful))->toBe([7, 8, 9, 10])
        ->and($outcome->unproven)->toBe([7, 8]);
});
