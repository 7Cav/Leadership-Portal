<?php

namespace App\Commands\Units;

use App\Models\UnitGuidon;
use GdImage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Paints a unit's guidon as a PNG (#888), for the public guidon address the wiki shows: the shapes of
 * {@see GuidonDrawing::elements()}, the same flag the generator's PNG download draws, 300 pixels wide.
 *
 * GD cannot draw an SVG, so the glyph outlines are filled here: each path is flattened to straight edges and filled
 * row by row with SVG's nonzero rule, at {@see SUPERSAMPLE} times the size, then scaled down so the edges stay smooth.
 * A large character is filled only inside the half it is clipped to. Pure: GD only, no file, no network.
 */
final class GuidonImage
{
    /** Raise it when the painting changes, so a cached image is not kept as "not modified". */
    public const LAYOUT = 1;

    private const SUPERSAMPLE = 4;

    /** Straight edges per quadratic curve. */
    private const CURVE_STEPS = 8;

    /**
     * @param  array<string, mixed>  $design  a saved design ({@see UnitGuidon::design()})
     * @return string the PNG
     */
    public static function png(array $design, int $width = GuidonDrawing::DOWNLOAD_WIDTH): string
    {
        $elements = GuidonDrawing::elements($design) ?? throw new InvalidArgumentException('Not a guidon design.');
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('The GD extension is needed to draw guidons.');
        }

        $height = (int) GuidonDrawing::jsRound($width * GuidonDrawing::HEIGHT / GuidonDrawing::WIDTH);
        $k = $width / GuidonDrawing::WIDTH * self::SUPERSAMPLE;
        $big = imagecreatetruecolor($width * self::SUPERSAMPLE, $height * self::SUPERSAMPLE);
        $out = imagecreatetruecolor($width, $height);

        try {
            imagealphablending($big, false);
            imagesavealpha($big, true);
            imagefill($big, 0, 0, imagecolorallocatealpha($big, 0, 0, 0, 127));
            imagealphablending($big, true);

            foreach ($elements as $element) {
                match ($element['kind']) {
                    'polygon' => self::fill($big, [self::scaled($element['points'], $k)], self::color($big, $element['fill'])),
                    'text' => $element['fit'] === null ? null : self::fill($big, self::glyphEdges($element['fit'], $k), self::color($big, $element['fill'])),
                    'clipped' => self::fill($big, self::glyphEdges($element['fit'], $k), self::color($big, $element['fill']), self::scaled($element['clip'], $k)),
                    'outline' => self::outline($big, self::scaled($element['points'], $k), $k),
                };
            }

            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagecopyresampled($out, $big, 0, 0, 0, 0, $width, $height, imagesx($big), imagesy($big));

            ob_start();
            $written = imagepng($out, null, 9);
            $png = (string) ob_get_clean();
        } finally {
            imagedestroy($big);
            imagedestroy($out);
        }

        if (! $written) {
            throw new RuntimeException('The guidon could not be encoded.');
        }

