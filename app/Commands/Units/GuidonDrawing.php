<?php

namespace App\Commands\Units;

use RuntimeException;

/**
 * The server's copy of the guidon drawing (#888): `resources/js/lib/guidon.js` ported line for line, so the public
 * guidon image the wiki shows is the flag the portal draws. It lays the flag out the same way (the formats, the
 * fitted texts, the large character) and writes the same SVG, character for character: `GuidonDrawingTest` holds
 * it to SVGs the JS wrote (`tests/Fixtures/guidon-svgs.json`, made by `scripts/guidon-fixtures.mjs`), and a Vitest
 * spec fails when guidon.js no longer writes them. Change both together.
 *
 * The glyph outlines are read from `resources/js/lib/guidonGlyphs.js`, the one copy the page uses too.
 *
 * {@see elements()} is the drawing as a list of shapes, which {@see svg()} writes as markup and {@see GuidonImage}
 * paints as a PNG. Pure: reads nothing but the glyph file, writes nothing.
 */
final class GuidonDrawing
{
    public const WIDTH = 300;

    public const HEIGHT = 216;

    private const NOTCH = 108;

    public const DOWNLOAD_WIDTH = 300;

    private const EDGE_PAD = 6;

    private const TEXT_PAD = 10;

    private const MIN_PAIR_CONTRAST = 1.5;

    private const HALF_LEFT = 24;

    private const HALF_CAP = 64;

    private const LARGE_LEFT = 12;

    private const LARGE_RIGHT = 144;

    private const LARGE_GAP = 27;

    private const TEXT_COLUMN = 99;

    private const QUARTER_CAP = 56;

    private const QUARTER_PAD = 12;

    private const FORMATS = ['diagonal', 'horizontal', 'quartered', 'solid'];

    private const RETIRED_FORMATS = ['band' => 'horizontal'];

    /** @var array{cap: int, glyphs: array<string, array{0: int, 1: string}>}|null */
    private static ?array $font = null;

    /** @var array<string, array{minX: float, minY: float, maxX: float, maxY: float}|null> */
    private static array $boxes = [];

    /** @var array<string, array{top: float, bottom: float, lo: \Closure, hi: \Closure}>|null */
    private static ?array $regions = null;

    /** The quartered format's upright split, where the four quarters have the same area. */
    public static function quarterSplit(): float
    {
        return (2 * self::WIDTH - self::NOTCH) / 4;
    }

    /**
     * Whether a design passes the rules the server checks on save, as guidon.js `isDesign()` does.
     *
     * @param  array<string, mixed>  $design
     */
    public static function isDesign(array $design): bool
    {
        $color = fn ($v) => is_string($v) && preg_match('/^#[0-9a-f]{6}\z/i', $v) === 1;
        $text = fn ($v) => is_string($v) && strlen($v) <= 6 && preg_match('/^[A-Za-z0-9.\/\- ]*\z/', $v) === 1;
        $optional = fn ($v, array $allowed) => $v === null || in_array($v, $allowed, true);

        return $color($design['primary'] ?? null) && $color($design['secondary'] ?? null)
            && $text($design['topLeft'] ?? null) && $text($design['bottomRight'] ?? null)
            && $optional($design['format'] ?? null, [...self::FORMATS, ...array_keys(self::RETIRED_FORMATS)])
            && $optional($design['topAlign'] ?? null, ['left', 'center'])
            && $optional($design['bottomAlign'] ?? null, ['left', 'center'])
            && (($design['large'] ?? null) === null || (is_string($design['large']) && preg_match('/^[A-Za-z0-9]{0,2}\z/', $design['large']) === 1));
    }

