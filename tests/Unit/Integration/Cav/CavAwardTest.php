<?php

use App\Integration\Cav\Data\CavAward;

it('reads an award with its citation, date, image and the records of the same day', function () {
    $award = CavAward::fromPayload([
        'awardName' => 'Army Aviator Badge',
        'awardDetails' => '',
        'awardDate' => '2026-09-04',
        'awardImageUrl' => 'https://7cav.us/data/roster_awards/0/12.jpg?1741376797',
        'awardUid' => '991',
    ], [
        ['recordDetails' => 'Passed DCS Ground School Evaluation', 'recordType' => 'RECORD_TYPE_GRADUATION', 'recordDate' => '2026-09-04'],
        ['recordDetails' => 'Enlisted in the 7th Cavalry Regiment', 'recordType' => 'RECORD_TYPE_TRANSFER', 'recordDate' => '2025-11-28'],
        'not a record',
    ]);

    expect($award->name)->toBe('Army Aviator Badge')
        ->and($award->details)->toBeNull()
        ->and($award->awardedOn->format('Y-m-d'))->toBe('2026-09-04')
        ->and($award->imageUrl)->toBe('https://7cav.us/data/roster_awards/0/12.jpg?1741376797')
        ->and($award->uid)->toBe('991')
        ->and($award->sameDayRecords)->toBe('Passed DCS Ground School Evaluation');
});

it('drops an image on another host or with anything that could open a tag, and refuses an award with no name', function (string $url) {
    $award = CavAward::fromPayload(['awardName' => 'Cavalry Spurs', 'awardImageUrl' => $url]);

    expect($award->imageUrl)->toBeNull();
})->with([
    'http://7cav.us/data/a.jpg',
    'https://evil.example/a.jpg',
    'https://7cav.us/a.jpg[/img][url=x]',
    'https://7cav.us/a b.jpg',
]);

it('refuses an entry that is not an award', function (mixed $payload) {
    expect(CavAward::fromPayload($payload))->toBeNull();
})->with([
    [['awardName' => '']],
    [['awardDetails' => 'x']],
    ['Army Aviator Badge'],
]);
