<?php

use App\Models\Course;
use App\Models\Trooper;
use App\Models\TrooperCourse;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../StaffPractices/fixture.php';

// The CSV downloads of the roster, the readiness matrix and a week's roll-up: each answers exactly as its page does for
// the viewer, and holds the page's own rows.

beforeEach(function () {
    $this->tree = staffPracticeTree();
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 20:00:00', 'UTC'));
});

/** @return list<list<string>> */
function csvRows(string $body): array
{
    $lines = preg_split('/\r?\n/', trim(ltrim($body, "\u{FEFF}")));

    return array_map(fn (string $line) => str_getcsv($line, escape: ''), $lines);
}

dataset('exports', [
    'roster' => ['/roster/%d', '/roster/%d/export'],
    'readiness' => ['/readiness/%d', '/readiness/%d/export'],
    'roll-up' => ['/reports/%d', '/reports/%d/export'],
]);

it('answers each viewer exactly as the page does', function (string $page, string $export) {
    foreach (['pl', 'sl', 'grant', 'admin'] as $who) {
        foreach (['platoon', 'company', 'other'] as $unit) {
            $id = $this->tree['units'][$unit]->id;
            $user = $this->tree['users'][$who];
            $pageStatus = $this->actingAs($user)->get(sprintf($page, $id))->getStatusCode();
            $exportStatus = $this->actingAs($user)->get(sprintf($export, $id))->getStatusCode();

            // A roll-up of a unit with nothing under it redirects to the unit's own report; its export still downloads.
            expect($pageStatus === 302 ? 200 : $pageStatus)->toBe($exportStatus, "{$who} on {$unit}: page {$pageStatus}, export {$exportStatus}");
        }
    }
})->with('exports');

it('downloads the roster as a CSV of the page\'s troopers, with weeks in the portal\'s date format', function () {
    $response = $this->actingAs($this->tree['users']['pl'])->get("/roster/{$this->tree['units']['platoon']->id}/export")->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toContain('roster-1-A-1-7-08OCT26.csv');

    $rows = csvRows($response->streamedContent());
    expect(array_slice($rows[0], 0, 6))->toBe(['Unit', 'Rank', 'Name', 'Billet', 'Role', 'Status'])
        ->and(end($rows[0]))->toBe('Week 03OCT26')
        ->and(collect($rows)->pluck(2))->toContain('Okafor.B');
});

it('writes a cell a spreadsheet would run as a formula as plain text', function () {
    Trooper::factory()->create(['primary_section_id' => $this->tree['units']['host']->id, 'username' => '=HYPERLINK("x")']);

    $body = $this->actingAs($this->tree['users']['pl'])->get("/roster/{$this->tree['units']['platoon']->id}/export")->streamedContent();

    expect(collect(csvRows($body))->pluck(2))->toContain("'=HYPERLINK(\"x\")");
});

it('downloads the readiness matrix with a column per course', function () {
    $held = Course::factory()->create(['code' => 'BC', 'sort_order' => 1]);
    Course::factory()->create(['code' => 'NCOA-1', 'sort_order' => 2]);
    TrooperCourse::factory()->qualified()->create(['trooper_id' => $this->tree['troopers']['rifleman']->id, 'course_id' => $held->id]);

    $rows = csvRows($this->actingAs($this->tree['users']['pl'])->get("/readiness/{$this->tree['units']['platoon']->id}/export")->assertOk()->streamedContent());
    $okafor = collect($rows)->first(fn ($row) => str_contains((string) $row[2], 'Okafor.B'));

    expect($rows[0])->toBe(['Section', 'Rank', 'Name', 'Billet', 'Role', 'BC', 'NCOA-1'])
        ->and($okafor)->not->toBeNull()
        // The legend's words, as the page names each status.
        ->and(array_slice($okafor, 5))->toBe(['Qualified', 'Not held']);
});

it('downloads a week\'s roll-up with the unit and each unit under it, and refuses a week the page refuses', function () {
    $platoon = $this->tree['units']['platoon']->id;
    $rows = csvRows($this->actingAs($this->tree['users']['pl'])->get("/reports/{$platoon}/export?week=2026-10-03")->assertOk()->streamedContent());

    expect($rows[0][0])->toBe('Unit')
        ->and($rows[1][0])->toBe('1/A/1-7')
        ->and(collect($rows)->pluck(0))->toContain('  1/1/A/1-7');

    $this->actingAs($this->tree['users']['pl'])->get("/reports/{$platoon}/export?week=2026-10-04")->assertNotFound();
});

it('follows a view-as preview, as the pages do', function () {
    $admin = $this->tree['users']['admin'];
    $this->actingAs($admin)->post('/view-as', ['kind' => 'user', 'id' => $this->tree['users']['sl']->id])->assertSessionHasNoErrors();

    $this->actingAs($admin)->get("/roster/{$this->tree['units']['company']->id}/export")->assertForbidden();
});

it('limits a user to ten exports a minute', function () {
    $url = "/readiness/{$this->tree['units']['platoon']->id}/export";

    foreach (range(1, 10) as $ignored) {
        $this->actingAs($this->tree['users']['pl'])->get($url)->assertOk();
    }

    $this->actingAs($this->tree['users']['pl'])->get($url)->assertTooManyRequests();
});
