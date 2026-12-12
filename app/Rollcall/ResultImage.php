<?php

namespace App\Rollcall;

use InvalidArgumentException;

/**
 * Draws one trooper's roll call result image (#641): their Signed RC mark (`rc`) or their Attended SP mark (`sp`) as a
 * small transparent PNG, which the roll call BBCode embeds by URL in each trooper's row so the forum post shows the latest
 * mark without being pasted again. Yes and No draw as a ✓ and a ✗; the other marks as their words (MU-REQ, MU, EX, LOA,
 * `-`), each in its own colour. Uses GD with the bundled DejaVu Sans Bold (`resources/fonts`).
 *
 * Pure over the mark from {@see ResultRows::marks()}; never reads the database or the network.
 */
final class ResultImage
{
    public const KINDS = ['rc' => 'Signed RC', 'sp' => 'Attended SP'];

    /** Raise it when the drawing changes (layout, font, colours), so a cached copy is not kept as "not modified". */
    public const LAYOUT = 2;

    private const HEIGHT = 20;

    private const PAD = 2;

    private const SIZE = 11;

    /** Mark word => what is drawn for it. */
    private const GLYPHS = ['Yes' => '✓', 'No' => '✗'];

    /** Mark word => [red, green, blue]. */
    private const TONES = [
        'Yes' => [46, 125, 50],
        'No' => [198, 40, 40],
        'MU-REQ' => [21, 101, 192],
        'MU' => [21, 101, 192],
        'EX' => [191, 120, 0],
        'LOA' => [191, 120, 0],
        '-' => [120, 120, 120],
    ];

    /**
     * @param  'rc'|'sp'  $kind
     * @param  string  $mark  the mark as {@see ResultRows::marks()} words it
     * @return string the PNG
     */
    public static function render(string $kind, string $mark): string
    {
        isset(self::KINDS[$kind]) || throw new InvalidArgumentException("Unknown result image: {$kind}");
        $mark = isset(self::TONES[$mark]) ? $mark : '-';
        $text = self::GLYPHS[$mark] ?? $mark;
        $font = dirname(__DIR__, 2).'/resources/fonts/DejaVuSans-Bold.ttf';

        $box = imagettfbbox(self::SIZE, 0, $font, $text);
        $width = ($box[2] - $box[0]) + 2 * self::PAD;

        $image = imagecreatetruecolor($width, self::HEIGHT);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagealphablending($image, true);

        [$r, $g, $b] = self::TONES[$mark];
        imagettftext($image, self::SIZE, 0, self::PAD - $box[0], 15, imagecolorallocate($image, $r, $g, $b), $font, $text);

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
