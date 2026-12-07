<?php

use App\Commands\Units\InvalidPatchException;
use App\Commands\Units\PatchImage;
use Tests\Support\PatchFixtures;

// #757: every patch image is untrusted. What can be refused from the bytes is refused before anything is decoded;
// what is taken is redrawn as the portal's own PNG, so nothing of the original file survives.

describe('refused before anything is decoded', function () {
    it('refuses an empty file and one over 2 MB', function () {
        expect(fn () => PatchImage::normalize(''))->toThrow(InvalidPatchException::class, 'Choose an image first.');
        expect(fn () => PatchImage::normalize(PatchFixtures::png(16, 16).str_repeat('x', PatchImage::MAX_BYTES)))
            ->toThrow(InvalidPatchException::class, 'larger than 2 MB');
    });

    it('decides the type by the bytes: SVG, HTML, PHP, GIF, BMP and PDF are refused whatever they are called', function (string $bytes) {
        expect(fn () => PatchImage::normalize($bytes))->toThrow(InvalidPatchException::class, 'Use a PNG, JPEG or WebP image');
    })->with([
        'an SVG with a script' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>',
        'an SVG with an XML prolog' => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>',
        'an HTML page' => '<!doctype html><html><script>fetch("/")</script></html>',
        'a PHP script' => '<?php system($_GET["c"]); ?>',
        'a GIF' => "GIF89a\x10\x00\x10\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00!\xf9\x04\x00\x00\x00\x00\x00,\x00\x00\x00\x00\x10\x00\x10\x00\x00\x02\x02D\x01\x00;",
        'a BMP' => 'BM'.str_repeat("\0", 60),
        'a PDF' => "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n1 0 obj<<>>endobj",
        'PNG bytes not at the start' => 'x'.PatchFixtures::png(16, 16),
    ]);

    it('refuses an animated PNG and an animated WebP', function () {
        expect(fn () => PatchImage::normalize(PatchFixtures::apng()))->toThrow(InvalidPatchException::class, 'Animated images');
        expect(fn () => PatchImage::normalize(PatchFixtures::webpExtended(animated: true)))->toThrow(InvalidPatchException::class, 'Animated images');
    });

    it('refuses a file that declares a huge image (a decompression bomb) before decoding it', function (int $width, int $height) {
        expect(fn () => PatchImage::normalize(PatchFixtures::pngClaiming($width, $height)))->toThrow(InvalidPatchException::class, 'at most 2000 pixels');
    })->with([
        'very wide' => [100_000, 16],
        'very tall' => [16, 100_000],
        'both sides at the limit, too many pixels' => [2000, 2001],
        'the largest a PNG may say' => [2_147_483_647, 2_147_483_647],
    ]);

    it('refuses an image smaller than 16 pixels on a side', function () {
        expect(fn () => PatchImage::normalize(PatchFixtures::png(8, 64)))->toThrow(InvalidPatchException::class, 'too small');
    });

    it('reads the type from the first bytes only', function () {
        expect(PatchImage::type(PatchFixtures::png(16, 16)))->toBe('png')
            ->and(PatchImage::type("\xFF\xD8\xFF\xE0rest"))->toBe('jpeg')
            ->and(PatchImage::type(PatchFixtures::webpExtended(false)))->toBe('webp')
            ->and(PatchImage::type('<svg/>'))->toBeNull()
            ->and(PatchImage::animated('webp', PatchFixtures::webpExtended(false)))->toBeFalse();
    });
});

describe('redrawn as the portal\'s own PNG', function () {
    beforeEach(fn () => extension_loaded('gd') || $this->markTestSkipped('needs GD, as production and CI have'));

    it('keeps the shape at 200 pixels high, and drops every chunk and byte it did not draw', function () {
        $hostile = PatchFixtures::png(200, 400, [
            'tEXt' => "Comment\0<?php system(\$_GET['c']); ?>",
            'iTXt' => "XML:com.adobe.xmp\0\0\0\0\0<x:xmpmeta><script>alert(1)</script></x:xmpmeta>",
        ], trailer: '<script>alert(1)</script><?php echo 1; ?>');

        $out = PatchImage::normalize($hostile);

        expect($out['height'])->toBe(200)
            ->and($out['width'])->toBe(100)
            ->and(PatchImage::type($out['png']))->toBe('png')
            ->and($out['png'])->not->toContain('<?php')
            ->and($out['png'])->not->toContain('script')
            ->and($out['png'])->not->toContain('tEXt')
            ->and($out['png'])->not->toContain('iTXt')
            ->and(str_ends_with($out['png'], "IEND\xaeB`\x82"))->toBeTrue();
        expect(getimagesizefromstring($out['png']))->toMatchArray([0 => 100, 1 => 200]);
    });

    it('caps a wide patch at 600 pixels wide', function () {
        $out = PatchImage::normalize(PatchFixtures::png(1200, 200));

        expect([$out['width'], $out['height']])->toBe([600, 100]);
    });

    it('drops a JPEG\'s EXIF block with the rest of the file', function () {
        $image = imagecreatetruecolor(64, 64);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        // An APP1 Exif segment right after the start of image, carrying a payload.
        $exif = "Exif\0\0".'<?php echo 1; ?>GPS 51.5N 0.1W';
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $out = PatchImage::normalize($withExif);

        expect($out['png'])->not->toContain('Exif')->and($out['png'])->not->toContain('GPS')->and($out['height'])->toBe(200);
    });

    it('refuses a PNG whose header is fine but whose data is not an image', function () {
        $png = PatchFixtures::png(32, 32);
        $broken = substr($png, 0, 41).str_repeat("\x00", 30).substr($png, 71);

        expect(fn () => PatchImage::normalize($broken))->toThrow(InvalidPatchException::class);
    });
});
