<?php

namespace App\Rollcall;

use App\Models\Unit;
use Carbon\CarbonInterface;

/**
 * Where a section's live roll call result images for one week live (#641): one image per trooper and kind, at
 * `{rc|sp}/{trooper id}.png` under each address here. A template prints them as `{{rc_image}}` and `{{sp_image}}` in a
 * trooper's row; the browser adds the trooper's id (`resources/js/lib/rollcallBbcode.js`). One place, so the roll call
 * page and the template editor's preview of a real section send the same addresses. The unit's secret token in each is
 * what lets the forum load it without a login.
 */
final class ResultImageUrls
{
    /**
     * @return array{rc: string, sp: string} each ending in a slash
     */
    public static function for(Unit $section, CarbonInterface $weekStart): array
    {
        $base = url("/rollcall-images/{$section->rollcall_image_token}/{$weekStart->toDateString()}");

        return ['rc' => "{$base}/rc/", 'sp' => "{$base}/sp/"];
    }
}