    /**
     * The flag as an SVG document `$width` pixels wide, exactly as guidon.js `guidonSvg()` writes it. Null for a design
     * that breaks the rules.
     *
     * @param  array<string, mixed>  $design
     */
    public static function svg(array $design, int $width = self::WIDTH, bool $plain = false): ?string
    {
        $elements = self::elements($design, $plain);
        if ($elements === null) {
            return null;
        }

        $height = self::jsRound($width * self::HEIGHT / self::WIDTH);
        $out = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.self::num($height).'" viewBox="0 0 '.self::WIDTH.' '.self::HEIGHT.'">';
        foreach ($elements as $element) {
            $out .= match ($element['kind']) {
                'polygon' => '<polygon points="'.self::points($element['points']).'" fill="'.$element['fill'].'"/>',
                'clipped' => '<clipPath id="guidon-half-'.$element['clipId'].'"><polygon points="'.self::points($element['clip']).'"/></clipPath>'
                    .'<g clip-path="url(#guidon-half-'.$element['clipId'].')">'.self::drawText($element['fit'], $element['fill']).'</g>',
                'text' => self::drawText($element['fit'], $element['fill']),
                'outline' => '<polygon points="'.self::points($element['points']).'" fill="none" stroke="#000000" stroke-opacity="0.25" stroke-width="2" stroke-linejoin="round"/>',
            };
        }

        return $out.'</svg>';
    }

    /**
     * The drawing as shapes in the `0 0 WIDTH HEIGHT` view box, in paint order: `polygon` (points, fill), `text` (a fit
     * and its fill, null fit for an empty text), `clipped` (a text drawn only inside `clip`) and the faint `outline`.
     * Null for a design that breaks the rules.
     *
     * @param  array<string, mixed>  $design
     * @return list<array<string, mixed>>|null
     */
    public static function elements(array $design, bool $plain = false): ?array
    {
        if (! self::isDesign($design)) {
            return null;
        }

        $primary = strtolower($design['primary']);
        $secondary = strtolower($design['secondary']);
        $design = $plain
            ? [...$design, 'topLeft' => '', 'bottomRight' => '', 'large' => '']
            : [...$design, 'topLeft' => strtoupper($design['topLeft']), 'bottomRight' => strtoupper($design['bottomRight']), 'large' => strtoupper($design['large'] ?? '')];

        $format = $design['format'] ?? 'diagonal';
        $format = self::RETIRED_FORMATS[$format] ?? $format;

        $elements = match ($format) {
            'diagonal' => self::diagonal($design, $primary, $secondary),
            'horizontal' => self::horizontal($design, $primary, $secondary),
            'quartered' => self::quartered($design, $primary, $secondary),
            'solid' => self::solid($design, $primary),
        };
        $elements[] = ['kind' => 'outline', 'points' => self::outline()];

        return $elements;
    }

    /**
     * The glyph outlines: `[advance width, SVG path]` per character in font units, y down, baseline at 0.
     *
     * @return array{cap: int, glyphs: array<string, array{0: int, 1: string}>}
     */
    public static function font(): array
    {
        if (self::$font !== null) {
            return self::$font;
        }

        $source = @file_get_contents(dirname(__DIR__, 3).'/resources/js/lib/guidonGlyphs.js');
        if ($source === false
            || preg_match('/^export const CAP_HEIGHT = (\d+);$/m', $source, $cap) !== 1
            || preg_match('/^export const GLYPHS = (\{.*\});$/m', $source, $glyphs) !== 1) {
            throw new RuntimeException('The guidon glyphs could not be read.');
        }

        return self::$font = ['cap' => (int) $cap[1], 'glyphs' => json_decode($glyphs[1], true, 4, JSON_THROW_ON_ERROR)];
    }

    // ── Colors ───────────────────────────────────────────────────────────────────────────────────────────────────

