<?php

use App\Rollcall\ResultImage;

beforeEach(function () {
    if (! extension_loaded('gd') || ! function_exists('imagettftext')) {
        $this->markTestSkipped('GD with FreeType is not installed.');
    }
});

it('draws one mark as a small PNG with a transparent background', function () {
    $png = ResultImage::render('rc', 'Yes');
    $info = getimagesizefromstring($png);
    $image = imagecreatefromstring($png);

    expect(str_starts_with($png, "\x89PNG"))->toBeTrue()
        ->and($info[2])->toBe(IMAGETYPE_PNG)
        ->and($info[1])->toBe(20)
        ->and($info[0])->toBeLessThan(40)
        ->and(imagecolorat($image, 0, 0) >> 24 & 0x7F)->toBe(127);
});

it('draws a different image for each mark', function () {
    $marks = ['Yes', 'No', 'MU-REQ', 'MU', 'EX', 'LOA', '-'];
    $images = array_map(fn (string $mark) => ResultImage::render('rc', $mark), $marks);

    expect(array_unique($images))->toHaveCount(count($marks));
});

it('makes the image wider for a word than for a tick', function () {
    expect(getimagesizefromstring(ResultImage::render('rc', 'MU-REQ'))[0])
        ->toBeGreaterThan(getimagesizefromstring(ResultImage::render('rc', 'Yes'))[0]);
});

it('draws a mark it does not know as a dash', function () {
    expect(ResultImage::render('sp', 'whatever'))->toBe(ResultImage::render('sp', '-'));
});

it('refuses a kind it does not know', function () {
    ResultImage::render('xx', 'Yes');
})->throws(InvalidArgumentException::class);
