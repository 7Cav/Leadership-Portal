<?php

namespace Tests\Support;

/**
 * Image files for the patch tests (#757), made byte by byte so they need no image library: a real PNG of any size,
 * a PNG with extra chunks (text, an animation control), a PNG whose header lies about its size, and WebP shells.
 */
final class PatchFixtures
{
    /** A valid RGBA PNG, `$width` by `$height`, all one color, with `$extra` chunks before the image data. */
    public static function png(int $width, int $height, array $extra = [], string $trailer = ''): string
    {
        $row = "\0".str_repeat("\xC0\x20\x20\xFF", $width);
        $data = gzcompress(str_repeat($row, $height));

        $chunks = self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0));
        foreach ($extra as $type => $body) {
            $chunks .= self::chunk($type, $body);
        }

        return "\x89PNG\r\n\x1a\n".$chunks.self::chunk('IDAT', $data).self::chunk('IEND', '').$trailer;
    }

    /** A PNG that declares `$width` by `$height` but carries almost no data: a decompression bomb's header. */
    public static function pngClaiming(int $width, int $height): string
    {
        return "\x89PNG\r\n\x1a\n".self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0)).self::chunk('IDAT', gzcompress("\0\0\0\0\0")).self::chunk('IEND', '');
    }

    /** An animated PNG: an `acTL` chunk before the image data. */
    public static function apng(): string
    {
        return self::png(32, 32, ['acTL' => pack('NN', 2, 0)]);
    }

    /** A WebP shell with a VP8X header; `$animated` sets its animation flag. Never decoded: refused first. */
    public static function webpExtended(bool $animated): string
    {
        $vp8x = 'VP8X'.pack('V', 10).chr($animated ? 0x02 : 0x00)."\0\0\0".substr(pack('V', 31), 0, 3).substr(pack('V', 31), 0, 3);
        $body = 'WEBP'.$vp8x.($animated ? 'ANIM'.pack('V', 6)."\0\0\0\0\0\0" : '');

        return 'RIFF'.pack('V', strlen($body)).$body;
    }

    private static function chunk(string $type, string $body): string
    {
        return pack('N', strlen($body)).$type.$body.pack('N', crc32($type.$body));
    }
}
