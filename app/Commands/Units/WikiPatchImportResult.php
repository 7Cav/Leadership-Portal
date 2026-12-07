<?php

namespace App\Commands\Units;

/**
 * What the wiki patch import did (#757), unit by unit, keyed by designation: `imported`, `kept` (the unit already
 * had a patch and nothing was replaced), `unmatched` (no row of its company's order of battle could be tied to it),
 * and `failed` (with why: the page or image could not be read, or the image was refused).
 */
final class WikiPatchImportResult
{
    /** @var list<string> */
    public array $imported = [];

    /** @var list<string> */
    public array $kept = [];

    /** @var list<string> */
    public array $unmatched = [];

    /** @var array<string, string> */
    public array $failed = [];
}
