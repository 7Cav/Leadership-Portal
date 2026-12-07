<?php

namespace App\Commands\Units;

use App\Authorization\ScopeResolver;
use App\Integration\Wiki\WikiApi;
use App\Integration\Wiki\WikiUnavailable;
use App\Models\Unit;
use App\Models\UnitPatch;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitPatchRepository;
use App\Repositories\UnitRepository;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The one-time import of the patches the wiki already shows (#757), so dozens of sections start with theirs without
 * anyone uploading. Admins only, run from the console (`portal:import-wiki-patches`).
 *
 * For each company it reads the company's wiki page (`Charlie_Company_C/2-7`, from the letter and the designation) and
 * ties a row of its order of battle to each unit of the company: the company, its platoons and its sections. A row is
 * the unit's when one of its images is named after the unit's designation (`1-1-C-2-7_1026.png` for `1/1/C/2-7`), or
 * else when the row names the unit's nickname. A unit two rows claim is left unmatched rather than guessed.
 *
 * Every image goes through the same door as an upload ({@see SaveUnitPatchHandler}, so {@see PatchImage}'s checks and
 * the redraw), audited as `unit.patch_imported` with the Admin as actor. Only wiki images are fetched
 * ({@see WikiApi::imagePath()}). A unit that already has a patch keeps it unless `$replace`.
 */
class ImportWikiPatchesHandler
{
    private const LETTERS = [
        'A' => 'Alpha', 'B' => 'Bravo', 'C' => 'Charlie', 'D' => 'Delta', 'E' => 'Echo', 'F' => 'Foxtrot', 'G' => 'Golf',
        'H' => 'Hotel', 'I' => 'India', 'J' => 'Juliett', 'K' => 'Kilo', 'L' => 'Lima', 'M' => 'Mike', 'N' => 'November',
        'O' => 'Oscar', 'P' => 'Papa', 'Q' => 'Quebec', 'R' => 'Romeo', 'S' => 'Sierra', 'T' => 'Tango', 'U' => 'Uniform',
        'V' => 'Victor', 'W' => 'Whiskey', 'X' => 'X-ray', 'Y' => 'Yankee', 'Z' => 'Zulu',
    ];

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly UnitPatchRepository $patches,
        private readonly SaveUnitPatchHandler $save,
        private readonly WikiApi $wiki,
    ) {}

    public function handle(User $actor, bool $replace = false, bool $dryRun = false): WikiPatchImportResult
    {
        if (! $this->scope->isAdmin($actor)) {
            throw new AuthorizationException('Only an Admin may import the wiki patches.');
        }

        $result = new WikiPatchImportResult;
        $companies = $this->units->tree()->filter(fn (Unit $unit) => $unit->type === UnitType::Company && $unit->callsign !== null);

        foreach ($companies as $company) {
            $title = self::pageTitle((string) $company->callsign);
            $units = $this->units->lineSubtree($company)->filter(fn (Unit $unit) => $unit->callsign !== null && $unit->type !== UnitType::Group);
            if ($title === null) {
                foreach ($units as $unit) {
                    $result->unmatched[] = (string) $unit->callsign;
                }

                continue;
            }

            try {
                $rows = self::rows($this->wiki->page($title));
            } catch (WikiUnavailable $e) {
                foreach ($units as $unit) {
                    $result->failed[(string) $unit->callsign] = $e->getMessage();
                }

                continue;
            }

            foreach ($units as $unit) {
                $designation = (string) $unit->callsign;
                $url = self::imageFor($unit, $rows);
                if ($url === null) {
                    $result->unmatched[] = $designation;

                    continue;
                }
                if (! $replace && $this->patches->find($unit->id) !== null) {
                    $result->kept[] = $designation;

                    continue;
                }
                if ($dryRun) {
                    $result->imported[] = $designation;

                    continue;
                }

                try {
                    $this->save->handle($actor, new SaveUnitPatch($unit->id, $this->wiki->image($url), UnitPatch::SOURCE_WIKI, 'https://wiki.7cav.us'.WikiApi::imagePath($url)));
                    $result->imported[] = $designation;
                } catch (WikiUnavailable|InvalidPatchException $e) {
                    $result->failed[$designation] = $e->getMessage();
                }
            }
        }

        return $result;
    }

    /** The wiki page of a company (`C/2-7` is `Charlie_Company_C/2-7`), or null for a designation that is not one. */
    public static function pageTitle(string $designation): ?string
    {
        if (preg_match('#^([A-Z])/([A-Za-z0-9]+(?:-[A-Za-z0-9]+)*)\z#', $designation, $m) !== 1) {
            return null;
        }

        return self::LETTERS[$m[1]].'_Company_'.$m[1].'/'.$m[2];
    }

    /**
     * Each table row of the page: its text and the wiki images in it.
     *
     * @return list<array{text: string, images: list<string>}>
     */
    public static function rows(string $html): array
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $rows = [];
        foreach ((new DOMXPath($doc))->query('//tr') ?: [] as $tr) {
            if (! $tr instanceof DOMElement) {
                continue;
            }
            $images = [];
            foreach ($tr->getElementsByTagName('img') as $img) {
                $src = $img->getAttribute('src');
                if (WikiApi::imagePath($src) !== null) {
                    $images[] = $src;
                }
            }
            if ($images !== []) {
                // Cell by cell, so the words of two cells never run together ("Bravo Section" "Dark Horse").
                $cells = [];
                foreach ($tr->childNodes as $cell) {
                    $cells[] = $cell->textContent;
                }
                $rows[] = ['text' => trim(preg_replace('/\s+/u', ' ', implode(' ', $cells)) ?? ''), 'images' => $images];
            }
        }

        return $rows;
    }

    /**
     * The image of the row that is the unit's: by a file named after its designation, else by its nickname. Null when
     * no row is, or two different images would be.
     *
     * @param  list<array{text: string, images: list<string>}>  $rows
     */
    public static function imageFor(Unit $unit, array $rows): ?string
    {
        $token = str_replace('/', '-', (string) $unit->callsign);
        $byName = [];
        foreach ($rows as $row) {
            foreach ($row['images'] as $src) {
                $file = basename((string) WikiApi::imagePath($src));
                if (preg_match('/(?<![A-Za-z0-9-])'.preg_quote($token, '/').'(?![A-Za-z0-9-])/i', $file) === 1) {
                    $byName[$src] = true;
                }
            }
        }
        if (count($byName) === 1) {
            return array_key_first($byName);
        }
        if (count($byName) > 1) {
            return null;
        }

        $label = trim((string) $unit->label);
        if ($label === '') {
            return null;
        }
        $byLabel = [];
        foreach ($rows as $row) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($label, '/').'(?![\p{L}\p{N}])/iu', $row['text']) === 1) {
                $byLabel[$row['images'][0]] = true;
            }
        }

        return count($byLabel) === 1 ? array_key_first($byLabel) : null;
    }
}
