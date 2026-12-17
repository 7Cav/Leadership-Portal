<?php

use App\Models\AuditLogEntry;
use App\Models\Game;
use App\Models\Trooper;
use App\Models\TrooperCallsign;
use App\Models\TrooperQualification;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

// Aviator callsigns (17DEC26): the AO's HQ (the unit that sets the game, anyone above it, Admins) sets a trooper's
// callsign in the AO of their primary unit, with the story of where it comes from or "Unknown". Only they read the story.
// A callsign asks for wings earned in the AO's game unless the HQ overrides it. `{{wings_callsign}}` prints it.
//
//   1-7 (no game)
//     A/1-7 (plays DCS World)   the AO: Company HQ
//       1/A/1-7 / 1/1/A/1-7     the section
//     B/1-7 (plays Arma 3)      another AO

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $units = app(UnitRepository::class);
    $this->battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', null);
    $this->company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $this->battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $this->platoon->id);
    $this->other = $units->create(UnitType::Company, 'Bravo Company', 'B/1-7', $this->battalion->id);
    $this->otherSection = $units->create(UnitType::Section, '1st Section', '1/1/B/1-7', $units->create(UnitType::Platoon, '1st Platoon', '1/B/1-7', $this->other->id)->id);

    $this->dcs = Game::factory()->create(['name' => 'DCS World', 'abbreviation' => 'ZDCS']);
    $this->arma = Game::factory()->create(['name' => 'Arma 3', 'abbreviation' => 'ZA3']);
    $units->setGame($this->company, $this->dcs->id);
    $units->setGame($this->other, $this->arma->id);

    $this->companyHq = User::factory()->commanding($this->company)->create();
    $this->sectionLeader = User::factory()->commanding($this->section)->create();
    $this->otherHq = User::factory()->commanding($this->other)->create();

    $this->trooper = Trooper::factory()->create(['username' => 'Lindalen.S']);
    $this->trooper->forceFill(['primary_section_id' => $this->section->id])->save();
    TrooperQualification::query()->create(['trooper_id' => $this->trooper->id, 'award' => 'Army Aviator Badge', 'details' => 'DCS ITW Ground School']);
});

function saveCallsign(User $user, int $trooperId, ?string $callsign, ?string $story = null, bool $unknown = false, bool $override = false)
{
    return test()->actingAs($user)->postJson("/troopers/{$trooperId}/callsign", ['callsign' => $callsign, 'story' => $story, 'story_unknown' => $unknown, 'wings_override' => $override]);
}

it('lets the AO HQ set a callsign with its story, per game, audited without the story', function () {
    saveCallsign($this->companyHq, $this->trooper->id, '  Viper ', "Flew into a\nsnake pit.")
        ->assertOk()
        ->assertJsonPath('callsign.callsign', 'Viper')
        ->assertJsonPath('callsign.story', "Flew into a\nsnake pit.")
        ->assertJsonPath('callsign.ao', ['game' => 'DCS World', 'unit' => 'A/1-7', 'staff' => 'Company HQ']);

    $row = TrooperCallsign::query()->sole();
    expect($row->game_id)->toBe($this->dcs->id)->and($row->story_unknown)->toBeFalse();

    $entry = AuditLogEntry::query()->where('action', 'callsign.set')->sole();
    expect(json_encode($entry->details))->not->toContain('snake pit')
        ->and($entry->details['changes'])->toContain(['field' => 'Callsign', 'from' => 'none', 'to' => 'Viper'])
        ->and($entry->details['changes'])->toContain(['field' => 'Story', 'from' => 'none', 'to' => 'on file']);

    // The same save again changes nothing and logs nothing; a new story reads only as changed.
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', "Flew into a\nsnake pit.")->assertOk();
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', 'Something else.')->assertOk();
    $last = AuditLogEntry::query()->where('action', 'callsign.set')->latest('id')->first();
    expect(AuditLogEntry::query()->where('action', 'callsign.set')->count())->toBe(2)
        ->and($last->details['changes'])->toBe([['field' => 'Story', 'from' => 'on file', 'to' => 'changed']])
        ->and($last->details['subject'])->toBe('Aviator callsign of '.$this->trooper->display_name.' in DCS World');
});

it('asks for a story or the Unknown tick, and Unknown drops the story', function () {
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', '  ')->assertStatus(422)
        ->assertJsonPath('message', 'Say where the callsign comes from, or tick Unknown.');

    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', 'Ignored', unknown: true)->assertOk()
        ->assertJsonPath('callsign.storyUnknown', true)
        ->assertJsonPath('callsign.story', null);
});

