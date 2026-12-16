<?php

use App\Commands\Courses\CourseCensus;

/**
 * #136 — the course census groups graduation lines for review. Invented milpacs only.
 */
it('groups spellings that differ only in case, spacing or punctuation, and finds repeats', function () {
    $result = CourseCensus::tally([
        ['cavId' => 1, 'username' => 'Able.A', 'graduations' => [
            ['date' => '2019-03-02', 'text' => 'Graduated from the ARMA3 Basic Radio Communication Course.'],
            ['date' => '2020-01-01', 'text' => 'Graduated Arma 3 Basic Radio Communication Course'],
        ]],
        ['cavId' => 2, 'username' => 'Baker.B', 'graduations' => [
            ['date' => '2018-05-05', 'text' => 'Graduated Arma3 Basic Radio Communication Course'],
            ['date' => '2021-07-07', 'text' => 'Graduated Combat Lifesaver Course'],
        ]],
    ]);

    expect($result['courses'])->toHaveCount(2)
        ->and($result['courses'][0]['graduates'])->toBe(3)
        ->and($result['courses'][0]['first'])->toBe('2018-05-05')
        ->and($result['courses'][0]['last'])->toBe('2020-01-01')
        ->and($result['courses'][0]['spellings'])->toHaveCount(3)
        ->and($result['repeats'])->toBe([['cavId' => 1, 'username' => 'Able.A', 'course' => 'arma3basicradiocommunicationcourse', 'dates' => ['2019-03-02', '2020-01-01']]]);
});

it('reads the course out of the graduation line', function () {
    expect(CourseCensus::courseName('Graduated from the  Combat Lifesaver Course.'))->toBe('Combat Lifesaver Course');
});
