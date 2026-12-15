<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\PageAccess;
use App\Http\Controllers\Controller;
use App\Rollcall\MakeupDiscrepancies;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Make-up checks (#661): the make-ups leaders marked by hand, against what the game servers saw, per
 * trooper and per leader ({@see MakeupDiscrepancies}). Admin-only like the audit log (AD-6), read-only, so there is no
 * Command. Nothing on the roll call points here: leaders see only the hint on their own rows.
 */
class MakeupChecksController extends Controller
{
    /** How many Cav weeks back the page may reach; the default is the first. */
    public const SPANS = [12, 4, 26];

    public function __construct(
        private readonly MakeupDiscrepancies $discrepancies,
        private readonly PageAccess $pages,
    ) {}

    public function index(Request $request): Response
    {
        $this->pages->adminSetting($request->user(), 'Only an Admin may review make-up checks.')->orAbort();

        $validated = $request->validate(['weeks' => ['nullable', 'integer', 'in:'.implode(',', self::SPANS)]]);
        $weeks = (int) ($validated['weeks'] ?? self::SPANS[0]);

        return Inertia::render('Settings/MakeupChecks', [
            ...$this->discrepancies->lastWeeks($weeks),
            'weeks' => $weeks,
            'spans' => self::SPANS,
        ]);
    }
}
