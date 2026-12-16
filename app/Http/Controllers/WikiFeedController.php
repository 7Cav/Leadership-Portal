<?php

namespace App\Http\Controllers;

use App\Commands\Units\GuidonImage;
use App\Milpac\WikiOrbat;
use App\Models\Unit;
use App\Repositories\UnitGuidonRepository;
use App\Repositories\UnitRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * What the wiki shows from the portal (#888), beside the unit patch (#757): a unit's guidon as a PNG and a company's,
 * platoon's or section's order of battle, as JSON for a wiki template to read and as a wikitext table to paste.
 *
 * Public and read-only like the patch, and only while `WIKI_FEED_ENABLED` is on: otherwise every address here is a
 * 404. The order of battle carries only what the milpacs already show ({@see WikiOrbat}). Each answer is cached here
 * and may be cached by the wiki and browsers; the routes skip the session middleware, so no cookie is set.
 */
final class WikiFeedController extends Controller
{
    /** How long the wiki or a browser may reuse an answer before asking again. */
    private const MAX_AGE_SECONDS = 900;

    /** How long a built order of battle is kept here. A roster change shows on the wiki within this and the above. */
    private const ORBAT_CACHE_SECONDS = 300;

    /** A drawn guidon depends only on its design, so it is kept for a day. */
    private const GUIDON_CACHE_SECONDS = 86400;

    public function __construct(private readonly UnitRepository $units) {}

    /** The unit's guidon, or the nearest one above it, 300 pixels wide; 404 when there is none. */
    public function guidon(Request $request, int $unit, UnitGuidonRepository $guidons): Response
    {
        $found = $this->enabledUnit($unit);
        $design = $guidons->designsFor([$found], inherit: true)[$found->id] ?? null;
        abort_if($design === null, 404);

        $key = sha1(GuidonImage::LAYOUT.'|'.json_encode($design));
        $png = Cache::remember('wiki-guidon:'.$key, self::GUIDON_CACHE_SECONDS, fn () => base64_encode(GuidonImage::png($design)));

        return $this->cacheable($request, response()->make(base64_decode($png), 200, [
            'Content-Type' => 'image/png',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Content-Disposition' => 'inline; filename="guidon.png"',
        ]), $key);
    }

    /** The order of battle as JSON: `{unit, rows}` ({@see WikiOrbat::of()}). */
    public function orbat(Request $request, int $unit, WikiOrbat $orbat): Response
    {
        $data = $this->orbatOf($unit, $orbat);

        return $this->cacheable($request, response()->make(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Access-Control-Allow-Origin' => '*',
        ]), sha1(json_encode($data)));
    }

    /** The order of battle as a wikitext table, for a page that does not read JSON. */
    public function orbatWikitext(Request $request, int $unit, WikiOrbat $orbat): Response
    {
        $text = self::wikitext($this->orbatOf($unit, $orbat));

        return $this->cacheable($request, response()->make($text, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Access-Control-Allow-Origin' => '*',
        ]), sha1($text));
    }

    /**
     * The rows as a wikitable: Element, Callsign, Billet, Rank, Name. Every value is plain text, wrapped in `<nowiki>`
     * when it holds a character the wiki would read as markup.
     *
     * @param  array{unit: array<string, mixed>, rows: list<array<string, mixed>>}  $orbat
     */
    public static function wikitext(array $orbat): string
    {
        $lines = ['{| class="wikitable portal-orbat"', '! Element !! Callsign !! Billet !! Rank !! Name'];
        $previous = null;
        foreach ($orbat['rows'] as $row) {
            $element = $row['designation'].'|'.$row['element'];
            $first = $element !== $previous;
            $previous = $element;
            $lines[] = '|-';
            $lines[] = '| '.implode(' || ', [
                $first ? self::cell(trim($row['element'].($row['designation'] !== '' ? ' ('.$row['designation'].')' : ''))) : '',
                $first ? self::cell($row['nickname']) : '',
                self::cell($row['billet']),
                $row['vacant'] ? "''Vacant''" : self::cell($row['rank']),
                self::cell($row['name']),
            ]);
        }
        $lines[] = '|}';

        return implode("\n", $lines)."\n";
    }

    private static function cell(?string $value): string
    {
        $value = trim(str_replace(["\r", "\n"], ' ', (string) $value));
        if ($value === '') {
            return '';
        }

        return preg_match('/[\[\]{}|<>=\'~&#*:;_]/', $value) === 1
            ? '<nowiki>'.htmlspecialchars($value, ENT_QUOTES | ENT_HTML5).'</nowiki>'
            : $value;
    }

    /** @return array{unit: array<string, mixed>, rows: list<array<string, mixed>>} */
    private function orbatOf(int $unit, WikiOrbat $orbat): array
    {
        $found = $this->enabledUnit($unit);
        abort_unless(in_array($found->type, WikiOrbat::TYPES, true), 404);

        return Cache::remember('wiki-orbat:'.$found->id, self::ORBAT_CACHE_SECONDS, fn () => $orbat->of($found));
    }

    /** The active line unit `$id`, or a 404, which is also every answer while the feed is off. */
    private function enabledUnit(int $id): Unit
    {
        abort_unless((bool) config('portal.wiki_feed'), 404);
        $found = $this->units->findActive($id);
        abort_if($found === null || ! $found->isLine(), 404);

        return $found;
    }

    private function cacheable(Request $request, Response $response, string $etag): Response
    {
        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            // The security headers default to same-origin; these are meant to be shown by the wiki.
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'X-Robots-Tag' => 'noindex',
        ]);
        $response->setPublic()->setMaxAge(self::MAX_AGE_SECONDS)->setEtag($etag);
        $response->isNotModified($request);

        return $response;
    }
}
