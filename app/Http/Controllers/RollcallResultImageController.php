<?php

namespace App\Http\Controllers;

use App\Kpi\AutoExcused;
use App\Loa\LoaCoverage;
use App\Models\UnitType;
use App\Repositories\UnitRepository;
use App\Rollcall\ResultImage;
use App\Rollcall\ResultRows;
use App\Rollcall\RollcallRoster;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The live roll call result images (#641): one trooper's Signed RC or Attended SP mark for a section's week as a small
 * PNG, which the roll call BBCode embeds by URL in that trooper's row so the forum post shows their latest mark without
 * being pasted again.
 *
 * Public by design: the forum fetches the image with no portal login, so the unit's secret `rollcall_image_token` in the
 * URL is the key. It shows only what the BBCode post already carries (the mark), and answers 404 for anything it does
 * not recognise, a trooper who is not on that section's roll call for the week included, so a guess learns nothing.
 * Read-only; the route skips the session middleware, so the response sets no cookie and a cache may keep it.
 */
final class RollcallResultImageController extends Controller
{
    /** How long a browser or the forum's image cache may reuse an image before asking again. */
    private const MAX_AGE_SECONDS = 60;

    public function __construct(
        private readonly UnitRepository $units,
        private readonly RollcallRoster $roster,
        private readonly LoaCoverage $loaCoverage,
        private readonly AutoExcused $autoExcused,
    ) {}

    public function show(Request $request, string $token, string $week, string $kind, string $trooper): Response
    {
        $section = $this->units->findByRollcallImageToken($token);
        abort_unless($section?->type === UnitType::Section && isset(ResultImage::KINDS[$kind]), 404);

        $weekStart = $this->weekStart($week);
        abort_if($weekStart === null || $weekStart->greaterThan(WeekOf::start(CarbonImmutable::now())), 404);

        $row = collect($this->roster->forWeek($section, $weekStart)->troopers)->firstWhere('id', (int) $trooper);
        abort_if($row === null, 404);

        $marks = ResultRows::marks([
            ...$row,
            'locked' => $this->loaCoverage->forTroopers([$row['id']], $weekStart)[$row['id']]->isCovered(),
            'excused' => $this->autoExcused->forTroopers([$row['id']], $weekStart)[$row['id']] ?? null,
        ]);

        $response = response()->make(ResultImage::render($kind, $marks[$kind]), 200, [
            'Content-Type' => 'image/png',
            // The security headers default to same-origin; this one is meant to be embedded by the forum.
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'X-Robots-Tag' => 'noindex',
            'Content-Disposition' => 'inline; filename="rollcall-'.$kind.'.png"',
        ]);
        $response->setPublic()->setMaxAge(self::MAX_AGE_SECONDS)->setEtag(md5(ResultImage::LAYOUT.$kind.$marks[$kind]));
        $response->isNotModified($request);

        return $response;
    }

    private function weekStart(string $week): ?CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $week, 'UTC');

        return $date !== false && $date->toDateString() === $week ? WeekOf::start($date) : null;
    }
}
