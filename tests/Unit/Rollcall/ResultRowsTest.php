<?php

use App\Rollcall\ResultRows;

function trooper(array $over = []): array
{
    return [
        'id' => 1, 'cavId' => 100, 'rank' => 'Sergeant', 'rankShort' => 'SGT', 'name' => 'Vasquez.R', 'displayName' => 'SGT Vasquez.R',
        'rollcall' => 'unsigned', 'status' => null, 'source' => null, 'role' => null, 'excused' => null, 'locked' => false,
        ...$over,
    ];
}

/** @return list<array{rc: string, sp: string}> */
function marksOf(array $troopers): array
{
    return array_map(fn (array $trooper) => ResultRows::marks($trooper), $troopers);
}

it('words each mark as the image draws it', function () {
    $marks = marksOf([
        trooper(['rollcall' => 'will_attend', 'status' => 'present']),
        trooper(['rollcall' => 'cannot_attend', 'status' => 'missed']),
        trooper(['rollcall' => 'makeup_requested', 'status' => 'makeup']),
        trooper(['rollcall' => 'excused', 'status' => 'excused']),
        trooper(),
    ]);

    expect(array_column($marks, 'rc'))->toBe(['Yes', 'No', 'MU-REQ', 'EX', '-'])
        ->and(array_column($marks, 'sp'))->toBe(['Yes', 'No', 'MU', 'EX', '-']);
});

it('shows a trooper on leave as LOA for practice, and for the roll call unless they signed anyway', function () {
    expect(marksOf([
        trooper(['locked' => true]),
        trooper(['locked' => true, 'rollcall' => 'cannot_attend']),
    ]))->toBe([['rc' => 'LOA', 'sp' => 'LOA'], ['rc' => 'No', 'sp' => 'LOA']]);
});

it('counts the automatic excused only where nobody recorded a mark', function () {
    $marks = marksOf([
        trooper(['excused' => 'recruit']),
        trooper(['excused' => 'recruit', 'rollcall' => 'will_attend', 'status' => 'present', 'source' => 'manual']),
        trooper(['excused' => 'transfer', 'status' => 'missed', 'source' => 'auto']),
        trooper(['excused' => 'transfer', 'status' => 'present', 'source' => 'auto']),
    ]);

    expect(array_column($marks, 'rc'))->toBe(['EX', 'Yes', 'EX', 'EX'])
        ->and(array_column($marks, 'sp'))->toBe(['EX', 'Yes', 'EX', 'Yes']);
});

it('orders by seniority: rank, then last name and initial, then id, an unknown rank and a missing name last', function () {
    $troopers = [
        trooper(['id' => 6, 'rankShort' => 'SGT', 'name' => 'Lee.B']),
        trooper(['id' => 5, 'rankShort' => 'SGT', 'name' => 'Lee.A']),
        trooper(['id' => 4, 'rankShort' => 'SGT', 'name' => 'Lee.A']),
        trooper(['id' => 3, 'rankShort' => 'SGT', 'name' => null, 'cavId' => 7]),
        trooper(['id' => 2, 'rankShort' => 'XYZ', 'name' => 'Aa.A']),
        trooper(['id' => 1, 'rankShort' => 'RCT', 'name' => 'Bb.B']),
    ];
    usort($troopers, [ResultRows::class, 'bySeniority']);

    expect(array_column($troopers, 'id'))->toBe([4, 5, 6, 3, 1, 2]);
});
