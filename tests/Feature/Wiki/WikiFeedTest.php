<?php

use App\Http\Controllers\WikiFeedController;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\UnitCommandMapping;
use App\Models\UnitType;
use App\Repositories\UnitGuidonRepository;
use App\Repositories\UnitRepository;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

// #888: what the wiki shows from the portal. A unit's guidon as a PNG and a company's, platoon's or section's order of
// battle as JSON and wikitext, public and read-only, only while WIKI_FEED_ENABLED is on, and only what the milpacs show.

beforeEach(function () {
    Cache::flush();
    config(['portal.wiki_feed' => true]);
    $units = app(UnitRepository::class);
    $this->regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->battalion = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $this->regiment->id);
    $this->company = $units->create(UnitType::Company, 'Charlie Company', 'C/2-7', $this->battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/C/2-7', $this->company->id);
    $this->section = $units->setLabel($units->create(UnitType::Section, '1st Section', '1/1/C/2-7', $this->platoon->id), 'Phantoms');
    $this->other = $units->create(UnitType::Section, '2nd Section', '2/1/C/2-7', $this->platoon->id);
    $this->group = $units->create(UnitType::Group, 'ELOA', null, $this->regiment->id);
});

function wikiPlacedTrooper(int $unitId, array $attributes = []): Trooper
{
    $trooper = Trooper::factory()->create($attributes);
    $trooper->forceFill(['primary_section_id' => $unitId])->save();

    return $trooper;
}

function wikiSaveGuidon(int $unitId): void
{
    app(UnitGuidonRepository::class)->save($unitId, [
        'format' => 'diagonal', 'primary' => '#1f2a44', 'secondary' => '#ffffff', 'topLeft' => '2/7', 'bottomRight' => 'C',
        'topAlign' => 'left', 'bottomAlign' => 'left', 'large' => '',
    ], null);
}

it('answers 404 everywhere while the feed is off, and leaves the patch address alone', function () {
    config(['portal.wiki_feed' => false]);
    wikiSaveGuidon($this->company->id);

    $this->get("/guidons/{$this->company->id}.png")->assertNotFound();
    $this->get("/orbat/{$this->company->id}.json")->assertNotFound();
    $this->get("/orbat/{$this->company->id}.wiki")->assertNotFound();
});

it('serves every address on its own public bucket, outside the session', function () {
    foreach (['wiki.guidon', 'wiki.orbat', 'wiki.orbat_wikitext'] as $name) {
        $route = Route::getRoutes()->getByName($name);
        expect($route->gatherMiddleware())->toContain('throttle:wiki-feed')
            ->and($route->excludedMiddleware())->toContain(StartSession::class);
    }
});

describe('the guidon', function () {
    it('serves the unit\'s guidon, or the nearest one above it, as a cacheable PNG that sets no cookie', function () {
        wikiSaveGuidon($this->company->id);

        $response = $this->get("/guidons/{$this->section->id}.png")->assertOk();

        expect(substr($response->getContent(), 0, 8))->toBe("\x89PNG\r\n\x1a\n")
            ->and($response->headers->get('Content-Type'))->toBe('image/png')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('Cross-Origin-Resource-Policy'))->toBe('cross-origin')
            ->and($response->headers->get('Cache-Control'))->toContain('public')
            ->and($response->headers->getCookies())->toBe([]);

        $this->get("/guidons/{$this->section->id}.png", ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
    })->skip(fn () => ! function_exists('imagecreatetruecolor'), 'needs GD');

    it('answers 404 when no unit up the chain has a guidon, and for a group or a unit that does not exist', function () {
        $this->get("/guidons/{$this->section->id}.png")->assertNotFound();
        $this->get("/guidons/{$this->group->id}.png")->assertNotFound();
        $this->get('/guidons/999999.png')->assertNotFound();
    });
});

describe('the order of battle', function () {
    beforeEach(function () {
        $mapping = UnitCommandMapping::factory()->create(['unit_id' => $this->section->id]);
        $this->sl = wikiPlacedTrooper($this->section->id, ['username' => 'Lead.S', 'rank' => 'Sergeant', 'rank_short' => 'SGT', 'billet' => 'Section Leader 1/1/C/2-7', 'cav_position_id' => $mapping->cav_position_id]);
        $this->rifleman = wikiPlacedTrooper($this->section->id, ['username' => 'Able.R', 'rank' => 'Private First Class', 'rank_short' => 'PFC', 'billet' => 'Rifleman']);
        $this->gone = wikiPlacedTrooper($this->section->id, ['username' => 'Gone.D', 'status' => TrooperStatus::Inactive]);
        $this->eloa = wikiPlacedTrooper($this->group->id, ['username' => 'Away.E']);
    });

    it('lists each unit under the company in reading order with its lead and serving troopers, and nothing else', function () {
        $json = $this->get("/orbat/{$this->company->id}.json")->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->json();

        expect($json['unit'])->toBe(['designation' => 'C/2-7', 'name' => 'Charlie Company', 'nickname' => '']);
        $rows = collect($json['rows']);
        expect($rows->pluck('designation')->unique()->values()->all())->toBe(['C/2-7', '1/C/2-7', '1/1/C/2-7', '2/1/C/2-7']);

        $section = $rows->where('designation', '1/1/C/2-7')->values();
        expect($section->pluck('name')->all())->toBe(['Lead.S', 'Able.R'])
            ->and($section[0])->toMatchArray(['element' => '1st Section', 'nickname' => 'Phantoms', 'billet' => 'Section Leader 1/1/C/2-7', 'rank' => 'Sergeant', 'rankShort' => 'SGT', 'vacant' => false]);

        // A platoon always has a Platoon Leader: with nobody holding it, it is a vacancy.
        expect($rows->firstWhere('designation', '1/C/2-7'))->toMatchArray(['billet' => 'Platoon Leader', 'name' => '', 'vacant' => true]);

        // Only what a milpac shows: no ids, no departed trooper, nobody from a group.
        $text = json_encode($json);
        expect($text)->not->toContain('Gone.D')->not->toContain('Away.E')->not->toContain('"id"')->not->toContain((string) $this->sl->cav_id);
    });

    it('writes the same rows as a wikitext table, with anything the wiki would read as markup made plain', function () {
        $text = $this->get("/orbat/{$this->section->id}.wiki")->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')->getContent();

        expect($text)->toStartWith('{| class="wikitable portal-orbat"')
            ->toContain('| 1st Section (1/1/C/2-7) || Phantoms || Section Leader 1/1/C/2-7 || Sergeant || Lead.S')
            ->toContain('|  ||  || Rifleman || Private First Class || Able.R')
            ->toEndWith("|}\n");

        expect(WikiFeedController::wikitext(['unit' => [], 'rows' => [[
            'element' => 'x', 'designation' => 'X', 'nickname' => '[[Evil]] {{template}}', 'billet' => 'a|b', 'rank' => '', 'name' => '<script>', 'vacant' => false,
        ]]]))->toContain('<nowiki>[[Evil]] {{template}}</nowiki>')->toContain('<nowiki>a|b</nowiki>')->toContain('<nowiki>&lt;script&gt;</nowiki>');
    });

    it('is only for a company, a platoon or a section', function () {
        $this->get("/orbat/{$this->battalion->id}.json")->assertNotFound();
        $this->get("/orbat/{$this->regiment->id}.json")->assertNotFound();
        $this->get("/orbat/{$this->group->id}.json")->assertNotFound();
        $this->get("/orbat/{$this->platoon->id}.json")->assertOk();
    });
});
