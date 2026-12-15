<?php

use App\Commands\Units\GuidonDrawing;
use App\Commands\Units\GuidonImage;

// #888: the public guidon image is drawn on the server from the same layout the page uses. GuidonDrawing is
// resources/js/lib/guidon.js in PHP, held to SVGs the JS wrote (scripts/guidon-fixtures.mjs), character for character.

it('writes the SVG guidon.js writes, for every format, large character, placement and size', function () {
    $fixtures = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/guidon-svgs.json'), true, 16, JSON_THROW_ON_ERROR);

    expect(count($fixtures))->toBeGreaterThan(100);
    foreach ($fixtures as $i => $fixture) {
        expect(GuidonDrawing::svg($fixture['design'], $fixture['width'], $fixture['plain']))->toBe($fixture['svg'], "drawing {$i}");
    }
});

it('draws nothing from a design that breaks the rules', function (array $design) {
    expect(GuidonDrawing::svg($design))->toBeNull()
        ->and(GuidonDrawing::elements($design))->toBeNull();
})->with([
    'a color that is not #rrggbb' => [['primary' => 'red', 'secondary' => '#ffffff', 'topLeft' => 'A', 'bottomRight' => 'B']],
    'markup in a text' => [['primary' => '#000000', 'secondary' => '#ffffff', 'topLeft' => '<svg>', 'bottomRight' => '']],
    'a text over six characters' => [['primary' => '#000000', 'secondary' => '#ffffff', 'topLeft' => 'ABCDEFG', 'bottomRight' => '']],
    'an unknown format' => [['format' => 'stripes', 'primary' => '#000000', 'secondary' => '#ffffff', 'topLeft' => '', 'bottomRight' => '']],
    'three large characters' => [['primary' => '#000000', 'secondary' => '#ffffff', 'topLeft' => '', 'bottomRight' => '', 'large' => 'ABC']],
]);

it('writes numbers as JavaScript does', function () {
    expect(GuidonDrawing::num(80.0))->toBe('80')
        ->and(GuidonDrawing::num(-0.0))->toBe('0')
        ->and(GuidonDrawing::num(0.1 + 0.2 - 0.3 + 12.34))->toBe(json_encode(0.1 + 0.2 - 0.3 + 12.34))
        ->and(GuidonDrawing::num(0.4567))->toBe('0.4567')
        ->and(GuidonDrawing::jsRound(2.5))->toBe(3.0)
        ->and(GuidonDrawing::jsRound(-2.5))->toBe(-2.0);
});

it('paints the guidon as a 300 by 216 PNG with a transparent swallowtail', function () {
    $png = GuidonImage::png(['format' => 'diagonal', 'primary' => '#1f2a44', 'secondary' => '#ffffff', 'topLeft' => '2/7', 'bottomRight' => 'A', 'large' => '']);
    $image = imagecreatefromstring($png);

    expect(substr($png, 0, 8))->toBe("\x89PNG\r\n\x1a\n")
        ->and([imagesx($image), imagesy($image)])->toBe([300, 216]);
    // The cut in the fly is see-through, the hoist's corner is the first color.
    expect((imagecolorat($image, 290, 108) >> 24) & 0x7F)->toBe(127);
    $corner = imagecolorat($image, 5, 5);
    expect([($corner >> 16) & 0xFF, ($corner >> 8) & 0xFF, $corner & 0xFF])->toBe([0x1F, 0x2A, 0x44]);
})->skip(fn () => ! function_exists('imagecreatetruecolor'), 'needs GD');