    public static function luminance(string $hex): float
    {
        $channel = function (int $offset) use ($hex) {
            $c = hexdec(substr($hex, $offset, 2)) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(1) + 0.7152 * $channel(3) + 0.0722 * $channel(5);
    }

    public static function contrastRatio(string $a, string $b): float
    {
        $values = [self::luminance($a), self::luminance($b)];

        return (max($values) + 0.05) / (min($values) + 0.05);
    }

    public static function textColorOn(string $hex): string
    {
        return self::contrastRatio($hex, '#ffffff') >= self::contrastRatio($hex, '#000000') ? '#ffffff' : '#000000';
    }

    public static function oppositeOn(string $background, string $other): string
    {
        return self::contrastRatio($background, $other) >= self::MIN_PAIR_CONTRAST ? $other : self::textColorOn($background);
    }

    // ── Layout ───────────────────────────────────────────────────────────────────────────────────────────────────

    private static function flagRight(float $y): float
    {
        return self::WIDTH - self::NOTCH + abs($y - self::HEIGHT / 2);
    }

    private static function diagonalX(float $y): float
    {
        return self::WIDTH - ($y * self::WIDTH) / self::HEIGHT;
    }

    /** @return array{top: float, bottom: float, lo: \Closure, hi: \Closure} */
    private static function region(float $top, float $bottom, ?\Closure $lo = null, ?\Closure $hi = null): array
    {
        $lo ??= fn () => 0;
        $hi ??= fn () => INF;

        return ['top' => $top, 'bottom' => $bottom, 'lo' => $lo, 'hi' => fn (float $y) => min($hi($y), self::flagRight($y))];
    }

    /** @return array{top: float, bottom: float, lo: \Closure, hi: \Closure} */
    private static function regionOf(string $name): array
    {
        if (self::$regions === null) {
            $h = self::HEIGHT;
            $split = fn () => self::quarterSplit();
            $diagonal = fn (float $y) => self::diagonalX($y);
            self::$regions = [
                'flag' => self::region(0, $h),
                'topHalf' => self::region(0, $h / 2),
                'bottomHalf' => self::region($h / 2, $h),
                'diagonalTop' => self::region(0, $h, fn () => 0, $diagonal),
                'diagonalBottom' => self::region(0, $h, $diagonal),
                'quarterTopLeft' => self::region(0, $h / 2, fn () => 0, $split),
                'quarterTopRight' => self::region(0, $h / 2, $split),
                'quarterBottomRight' => self::region($h / 2, $h, $split),
                'leftColumn' => self::region(0, $h, fn () => 0, $split),
            ];
        }

        return self::$regions[$name];
    }

    private static function textWidth(string $text): float
    {
        $glyphs = self::font()['glyphs'];
        $sum = 0;
        foreach (str_split($text) as $c) {
            $sum += $glyphs[$c][0] ?? 0;
        }

        return $sum;
    }

    /** @return array{minX: float, minY: float, maxX: float, maxY: float}|null */
    private static function glyphBox(string $c): ?array
    {
        if (array_key_exists($c, self::$boxes)) {
            return self::$boxes[$c];
        }

        $box = ['minX' => INF, 'minY' => INF, 'maxX' => -INF, 'maxY' => -INF];
        $x = 0;
        $y = 0;
        $take = function () use (&$box, &$x, &$y) {
            $box['minX'] = min($box['minX'], $x);
            $box['maxX'] = max($box['maxX'], $x);
            $box['minY'] = min($box['minY'], $y);
            $box['maxY'] = max($box['maxY'], $y);
        };
        preg_match_all('/([MLQHVZ])([^MLQHVZ]*)/', self::font()['glyphs'][$c][1] ?? '', $commands, PREG_SET_ORDER);
        foreach ($commands as [, $cmd, $args]) {
            $n = trim($args) === '' ? [] : array_map('floatval', preg_split('/[\s,]+/', trim($args)));
            if ($cmd === 'H') {
                foreach ($n as $v) {
                    $x = $v;
                    $take();
                }
            } elseif ($cmd === 'V') {
                foreach ($n as $v) {
                    $y = $v;
                    $take();
                }
            } else {
                for ($i = 0; $i + 1 < count($n); $i += 2) {
                    $x = $n[$i];
                    $y = $n[$i + 1];
                    $take();
                }
            }
        }

        return self::$boxes[$c] = $box['minX'] === INF ? null : $box;
    }

    /** @return array{minX: float, minY: float, maxX: float, maxY: float}|null */
    private static function inkBox(string $text): ?array
    {
        $glyphs = self::font()['glyphs'];
        $advance = 0;
        $box = null;
        foreach (str_split($text) as $c) {
            $g = self::glyphBox($c);
            if ($g !== null) {
                $box ??= ['minX' => INF, 'minY' => INF, 'maxX' => -INF, 'maxY' => -INF];
                $box['minX'] = min($box['minX'], $advance + $g['minX']);
                $box['maxX'] = max($box['maxX'], $advance + $g['maxX']);
                $box['minY'] = min($box['minY'], $g['minY']);
                $box['maxY'] = max($box['maxY'], $g['maxY']);
            }
            $advance += $glyphs[$c][0] ?? 0;
        }

        return $box;
    }

    /**
     * @param  array{top: float, bottom: float, lo: \Closure, hi: \Closure}  $r
     * @return array{0: float, 1: float}|null
     */
    private static function usableSpan(array $r, float $y0, float $y1, float $pad = self::EDGE_PAD): ?array
    {
        $top = $y0 - $pad;
        $bottom = $y1 + $pad;
        if ($top < $r['top'] || $bottom > $r['bottom']) {
            return null;
        }
        $ys = [$top, $bottom];
        for ($y = ceil($top); $y < $bottom; $y += 0.5) {
            $ys[] = $y;
        }
        if ($top < self::HEIGHT / 2 && $bottom > self::HEIGHT / 2) {
            $ys[] = self::HEIGHT / 2;
        }
        $lo = max(array_map($r['lo'], $ys)) + $pad;
        $hi = min(array_map($r['hi'], $ys)) - $pad;

        return $hi > $lo ? [$lo, $hi] : null;
    }

    /**
     * @param  array<string, mixed>  $o  x, y, cap, maxWidth, mode, region, pad
     * @return array{text: string, scale: float, left: float, baseline: float, box: array{y0: float, y1: float, x0: float, x1: float}}|null
     */
    private static function fitText(string $text, array $o): ?array
    {
        $ink = self::inkBox($text);
        if ($ink === null) {
            return null;
        }
        $capHeight = self::font()['cap'];
        $x = $o['x'] ?? 0;
        $mode = $o['mode'] ?? 'start';
        $pad = $o['pad'] ?? self::TEXT_PAD;
        $maxWidth = $o['maxWidth'] ?? INF;
        $region = $o['region'];

        for ($shrink = min($o['cap'] / $capHeight, $maxWidth / self::textWidth($text)); $shrink > 0.001; $shrink *= 0.98) {
            $scale = self::roundTo($shrink, 4);
            $baseline = self::roundTo($o['y'] + ($capHeight * $scale) / 2, 2);
            $box = ['y0' => $baseline + $ink['minY'] * $scale, 'y1' => $baseline + $ink['maxY'] * $scale];
            $span = self::usableSpan($region, $box['y0'], $box['y1'], $pad);
            if ($span === null) {
                continue;
            }
            $middle = (($ink['minX'] + $ink['maxX']) / 2) * $scale;
            $left = self::roundTo(match ($mode) {
                'start' => max($x, $span[0]) - $ink['minX'] * $scale,
                'axis' => $x - $middle,
                default => ($span[0] + $span[1]) / 2 - $middle,
            }, 2);
            $box['x0'] = $left + $ink['minX'] * $scale;
            $box['x1'] = $left + $ink['maxX'] * $scale;
            if ($box['x0'] >= $span[0] - 1e-9 && $box['x1'] <= $span[1] + 1e-9) {
                return ['text' => $text, 'scale' => $scale, 'left' => $left, 'baseline' => $baseline, 'box' => $box];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $topOptions
     * @param  array<string, mixed>  $bottomOptions
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private static function fitPair(string $top, string $bottom, array $topOptions, array $bottomOptions, ?string $align = null): array
    {
        $a = self::fitText($top, $topOptions);
        $b = self::fitText($bottom, $bottomOptions);
        $single = strlen(trim($top)) === 1 && strlen(trim($bottom)) === 1;
        $same = fn (array $p, array $q) => abs($p['scale'] - $q['scale']) < 1e-4;
        $capHeight = self::font()['cap'];

        for ($pass = 0; $pass < 8 && $a !== null && $b !== null; $pass++) {
            $cap = $capHeight * min($a['scale'], $b['scale']);
            $topAt = [...$topOptions, 'cap' => min($topOptions['cap'], $cap)];
            $bottomAt = [...$bottomOptions, 'cap' => min($bottomOptions['cap'], $cap)];
            if ($align === 'column' && $single) {
                $wider = $a['box']['x1'] - $a['box']['x0'] >= $b['box']['x1'] - $b['box']['x0'] ? $a : $b;
                $axis = ($wider['box']['x0'] + $wider['box']['x1']) / 2;
                $topAt = [...$topAt, 'x' => $axis, 'mode' => 'axis'];
                $bottomAt = [...$bottomAt, 'x' => $axis, 'mode' => 'axis'];
            } elseif ($align === 'column') {
                $x = max($a['box']['x0'], $b['box']['x0']);
                $topAt = [...$topAt, 'x' => $x];
                $bottomAt = [...$bottomAt, 'x' => $x];
            }
            $nextA = self::fitText($top, $topAt);
            $nextB = self::fitText($bottom, $bottomAt);
            $lined = $align !== 'column' || $single || ($nextA !== null && $nextB !== null && abs($nextA['box']['x0'] - $nextB['box']['x0']) < 0.05);
            $settled = $nextA !== null && $nextB !== null && $same($nextA, $nextB) && $same($nextA, $a) && $same($nextB, $b) && $lined;
            [$a, $b] = [$nextA, $nextB];
            if ($settled) {
                break;
            }
        }

        return [$a, $b];
    }

    /**
     * @param  array<string, mixed>|null  $place  width and region, for a large character centered in a region
     * @return array<string, mixed>|null
     */
    private static function largeFit(string $text, ?array $place = null): ?array
    {
        if ($text === '') {
            return null;
        }
        $cap = self::jsRound(self::HEIGHT * 0.68);

        return $place !== null
            ? self::fitText($text, ['y' => self::HEIGHT / 2, 'cap' => $cap, 'maxWidth' => $place['width'], 'mode' => 'span', 'region' => $place['region'], 'pad' => self::EDGE_PAD])
            : self::fitText($text, ['x' => self::LARGE_LEFT, 'y' => self::HEIGHT / 2, 'cap' => $cap, 'maxWidth' => self::LARGE_RIGHT - self::LARGE_LEFT, 'region' => self::regionOf('flag'), 'pad' => self::EDGE_PAD]);
    }

    /** @param  array<string, mixed>  $fit */
    private static function besideLarge(array $fit): float
    {
        return max(self::TEXT_COLUMN, self::jsRound($fit['box']['x1'] + self::LARGE_GAP));
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string, mixed>|null}
     */
    private static function halfFits(array $design): array
    {
        $top = ['y' => self::HEIGHT / 4, 'cap' => self::HALF_CAP, 'region' => self::regionOf('topHalf')];
        $bottom = ['y' => (self::HEIGHT * 3) / 4, 'cap' => self::HALF_CAP, 'region' => self::regionOf('bottomHalf')];
        $large = self::largeFit($design['large']);
        if ($large !== null) {
            $x = self::besideLarge($large);

            return [$large, ...self::fitPair($design['topLeft'], $design['bottomRight'], [...$top, 'x' => $x], [...$bottom, 'x' => $x], 'column')];
        }
        $place = fn (array $options, ?string $align) => $align === 'center' ? [...$options, 'mode' => 'span'] : [...$options, 'x' => self::HALF_LEFT];

        return [null, ...self::fitPair($design['topLeft'], $design['bottomRight'], $place($top, $design['topAlign'] ?? null), $place($bottom, $design['bottomAlign'] ?? null))];
    }

    /**
     * The large character drawn once per half, clipped to it, in each half's fill.
     *
     * @param  array<string, mixed>|null  $fit
     * @param  list<array{points: list<array{0: float, 1: float}>, fill: string}>  $halves
     * @return list<array<string, mixed>>
     */
    private static function largeChar(?array $fit, array $halves): array
    {
        if ($fit === null) {
            return [];
        }
        $out = [];
        foreach ($halves as $i => $half) {
            $out[] = ['kind' => 'clipped', 'clipId' => $i, 'clip' => $half['points'], 'fit' => $fit, 'fill' => $half['fill']];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function polygon(array $points, string $fill): array
    {
        return ['kind' => 'polygon', 'points' => $points, 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private static function text(?array $fit, string $fill): array
    {
        return ['kind' => 'text', 'fit' => $fit, 'fill' => $fill];
    }

    /** @return list<array{0: float, 1: float}> */
    private static function outline(): array
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;

        return [[0, 0], [$w, 0], [$w - self::NOTCH, $h / 2], [$w, $h], [0, $h]];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return list<array<string, mixed>>
     */
    private static function diagonal(array $design, string $primary, string $secondary): array
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;
        $topLeft = [[0, 0], [$w, 0], [0, $h]];
        $bottomRight = [[0, $h], [$w, 0], [$w - self::NOTCH, $h / 2], [$w, $h]];
        $shapes = [self::polygon($topLeft, $primary), self::polygon($bottomRight, $secondary)];

        if ($design['large'] === '') {
            [$top, $bottom] = self::fitPair(
                $design['topLeft'],
                $design['bottomRight'],
                ['x' => 80, 'y' => 72, 'cap' => 70, 'maxWidth' => 150, 'mode' => 'axis', 'region' => self::regionOf('diagonalTop')],
                ['x' => 172, 'y' => 160, 'cap' => 80, 'maxWidth' => 110, 'mode' => 'axis', 'region' => self::regionOf('diagonalBottom')],
            );

            return [...$shapes, self::text($top, self::oppositeOn($primary, $secondary)), self::text($bottom, self::oppositeOn($secondary, $primary))];
        }

        $large = self::largeFit($design['large']);
        $x = self::besideLarge($large);
        [$top, $bottom] = self::fitPair(
            $design['topLeft'],
            $design['bottomRight'],
            ['x' => $x, 'y' => 44, 'cap' => 48, 'region' => self::regionOf('diagonalTop')],
            ['x' => $x, 'y' => 172, 'cap' => 48, 'region' => self::regionOf('diagonalBottom')],
            'column',
        );

        return [
            ...$shapes,
            ...self::largeChar($large, [
                ['points' => $topLeft, 'fill' => self::oppositeOn($primary, $secondary)],
                ['points' => $bottomRight, 'fill' => self::oppositeOn($secondary, $primary)],
            ]),
            self::text($top, self::oppositeOn($primary, $secondary)),
            self::text($bottom, self::oppositeOn($secondary, $primary)),
        ];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return list<array<string, mixed>>
     */
    private static function horizontal(array $design, string $primary, string $secondary): array
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;
        $top = [[0, 0], [$w, 0], [$w - self::NOTCH, $h / 2], [0, $h / 2]];
        $bottom = [[0, $h / 2], [$w - self::NOTCH, $h / 2], [$w, $h], [0, $h]];
        [$large, $topText, $bottomText] = self::halfFits($design);

        return [
            self::polygon($top, $primary),
            self::polygon($bottom, $secondary),
            ...self::largeChar($large, [
                ['points' => $top, 'fill' => self::oppositeOn($primary, $secondary)],
                ['points' => $bottom, 'fill' => self::oppositeOn($secondary, $primary)],
            ]),
            self::text($topText, self::oppositeOn($primary, $secondary)),
            self::text($bottomText, self::oppositeOn($secondary, $primary)),
        ];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return list<array<string, mixed>>
     */
    private static function solid(array $design, string $primary): array
    {
        $fill = self::textColorOn($primary);
        [$large, $topText, $bottomText] = self::halfFits($design);

        return [
            self::polygon(self::outline(), $primary),
            ...self::largeChar($large, [['points' => self::outline(), 'fill' => $fill]]),
            self::text($topText, $fill),
            self::text($bottomText, $fill),
        ];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return list<array<string, mixed>>
     */
    private static function quartered(array $design, string $primary, string $secondary): array
    {
        $w = self::WIDTH;
        $h = self::HEIGHT;
        $s = self::quarterSplit();
        $quarters = [
            'topLeft' => [[0, 0], [$s, 0], [$s, $h / 2], [0, $h / 2]],
            'topRight' => [[$s, 0], [$w, 0], [$w - self::NOTCH, $h / 2], [$s, $h / 2]],
            'bottomLeft' => [[0, $h / 2], [$s, $h / 2], [$s, $h], [0, $h]],
            'bottomRight' => [[$s, $h / 2], [$w - self::NOTCH, $h / 2], [$w, $h], [$s, $h]],
        ];
        $shapes = [
            self::polygon($quarters['topLeft'], $primary),
            self::polygon($quarters['topRight'], $secondary),
            self::polygon($quarters['bottomLeft'], $secondary),
            self::polygon($quarters['bottomRight'], $primary),
        ];
        $top = ['y' => $h / 4, 'cap' => self::QUARTER_CAP];
        $bottom = ['y' => ($h * 3) / 4, 'cap' => self::QUARTER_CAP];

        if ($design['large'] === '') {
            $place = fn (array $options, ?string $align, float $from) => $align === 'center' ? [...$options, 'mode' => 'span'] : [...$options, 'x' => $from];
            [$topText, $bottomText] = self::fitPair(
                $design['topLeft'],
                $design['bottomRight'],
                $place([...$top, 'region' => self::regionOf('quarterTopLeft')], $design['topAlign'] ?? null, self::QUARTER_PAD),
                $place([...$bottom, 'region' => self::regionOf('quarterBottomRight')], $design['bottomAlign'] ?? null, $s + self::QUARTER_PAD),
            );

            return [...$shapes, self::text($topText, self::oppositeOn($primary, $secondary)), self::text($bottomText, self::oppositeOn($primary, $secondary))];
        }

        $large = self::largeFit($design['large'], ['width' => $s - 2 * self::QUARTER_PAD, 'region' => self::regionOf('leftColumn')]);
        $x = $s + self::QUARTER_PAD;
        [$topText, $bottomText] = self::fitPair(
            $design['topLeft'],
            $design['bottomRight'],
            [...$top, 'x' => $x, 'region' => self::regionOf('quarterTopRight')],
            [...$bottom, 'x' => $x, 'region' => self::regionOf('quarterBottomRight')],
            'column',
        );

        return [
            ...$shapes,
            ...self::largeChar($large, [
                ['points' => $quarters['topLeft'], 'fill' => self::oppositeOn($primary, $secondary)],
                ['points' => $quarters['bottomLeft'], 'fill' => self::oppositeOn($secondary, $primary)],
            ]),
            self::text($topText, self::oppositeOn($secondary, $primary)),
            self::text($bottomText, self::oppositeOn($primary, $secondary)),
        ];
    }

    // ── Writing ──────────────────────────────────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>|null  $fit */
    private static function drawText(?array $fit, string $fill): string
    {
        if ($fit === null) {
            return '';
        }
        $glyphs = self::font()['glyphs'];
        $advance = 0;
        $paths = '';
        foreach (str_split($fit['text']) as $c) {
            [$width, $d] = $glyphs[$c];
            if ($d !== '') {
                $paths .= '<path transform="translate('.$advance.')" d="'.$d.'"/>';
            }
            $advance += $width;
        }

        return '<g data-text="'.htmlspecialchars($fit['text'], ENT_QUOTES | ENT_XML1).'" data-cap="'.self::num(self::jsRound(self::font()['cap'] * $fit['scale'])).'" fill="'.$fill.'"'
            .' transform="translate('.self::num($fit['left']).' '.self::num($fit['baseline']).') scale('.self::num($fit['scale']).')">'.$paths.'</g>';
    }

    /** @param  list<array{0: float, 1: float}>  $points */
    private static function points(array $points): string
    {
        return implode(' ', array_map(fn (array $p) => self::num($p[0]).','.self::num($p[1]), $points));
    }

    /** A number as JavaScript writes it in a template string: the shortest form that reads back the same. */
    public static function num(float|int $value): string
    {
        if ($value == 0) {
            return '0';
        }
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return (string) (int) $value;
        }

        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    /** JavaScript's `Math.round`: halves round up, toward positive infinity. */
    public static function jsRound(float $value): float
    {
        $floor = floor($value);

        return $value - $floor >= 0.5 ? $floor + 1 : $floor;
    }

    private static function roundTo(float $n, int $places): float
    {
        $factor = 10 ** $places;

        return self::jsRound($n * $factor) / $factor;
    }
}