        return $png;
    }

    private static function color(GdImage $image, string $hex): int
    {
        return imagecolorallocate($image, (int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<array{0: float, 1: float}>
     */
    private static function scaled(array $points, float $k): array
    {
        return array_map(fn (array $p) => [$p[0] * $k, $p[1] * $k], $points);
    }

    /**
     * A fitted text's glyph outlines as closed polylines in canvas pixels.
     *
     * @param  array<string, mixed>  $fit
     * @return list<list<array{0: float, 1: float}>>
     */
    private static function glyphEdges(array $fit, float $k): array
    {
        $glyphs = GuidonDrawing::font()['glyphs'];
        $contours = [];
        $advance = 0;
        foreach (str_split($fit['text']) as $c) {
            [$glyphWidth, $d] = $glyphs[$c];
            $at = fn (float $x, float $y) => [($fit['left'] + ($advance + $x) * $fit['scale']) * $k, ($fit['baseline'] + $y * $fit['scale']) * $k];
            foreach (self::contours($d) as $contour) {
                $contours[] = array_map(fn (array $p) => $at($p[0], $p[1]), $contour);
            }
            $advance += $glyphWidth;
        }

        return $contours;
    }

    /**
     * An SVG path of the glyph file's commands (absolute M, L, H, V, Q and Z) as closed polylines in font units.
     *
     * @return list<list<array{0: float, 1: float}>>
     */
    private static function contours(string $d): array
    {
        $contours = [];
        $current = [];
        $x = 0.0;
        $y = 0.0;
        preg_match_all('/([MLQHVZ])([^MLQHVZ]*)/', $d, $commands, PREG_SET_ORDER);
        foreach ($commands as [, $cmd, $args]) {
            $n = trim($args) === '' ? [] : array_map('floatval', preg_split('/[\s,]+/', trim($args)));
            switch ($cmd) {
                case 'M':
                    if (count($current) > 2) {
                        $contours[] = $current;
                    }
                    $current = [];
                    for ($i = 0; $i + 1 < count($n); $i += 2) {
                        [$x, $y] = [$n[$i], $n[$i + 1]];
                        $current[] = [$x, $y];
                    }
                    break;
                case 'L':
                    for ($i = 0; $i + 1 < count($n); $i += 2) {
                        [$x, $y] = [$n[$i], $n[$i + 1]];
                        $current[] = [$x, $y];
                    }
                    break;
                case 'H':
                    foreach ($n as $v) {
                        $x = $v;
                        $current[] = [$x, $y];
                    }
                    break;
                case 'V':
                    foreach ($n as $v) {
                        $y = $v;
                        $current[] = [$x, $y];
                    }
                    break;
                case 'Q':
                    for ($i = 0; $i + 3 < count($n); $i += 4) {
                        [$cx, $cy, $ex, $ey] = [$n[$i], $n[$i + 1], $n[$i + 2], $n[$i + 3]];
                        for ($s = 1; $s <= self::CURVE_STEPS; $s++) {
                            $t = $s / self::CURVE_STEPS;
                            $u = 1 - $t;
                            $current[] = [$u * $u * $x + 2 * $u * $t * $cx + $t * $t * $ex, $u * $u * $y + 2 * $u * $t * $cy + $t * $t * $ey];
                        }
                        [$x, $y] = [$ex, $ey];
                    }
                    break;
                case 'Z':
                    if (count($current) > 2) {
                        $contours[] = $current;
                    }
                    $current = [];
                    break;
            }
        }
        if (count($current) > 2) {
            $contours[] = $current;
        }

        return $contours;
    }

    /**
     * Fills the closed polylines with the nonzero rule, at pixel centers, optionally only inside `$clip`.
     *
     * @param  list<list<array{0: float, 1: float}>>  $contours
     * @param  list<array{0: float, 1: float}>|null  $clip
     */
    private static function fill(GdImage $image, array $contours, int $color, ?array $clip = null): void
    {
        $edges = self::edges($contours);
        $clipEdges = $clip === null ? null : self::edges([$clip]);
        if ($edges === []) {
            return;
        }
        $minY = min(array_map(fn (array $e) => $e[1], $edges));
        $maxY = max(array_map(fn (array $e) => $e[3], $edges));
        $rows = imagesy($image);

        for ($row = max(0, (int) floor($minY)); $row < min($rows, (int) ceil($maxY) + 1); $row++) {
            $spans = self::spans($edges, $row + 0.5);
            if ($clipEdges !== null) {
                $spans = self::intersect($spans, self::spans($clipEdges, $row + 0.5));
            }
            foreach ($spans as [$from, $to]) {
                $x0 = (int) ceil($from - 0.5);
                $x1 = (int) floor($to - 0.5);
                if ($x1 >= $x0) {
                    imageline($image, $x0, $row, $x1, $row, $color);
                }
            }
        }
    }

    /**
     * Each edge as [x0, y0, x1, y1, direction], y0 < y1; level edges are dropped.
     *
     * @param  list<list<array{0: float, 1: float}>>  $contours
     * @return list<array{0: float, 1: float, 2: float, 3: float, 4: int}>
     */
    private static function edges(array $contours): array
    {
        $edges = [];
        foreach ($contours as $points) {
            $count = count($points);
            for ($i = 0; $i < $count; $i++) {
                [$ax, $ay] = $points[$i];
                [$bx, $by] = $points[($i + 1) % $count];
                if ($ay === $by) {
                    continue;
                }
                $edges[] = $ay < $by ? [$ax, $ay, $bx, $by, 1] : [$bx, $by, $ax, $ay, -1];
            }
        }

        return $edges;
    }

    /**
     * The x ranges inside the shape on the line at height `$y`, nonzero rule.
     *
     * @param  list<array{0: float, 1: float, 2: float, 3: float, 4: int}>  $edges
     * @return list<array{0: float, 1: float}>
     */
    private static function spans(array $edges, float $y): array
    {
        $crossings = [];
        foreach ($edges as [$x0, $y0, $x1, $y1, $dir]) {
            if ($y >= $y0 && $y < $y1) {
                $crossings[] = [$x0 + ($y - $y0) * ($x1 - $x0) / ($y1 - $y0), $dir];
            }
        }
        usort($crossings, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $spans = [];
        $winding = 0;
        $start = 0.0;
        foreach ($crossings as [$x, $dir]) {
            $was = $winding;
            $winding += $dir;
            if ($was === 0 && $winding !== 0) {
                $start = $x;
            } elseif ($was !== 0 && $winding === 0) {
                $spans[] = [$start, $x];
            }
        }

        return $spans;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $a
     * @param  list<array{0: float, 1: float}>  $b
     * @return list<array{0: float, 1: float}>
     */
    private static function intersect(array $a, array $b): array
    {
        $out = [];
        foreach ($a as [$a0, $a1]) {
            foreach ($b as [$b0, $b1]) {
                $from = max($a0, $b0);
                $to = min($a1, $b1);
                if ($to > $from) {
                    $out[] = [$from, $to];
                }
            }
        }

        return $out;
    }

    /**
     * The faint edge round the flag: 2 view box units wide, black at a quarter opacity, as the SVG's outline.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    private static function outline(GdImage $image, array $points, float $k): void
    {
        // Painted on a layer of its own at full strength, then laid over once, so corners where strokes overlap are
        // no darker than the rest of the line.
        $layer = imagecreatetruecolor(imagesx($image), imagesy($image));
        try {
            imagealphablending($layer, false);
            imagesavealpha($layer, true);
            $clear = imagecolorallocatealpha($layer, 255, 255, 255, 127);
            imagefill($layer, 0, 0, $clear);
            $ink = imagecolorallocatealpha($layer, 0, 0, 0, 127 - (int) round(127 * 0.25));
            imagesetthickness($layer, max(1, (int) round(2 * $k)));
            $count = count($points);
            for ($i = 0; $i < $count; $i++) {
                [$ax, $ay] = $points[$i];
                [$bx, $by] = $points[($i + 1) % $count];
                imageline($layer, (int) round($ax), (int) round($ay), (int) round($bx), (int) round($by), $ink);
                imagefilledellipse($layer, (int) round($ax), (int) round($ay), (int) round(2 * $k), (int) round(2 * $k), $ink);
            }
            imagealphablending($image, true);
            imagecopy($image, $layer, 0, 0, 0, 0, imagesx($layer), imagesy($layer));
        } finally {
            imagedestroy($layer);
        }
    }
}
