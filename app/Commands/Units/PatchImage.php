<?php

namespace App\Commands\Units;

use GdImage;
use RuntimeException;
use Throwable;

/**
 * Turns an untrusted image (an upload, or a file read from the wiki) into the portal's own patch PNG (#757), or refuses
 * it. Nothing of the original is kept: the pixels are decoded and drawn onto a new canvas, 100 pixels high, and that
 * canvas is encoded as a fresh PNG, so metadata (EXIF, text chunks, ICC profiles) and anything appended to or hidden in
 * the file (a polyglot, a script in a comment) never reach the disk or a browser.
 *
 * Every check that can be made from the bytes is made before anything is decoded, and in this order:
 * 1. the size (at most {@see MAX_BYTES});
 * 2. the type by its magic bytes, never a file name or a sent content type: PNG, JPEG or WebP only. SVG, GIF, BMP,
 *    HTML, PDF and everything else are refused;
 * 3. animation: an animated PNG (`acTL`) or WebP (the VP8X animation flag or an `ANIM` chunk) is refused;
 * 4. the pixel size the header declares: each side from {@see MIN_SIDE} to {@see MAX_SIDE} and at most
 *    {@see MAX_PIXELS} in all, so a small file that declares a huge image (a decompression bomb) is refused before
 *    GD allocates anything for it.
 * Only then is it decoded, and a file that does not decode to the size its header declared is refused too.
 *
 * Pure: reads and writes nothing but the bytes it is given. Needs the GD extension, as the result images do (#641).
 */
final class PatchImage
{
    /** The largest file taken, in bytes. A patch is a small picture; this leaves room for a large PNG of one. */
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** The longest side, and the most pixels, a file may declare. 2000 by 2000 decodes to 16 MB at most. */
    public const MAX_SIDE = 2000;

    public const MAX_PIXELS = 4_000_000;

    public const MIN_SIDE = 16;

    /** The stored patch: 100 pixels high, as `{{patch}}` promises, and no wider than 300. */
    public const HEIGHT = 100;

    public const MAX_WIDTH = 300;

    private const PNG = "\x89PNG\r\n\x1a\n";

    /**
     * @return array{png: string, width: int, height: int}
     *
     * @throws InvalidPatchException when the file is not an image the portal takes.
     */
    public static function normalize(string $bytes): array
    {
        if ($bytes === '') {
            throw InvalidPatchException::empty();
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw InvalidPatchException::tooLarge();
        }

        $type = self::type($bytes) ?? throw InvalidPatchException::notAnImage();
        if (self::animated($type, $bytes)) {
            throw InvalidPatchException::animated();
        }

        $info = @getimagesizefromstring($bytes);
        $expected = ['png' => IMAGETYPE_PNG, 'jpeg' => IMAGETYPE_JPEG, 'webp' => IMAGETYPE_WEBP][$type];
        if (! is_array($info) || ($info[2] ?? null) !== $expected) {
            throw InvalidPatchException::notAnImage();
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        if ($width < self::MIN_SIDE || $height < self::MIN_SIDE) {
            throw InvalidPatchException::tooSmall();
        }
        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            throw InvalidPatchException::tooManyPixels();
        }

        if (! function_exists('imagecreatefromstring')) {
            throw new RuntimeException('The GD extension is needed to read patch images.');
        }

        $source = self::decode($bytes);
        try {
            if (imagesx($source) !== $width || imagesy($source) !== $height) {
                throw InvalidPatchException::notAnImage();
            }

            return self::redraw($source, $width, $height);
        } finally {
            imagedestroy($source);
        }
    }

    /** `png`, `jpeg` or `webp` by the file's first bytes, or null for anything else. */
    public static function type(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, self::PNG) => 'png',
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'jpeg',
            strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP' => 'webp',
            default => null,
        };
    }

    /** Whether the PNG or WebP holds an animation. A JPEG never does. */
    public static function animated(string $type, string $bytes): bool
    {
        return match ($type) {
            'png' => self::pngHasChunk($bytes, 'acTL'),
            'webp' => self::webpAnimated($bytes),
            default => false,
        };
    }

    /** Walks the PNG's chunks up to the image data, inside the bytes there are, and says whether `$name` is one. */
    private static function pngHasChunk(string $bytes, string $name): bool
    {
        $offset = strlen(self::PNG);
        $length = strlen($bytes);

        while ($offset + 8 <= $length) {
            $size = unpack('N', substr($bytes, $offset, 4))[1];
            $chunk = substr($bytes, $offset + 4, 4);
            if ($chunk === $name) {
                return true;
            }
            if ($chunk === 'IDAT' || $chunk === 'IEND') {
                return false;
            }
            $offset += 12 + $size;
        }

        return false;
    }

    private static function webpAnimated(string $bytes): bool
    {
        // An extended WebP says in its VP8X header whether it is animated (flag 0x02); an ANIM or ANMF chunk is one too.
        if (substr($bytes, 12, 4) === 'VP8X' && strlen($bytes) > 20 && (ord($bytes[20]) & 0x02) !== 0) {
            return true;
        }

        $offset = 12;
        $length = strlen($bytes);
        while ($offset + 8 <= $length) {
            $chunk = substr($bytes, $offset, 4);
            if ($chunk === 'ANIM' || $chunk === 'ANMF') {
                return true;
            }
            $size = unpack('V', substr($bytes, $offset + 4, 4))[1];
            $offset += 8 + $size + ($size % 2);
        }

        return false;
    }

    private static function decode(string $bytes): GdImage
    {
        set_error_handler(static fn () => true);
        try {
            $image = imagecreatefromstring($bytes);
        } catch (Throwable) {
            $image = false;
        } finally {
            restore_error_handler();
        }

        return $image instanceof GdImage ? $image : throw InvalidPatchException::notAnImage();
    }

    /**
     * Draws the decoded image onto a new transparent canvas 100 pixels high (no wider than 300, the shape kept) and
     * encodes that canvas as a PNG.
     *
     * @return array{png: string, width: int, height: int}
     */
    private static function redraw(GdImage $source, int $width, int $height): array
    {
        $outHeight = self::HEIGHT;
        $outWidth = max(1, (int) round($width * self::HEIGHT / $height));
        if ($outWidth > self::MAX_WIDTH) {
            $outWidth = self::MAX_WIDTH;
            $outHeight = max(1, (int) round($height * self::MAX_WIDTH / $width));
        }

        $canvas = imagecreatetruecolor($outWidth, $outHeight);
        try {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $outWidth, $outHeight, $width, $height);

            ob_start();
            $written = imagepng($canvas, null, 9);
            $png = (string) ob_get_clean();
        } finally {
            imagedestroy($canvas);
        }

        if (! $written || ! str_starts_with($png, self::PNG)) {
            throw new RuntimeException('The patch could not be encoded.');
        }

        return ['png' => $png, 'width' => $outWidth, 'height' => $outHeight];
    }
}