it('refuses a section leader, the HQ of another AO and a callsign or story too long', function () {
    saveCallsign($this->sectionLeader, $this->trooper->id, 'Viper', 'Story')->assertForbidden();
    saveCallsign($this->otherHq, $this->trooper->id, 'Viper', 'Story')->assertForbidden();
    // One answer for a trooper that does not exist.
    saveCallsign($this->companyHq, 999999, 'Viper', 'Story')->assertForbidden();
    saveCallsign($this->companyHq, $this->trooper->id, str_repeat('V', 41), 'Story')->assertStatus(422);
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', str_repeat('s', 2001))->assertStatus(422);

    expect(TrooperCallsign::query()->count())->toBe(0);
});

it('asks for wings earned in the AO game unless the HQ overrides it', function () {
    $nugget = Trooper::factory()->create(['username' => 'Skinner.C']);
    $nugget->forceFill(['primary_section_id' => $this->section->id])->save();
    // Arma wings do not count in a DCS AO.
    TrooperQualification::query()->create(['trooper_id' => $nugget->id, 'award' => 'Army Aviator Badge', 'details' => 'Arma 3 Rotary Wing Course']);

    saveCallsign($this->companyHq, $nugget->id, 'Gator', 'Story')->assertStatus(422)
        ->assertJsonPath('message', 'They hold no wings earned in DCS World. Tick Give a callsign without wings to give one anyway.');

    saveCallsign($this->companyHq, $nugget->id, 'Gator', 'Story', override: true)->assertOk()
        ->assertJsonPath('callsign.hasWings', false)
        ->assertJsonPath('callsign.wingsOverride', true);

    // The override is not kept for a trooper who holds wings.
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', 'Story', override: true)->assertOk()
        ->assertJsonPath('callsign.wingsOverride', false);
});

it('keeps a callsign per AO: a trooper who moves keeps the old one, and gets the new AO one apart', function () {
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', 'DCS story')->assertOk();
    $this->trooper->forceFill(['primary_section_id' => $this->otherSection->id])->save();
    TrooperQualification::query()->create(['trooper_id' => $this->trooper->id, 'award' => 'Aircrew Badge', 'details' => 'Arma 3 Aircrew']);

    // The DCS HQ no longer reaches them; the Arma HQ sets the Arma callsign, and sees the DCS one without its story.
    saveCallsign($this->companyHq, $this->trooper->id, 'Hawk', 'x')->assertForbidden();
    saveCallsign($this->otherHq, $this->trooper->id, 'Hawk', 'Arma story')->assertOk()
        ->assertJsonPath('callsign.callsign', 'Hawk')
        ->assertJsonPath('callsign.others', [['game' => 'DCS World', 'callsign' => 'Viper']]);

    expect(TrooperCallsign::query()->orderBy('id')->pluck('callsign')->all())->toBe(['Viper', 'Hawk']);
});

it('follows the AO up when the game moves to the battalion: Battalion HQ then reads the story', function () {
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', 'Story')->assertOk();
    $units = app(UnitRepository::class);
    $units->setGame($this->company, null);
    $units->setGame($this->battalion, $this->dcs->id);
    $battalionHq = User::factory()->commanding($this->battalion)->create();

    $this->actingAs($battalionHq)->get("/troopers/{$this->trooper->id}")
        ->assertInertia(fn ($page) => $page->where('callsign.callsign', 'Viper')->where('callsign.story', 'Story')->where('callsign.ao.staff', 'Battalion HQ'));
    // The company HQ is no longer the AO's HQ: it sees the callsign, not the story.
    $this->actingAs($this->companyHq)->get("/troopers/{$this->trooper->id}")
        ->assertInertia(fn ($page) => $page->where('callsign.callsign', 'Viper')->where('callsign.story', null)->where('callsign.hasStory', true)->where('callsign.canEdit', false));
});

it('shows a section leader the callsign but never the story, and prints it on the roll call', function () {
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', 'The secret story')->assertOk();

    $this->actingAs($this->sectionLeader)->get("/troopers/{$this->trooper->id}")
        ->assertInertia(fn ($page) => $page->where('callsign.callsign', 'Viper')->where('callsign.story', null)->where('callsign.storyUnknown', null)->where('callsign.canEdit', false));

    $response = $this->actingAs($this->sectionLeader)->get("/rollcall/{$this->section->id}");
    $response->assertInertia(fn ($page) => expect(collect($page->toArray()['props']['troopers'])->firstWhere('id', $this->trooper->id)['wingsCallsign'])->toBe('Viper') && true);
    expect($response->getContent())->not->toContain('The secret story');
});

it('clears a callsign and its story', function () {
    saveCallsign($this->companyHq, $this->trooper->id, 'Viper', 'Story')->assertOk();
    saveCallsign($this->companyHq, $this->trooper->id, '', null)->assertOk()
        ->assertJsonPath('callsign.callsign', null);

    $row = TrooperCallsign::query()->sole();
    expect($row->callsign)->toBeNull()->and($row->story)->toBeNull();
});
