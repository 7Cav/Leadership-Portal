<?php

use App\Commands\GameIdentities\SetTrooperGameIdentity;
use App\Commands\GameIdentities\SetTrooperGameIdentityHandler;
use App\Commands\GameIdentities\UnmatchedPlayerResolutionException;
use App\Milpac\StaffReportWeek;
use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\AuditLogEntry;
use App\Models\CrossSectionSighting;
use App\Models\GamePlayerDismissal;
use App\Models\GameServer;
use App\Models\IdentitySource;
use App\Models\PracticeCapturePlayer;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\TrooperStatus;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Repositories\PracticeCapturePlayerRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

// 7.7 / AD-19, AD-16, AD-8, AD-14: the leader resolves the players a capture could not match.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'path' => '930/']);
    $this->leader = User::factory()->commanding($this->section)->create(['username' => 'Vasquez.R']);
    $this->ortega = unmatchedTrooper($this->section, ['username' => 'Ortega.M', 'rank_short' => 'SGT']);
    $this->practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => '2026-10-03 00:00:00']);
    $this->practice->forceFill(['captured_at' => '2026-10-08 12:00:00', 'capture_source' => 'crcon', 'server_ref' => 'crcon-1'])->save();
    $this->seen = capturedPlayer($this->practice, 'Ortega', '76561190000000001');
});

function unmatchedTrooper(Unit $section, array $attributes = []): Trooper
{
    $trooper = Trooper::factory()->create($attributes);
    $trooper->forceFill(['primary_section_id' => $section->id])->save();

    return $trooper;
}

function capturedPlayer(SectionPractice $practice, string $name, string $id, ?int $trooperId = null): PracticeCapturePlayer
{
    return PracticeCapturePlayer::query()->create([
        'section_practice_id' => $practice->id, 'game_id' => game('hll')->id, 'player_name' => $name, 'platform_id' => $id, 'trooper_id' => $trooperId,
    ]);
}

function linkBody(object $test, array $override = []): array
{
    return ['week' => '2026-10-03', 'platform' => 'hll', 'platform_id' => '76561190000000001', 'trooper_id' => $test->ortega->id, ...$override];
}

it('lists a player linked to a departed trooper as departed, with the trooper named, and not as unmatched', function () {
    $left = unmatchedTrooper($this->section, ['username' => 'Gone.A', 'rank_short' => 'PFC']);
    $left->forceFill(['status' => TrooperStatus::Inactive])->save();
    capturedPlayer($this->practice, 'GoneA', '76561190000000040', $left->id);
    capturedPlayer($this->practice, 'Serving Elsewhere', '76561190000000041', unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section]))->id);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
        ->has('unmatched', 1)
        ->has('departed', 1)
        // Of the three seen, only the one linked to a serving trooper counts as matched (Story 10.13 review findings).
        ->where('capture.matched', 1)
        ->where('departed.0', ['platform' => 'hll', 'platformLabel' => 'Hell Let Loose (WW2)', 'playerName' => 'GoneA', 'platformId' => '76561190000000040', 'retired' => false, 'idSource' => null, 'minutes' => null, 'hintForumName' => null, 'hintMilpacId' => null, 'trooperName' => $left->fresh()->display_name]));

    // Not linkable from the drawer: the link exists, and it is not an unmatched player.
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['platform_id' => '76561190000000040']))
        ->assertStatus(422);
    expect(Attendance::query()->count())->toBe(0);
});

it('lists the unmatched players of a captured practice, with the capture seam for the later stories', function () {
    capturedPlayer($this->practice, 'Linked Elsewhere', '76561190000000009', unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section]))->id);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
        // Two players seen: one linked to a trooper, one waiting for one (Story 10.13's status line).
        ->where('capture', ['source' => 'crcon', 'capturedAt' => '2026-10-08T12:00:00+00:00', 'seen' => 2, 'matched' => 1, 'serverName' => null])
        ->has('unmatched', 1)
        ->where('unmatched.0', ['platform' => 'hll', 'platformLabel' => 'Hell Let Loose (WW2)', 'playerName' => 'Ortega', 'platformId' => '76561190000000001', 'retired' => false, 'idSource' => null, 'minutes' => null, 'hintForumName' => null, 'hintMilpacId' => null]));
});

it('names the section game\'s training server on the capture line, as picked (Story 10.13 story match)', function () {
    GameServer::factory()->trainingFor(game('hll')->id)->create(['name' => '7Cav HLL #2']);
    GameServer::factory()->create(['name' => 'A public server', 'game_id' => game('hll')->id, 'selected' => true]);
    $this->section->forceFill(['path' => "{$this->section->id}/", 'game_id' => game('hll')->id])->save();

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
        ->where('capture.serverName', '7Cav HLL #2')
        ->where('capture.source', 'crcon'));
});

it('writes out hidden characters in a captured player name, so an override cannot reorder the text around it, and keeps the ID as reported', function () {
    $this->seen->forceFill(['player_name' => "Smith.J\u{202E}\u{200B}"])->save();

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
        ->where('unmatched.0.playerName', 'Smith.J[U+202E][U+200B]')
        ->where('unmatched.0.platformId', '76561190000000001'));
});

it('writes out hidden characters in the ID of the identity a trooper already holds, keeping it as stored for the replace', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => "7656119000000\u{202E}0099"]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertStatus(422)
        ->assertJsonPath('current', ['platformId' => "7656119000000\u{202E}0099"])
        ->assertJsonPath('message', 'That trooper is already linked to 7656119000000[U+202E]0099 on Hell Let Loose (WW2). Replace it, or cancel to keep it.');
});

it('shows no drawer data for a practice that was never captured', function () {
    $this->practice->forceFill(['captured_at' => null, 'capture_source' => null, 'server_ref' => null])->save();

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn (Assert $page) => $page->where('capture', null)->where('unmatched', []));
});

it('links the player to the chosen trooper and pre-marks them present as auto', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertOk()
        ->assertJsonPath('marked', true)
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'present', 'source' => 'auto']);

    $identity = TrooperGameIdentity::query()->sole();
    expect($identity->trooper_id)->toBe($this->ortega->id)
        // #174: a row made from the rollcall says so.
        ->and($identity->source)->toBe(IdentitySource::FromRollcall)
        ->and(AuditLogEntry::query()->where('action', 'game_identity.linked')->count())->toBe(1)
        ->and(AuditLogEntry::query()->where('action', 'attendance.auto_marked')->count())->toBe(1);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page->where('unmatched', []));
});

it('takes the ID from the stored capture, not from the request', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['player_name' => 'Forged']))->assertOk();

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000001');
});

it('never overwrites a manual mark when linking (manual wins)', function () {
    Attendance::factory()->create([
        'trooper_id' => $this->ortega->id, 'section_practice_id' => $this->practice->id,
        'status' => AttendanceStatus::Missed, 'source' => AttendanceSource::Manual,
    ]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertOk()
        ->assertJsonPath('marked', false)
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'missed', 'source' => 'manual']);

    expect(TrooperGameIdentity::query()->count())->toBe(1);
});

it('refuses to link a player of a retired game, and changes nothing (#388)', function () {
    game('hll')->forceFill(['retired_at' => now()])->save();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Hell Let Loose (WW2) is retired, so no identity can be linked to it.');

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and(Attendance::query()->count())->toBe(0);
});

it('says on the row that an ID is a BattleMetrics number from the fallback, and never links it, even to replace', function () {
    $this->seen->forceFill(['platform_id' => '987654321', 'id_source' => 'battlemetrics'])->save();
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '0123456789abcdef0123456789abcdef', 'id_kind' => 'Epic ID']);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page->where('unmatched.0.idSource', 'battlemetrics'));

    foreach ([[], ['replace' => true, 'replacing' => '0123456789abcdef0123456789abcdef']] as $extra) {
        $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['platform_id' => '987654321', ...$extra]))
            ->assertStatus(422)
            ->assertJsonMissingPath('reason')
            ->assertJsonPath('message', 'This ID is the BattleMetrics player number, read while the game server could not be read, not the player\'s game ID. It cannot be linked. Mark the trooper by hand.');
    }

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('0123456789abcdef0123456789abcdef')
        ->and(Attendance::query()->count())->toBe(0);
});

it('refuses to replace an ID of a known kind with one of another kind, before asking', function (string $held, string $reported) {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => $held]);
    $this->seen->forceFill(['platform_id' => $reported])->save();

    foreach ([[], ['replace' => true, 'replacing' => $held]] as $extra) {
        $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['platform_id' => $reported, ...$extra]))
            ->assertStatus(422)
            ->assertJsonMissingPath('reason')
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'and the server reported an ID of another kind, so it was not replaced'));
    }

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe($held);
})->with([
    'Epic by Steam' => ['0123456789abcdef0123456789abcdef', '76561190000000001'],
    'Steam by Epic' => ['76561190000000099', '0123456789abcdef0123456789abcdef'],
    'Steam by an ID of no known shape' => ['76561190000000099', 'xbox-2533274800000000'],
]);

it('still replaces an ID of no known shape with a game ID, after asking', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '987654321']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertStatus(422)->assertJsonPath('reason', 'has_other_identity');
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['replace' => true, 'replacing' => '987654321']))
        ->assertOk();

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000001');
});

it('marks the players of a retired game so the drawer offers no Link, and refuses before asking to replace', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);
    game('hll')->forceFill(['retired_at' => now()])->save();

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page->where('unmatched.0.retired', true));
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertStatus(422)
        ->assertJsonMissingPath('reason')
        ->assertJsonPath('message', 'Hell Let Loose (WW2) is retired, so no identity can be linked to it.');
});

it('refuses a game that does not exist, to link, dismiss or undo', function (string $action) {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/{$action}", linkBody($this, ['platform' => 'quake']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('platform');
})->with(['link', 'dismiss', 'restore']);

it('refuses to link without a trooper chosen: the system never picks one (AD-19)', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['trooper_id' => null]))
        ->assertStatus(422);

    expect(TrooperGameIdentity::query()->count())->toBe(0);
});

it('links a trooper from outside the leader\'s scope with their first ID and lists them as a guest, with their make-up (0.9.0)', function () {
    $outsider = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']), ['username' => 'Damico.J', 'rank_short' => 'CPL']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['trooper_id' => $outsider->id]))
        ->assertOk()
        ->assertJsonPath('outside', true)
        ->assertJsonPath('marked', false)
        ->assertJsonPath('trooperName', 'CPL Damico.J')
        ->assertJsonPath('guest.trooperId', $outsider->id)
        ->assertJsonPath('guest.source', 'manual')
        ->assertJsonPath('makeup', 'marked')
        ->assertJsonPath('guestAdded', true);

    expect(TrooperGameIdentity::query()->sole()->trooper_id)->toBe($outsider->id)
        ->and(CrossSectionSighting::query()->where(['section_practice_id' => $this->practice->id, 'trooper_id' => $outsider->id])->sole()->source)->toBe('manual')
        ->and(Attendance::query()->where(['section_practice_id' => $this->practice->id, 'trooper_id' => $outsider->id])->exists())->toBeFalse()
        ->and(AuditLogEntry::query()->where('action', 'game_identity.linked')->count())->toBe(1)
        ->and(AuditLogEntry::query()->where('action', 'guest.recorded')->count())->toBe(1);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn (Assert $page) => $page->where('unmatched', [])->where('guests.0.trooperId', $outsider->id));
});

it('lists HQ staff linked from the unmatched list as a staff guest, and their staff report sees the server read (0.9.0)', function () {
    $platoon = Unit::factory()->create(['type' => UnitType::Platoon, 'path' => '929/']);
    $this->section->forceFill(['path' => '929/930/'])->save();
    $staff = unmatchedTrooper($platoon, ['username' => 'Damico.J']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['trooper_id' => $staff->id]))
        ->assertOk()
        ->assertJsonPath('makeup', 'staff')
        ->assertJsonPath('guest.staffGuest', true);

    // Seen by another section's capture the week before: not this week's hint (#1032).
    $lastWeek = SectionPractice::factory()->create(['week_start' => '2026-09-26 00:00:00']);
    capturedPlayer($lastWeek, 'Damico', 'other-id', $staff->id);

    expect(app(StaffReportWeek::class)->seenSectionIds($staff->fresh(), CarbonImmutable::parse('2026-10-03')))->toBe([$this->section->id])
        ->and(app(StaffReportWeek::class)->seenSectionIds($staff->fresh(), CarbonImmutable::parse('2026-09-26')))->toBe([$lastWeek->section_id]);
});

it('links but does not list a player from outside whose time on the server is under the presence minimum', function () {
    $this->seen->forceFill(['minutes' => 5])->save();
    $outsider = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']));

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['trooper_id' => $outsider->id]))
        ->assertOk()
        ->assertJsonPath('outside', true)
        ->assertJsonPath('guest', null)
        ->assertJsonPath('guestAdded', false)
        ->assertJsonPath('notGuest', fn (string $text) => str_contains($text, 'under the 40-minute minimum'));

    expect(TrooperGameIdentity::query()->sole()->trooper_id)->toBe($outsider->id)
        ->and(CrossSectionSighting::query()->count())->toBe(0);
});

it('denies linking a trooper from outside who is no longer serving', function () {
    $gone = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']), ['status' => TrooperStatus::Inactive]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['trooper_id' => $gone->id]))
        ->assertForbidden();

    expect(TrooperGameIdentity::query()->count())->toBe(0)->and(CrossSectionSighting::query()->count())->toBe(0);
});

it('undoes a guest link: the ID it gave and the guest entry it added go, with the make-up, audited', function () {
    $outsider = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']));
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['trooper_id' => $outsider->id]))->assertOk();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this, ['trooper_id' => $outsider->id, 'clear_mark' => false, 'remove_guest' => true]))
        ->assertOk()
        ->assertJsonPath('cleared', false);

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and(CrossSectionSighting::query()->count())->toBe(0)
        ->and(Attendance::query()->where('trooper_id', $outsider->id)->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'game_identity.removed')->count())->toBe(1)
        ->and(AuditLogEntry::query()->where('action', 'guest.removed')->count())->toBe(1);
    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn (Assert $page) => $page->where('unmatched.0.platformId', '76561190000000001')->where('guests', []));
});

it('leaves an ID a trooper from outside the leader\'s scope holds from elsewhere, whatever the unmatched list still shows', function () {
    $outsider = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']));
    TrooperGameIdentity::factory()->create(['trooper_id' => $outsider->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000001', 'source' => 'typed']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this, ['trooper_id' => $outsider->id, 'clear_mark' => false, 'remove_guest' => true]))
        ->assertStatus(422)
        ->assertJsonPath('message', UnmatchedPlayerResolutionException::linkChanged()->getMessage());

    expect(TrooperGameIdentity::query()->sole()->trooper_id)->toBe($outsider->id)
        ->and(AuditLogEntry::query()->where('action', 'game_identity.removed')->count())->toBe(0);
});

it('keeps a guest entry a leader added before the link when the link is undone', function () {
    $outsider = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']));
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/guests", ['week' => '2026-10-03', 'trooper_id' => $outsider->id])->assertOk();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['trooper_id' => $outsider->id]))
        ->assertOk()
        ->assertJsonPath('guestAdded', false);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this, ['trooper_id' => $outsider->id, 'clear_mark' => false]))->assertOk();

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and(CrossSectionSighting::query()->where('trooper_id', $outsider->id)->exists())->toBeTrue();
});

it('denies a section outside the leader\'s scope for link and dismiss', function () {
    $stranger = User::factory()->serving()->create();

    $this->actingAs($stranger)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))->assertForbidden();
    $this->actingAs($stranger)->postJson("/rollcall/{$this->section->id}/unmatched/dismiss", linkBody($this))->assertForbidden();

    expect(TrooperGameIdentity::query()->count())->toBe(0)->and(GamePlayerDismissal::query()->count())->toBe(0);
});

it('links a trooper from another section of the leader\'s scope as a guest, never marking them on this roll call', function () {
    $sibling = Unit::factory()->create(['type' => UnitType::Section, 'path' => '930/932/']);
    $other = unmatchedTrooper($sibling);
    $this->section->forceFill(['path' => '930/'])->save();
    // An Admin, so the other section is in scope too: they are still a guest here, not on this roll call.
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['trooper_id' => $other->id]))
        ->assertOk()
        ->assertJsonPath('outside', true)
        ->assertJsonPath('guestAdded', true);

    expect(TrooperGameIdentity::query()->sole()->trooper_id)->toBe($other->id)
        ->and(Attendance::query()->where(['section_practice_id' => $this->practice->id, 'trooper_id' => $other->id])->exists())->toBeFalse();
});

it('surfaces "Already linked to <trooper> on <game>" instead of reassigning', function () {
    $owner = unmatchedTrooper($this->section, ['username' => 'Nakamura.T', 'rank_short' => 'PFC']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $owner->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000001']);
    // The capture stored this player as unmatched before the other link was made.

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Already linked to PFC Nakamura.T on Hell Let Loose (WW2).');

    expect(TrooperGameIdentity::query()->sole()->trooper_id)->toBe($owner->id)
        ->and(Attendance::query()->count())->toBe(0);
});

it('does not replace a different identity the chosen trooper already holds on that game, and says which so the leader can choose', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);
    $before = AuditLogEntry::query()->count();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertStatus(422)
        ->assertJsonPath('reason', 'has_other_identity')
        ->assertJsonPath('current', ['platformId' => '76561190000000099'])
        ->assertJsonPath('message', 'That trooper is already linked to 76561190000000099 on Hell Let Loose (WW2). Replace it, or cancel to keep it.');

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000099')
        ->and(AuditLogEntry::query()->count())->toBe($before)
        ->and(Attendance::query()->count())->toBe(0);
});

// #176: "replace or cancel". Replacing goes through the 7.2 writer as an audited update, then the 7.7 pre-mark.

it('replaces the trooper\'s identity on that game when the leader chose to, audited, and pre-marks them', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['replace' => true, 'replacing' => '76561190000000099']))
        ->assertOk()
        ->assertJsonPath('marked', true)
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'present', 'source' => 'auto']);

    $identity = TrooperGameIdentity::query()->sole();
    expect($identity->only(['trooper_id', 'platform_id']))->toBe(['trooper_id' => $this->ortega->id, 'platform_id' => '76561190000000001'])
        ->and(AuditLogEntry::query()->where('action', 'game_identity.updated')->where('actor_id', $this->leader->id)->count())->toBe(1)
        ->and(AuditLogEntry::query()->where('action', 'game_identity.linked')->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'attendance.auto_marked')->count())->toBe(1);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page->where('unmatched', []));
});

it('keeps a manual mark when replacing (manual wins)', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);
    Attendance::factory()->create([
        'trooper_id' => $this->ortega->id, 'section_practice_id' => $this->practice->id,
        'status' => AttendanceStatus::Missed, 'source' => AttendanceSource::Manual,
    ]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['replace' => true, 'replacing' => '76561190000000099']))
        ->assertOk()
        ->assertJsonPath('marked', false)
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'missed', 'source' => 'manual']);

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000001');
});

it('never reassigns an identifier another trooper owns, even with replace, and names that trooper', function () {
    $owner = unmatchedTrooper($this->section, ['username' => 'Nakamura.T', 'rank_short' => 'PFC']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $owner->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000001']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);
    $before = AuditLogEntry::query()->count();

    // Without replace it names the owner too, rather than asking to replace a link that could not be made.
    foreach ([[], ['replace' => true, 'replacing' => '76561190000000099']] as $override) {
        $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, $override))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Already linked to PFC Nakamura.T on Hell Let Loose (WW2).')
            ->assertJsonMissingPath('reason');
    }

    expect(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe('76561190000000099')
        ->and(TrooperGameIdentity::query()->where('platform_id', '76561190000000001')->sole()->trooper_id)->toBe($owner->id)
        ->and(AuditLogEntry::query()->count())->toBe($before)
        ->and(Attendance::query()->count())->toBe(0);
});

it('never replaces the ID of a trooper outside the leader\'s scope, asked or not, and offers no replace (AD-8)', function (bool $replace) {
    $outsider = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']), ['username' => 'Damico.J']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $outsider->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);
    $body = linkBody($this, ['trooper_id' => $outsider->id, ...($replace ? ['replace' => true, 'replacing' => '76561190000000099'] : [])]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", $body)
        ->assertStatus(422)
        ->assertJsonMissingPath('reason')
        ->assertJsonPath('message', fn (string $text) => str_contains($text, 'Damico.J already has a'));

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000099')
        ->and(CrossSectionSighting::query()->count())->toBe(0);
})->with([false, true]);

it('refuses a guest link\'s ID write when the trooper gained another ID meanwhile, inside the transaction', function () {
    $outsider = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']));
    TrooperGameIdentity::factory()->create(['trooper_id' => $outsider->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);

    expect(fn () => app(SetTrooperGameIdentityHandler::class)->handle($this->leader, new SetTrooperGameIdentity(
        $outsider->id, game('hll'), '76561190000000001', '76561190000000099', reportedByServer: true, guestLink: true,
    )))->toThrow(UnmatchedPlayerResolutionException::class);

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000099');
});

// #176 race: the replace names the ID the leader was shown, and overwrites only that one.

it('refuses a replace whose ID changed since the leader was asked, with the new one, and changes nothing', function () {
    // The leader was shown OrtegaMain (…0099); another leader changed it to OrtegaAlt (…0077) before Replace landed.
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000077']);
    $before = AuditLogEntry::query()->count();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['replace' => true, 'replacing' => '76561190000000099']))
        ->assertStatus(422)
        ->assertJsonPath('reason', 'has_other_identity')
        ->assertJsonPath('current', ['platformId' => '76561190000000077'])
        ->assertJsonPath('message', 'That trooper is already linked to 76561190000000077 on Hell Let Loose (WW2). Replace it, or cancel to keep it.');

    expect(TrooperGameIdentity::query()->sole()->only(['platform_id']))->toBe(['platform_id' => '76561190000000077'])
        ->and(AuditLogEntry::query()->count())->toBe($before)
        ->and(Attendance::query()->count())->toBe(0);
});

it('refuses a change landing between the link\'s check and its write, inside the audited transaction', function () {
    // The writer is what the link handler calls once its own check passed: by then the ID is …0077, not the …0099 shown.
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000077']);
    $before = AuditLogEntry::query()->count();

    try {
        app(SetTrooperGameIdentityHandler::class)->handle($this->leader, new SetTrooperGameIdentity($this->ortega->id, game('hll'), '76561190000000001', '76561190000000099'));
        $this->fail('The stale replace was written.');
    } catch (UnmatchedPlayerResolutionException $e) {
        expect($e->reason)->toBe('has_other_identity')
            ->and($e->current)->toBe(['platformId' => '76561190000000077']);
    }

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000077')
        ->and(AuditLogEntry::query()->count())->toBe($before);
});

it('links when the identity the leader agreed to replace was removed in the meantime: nothing is overwritten', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['replace' => true, 'replacing' => '76561190000000099']))
        ->assertOk()
        ->assertJsonPath('marked', true);

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000001')
        ->and(AuditLogEntry::query()->where('action', 'game_identity.linked')->count())->toBe(1);
});

it('refuses a replace that does not say which ID it replaces, and changes nothing', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);
    $before = AuditLogEntry::query()->count();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['replace' => true]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('replacing')
        ->assertJsonPath('message', 'This replace does not say which ID it replaces, so nothing was changed. Reload the page and link the player again.');

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000099')
        ->and(AuditLogEntry::query()->count())->toBe($before)
        ->and(Attendance::query()->count())->toBe(0);
});

it('refuses a replace flag that is not a boolean', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['replace' => 'please']))
        ->assertStatus(422);

    expect(TrooperGameIdentity::query()->count())->toBe(0);
});

it('answers 422 for a player the practice never listed', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['platform_id' => 'nobody']))
        ->assertStatus(422);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/dismiss", linkBody($this, ['platform_id' => 'nobody']))
        ->assertStatus(422);
});

it('dismisses a player with an audit entry, and they leave this and later lists', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/dismiss", linkBody($this))
        ->assertOk()->assertJsonPath('dismissed', true);

    expect(GamePlayerDismissal::query()->sole()->only(['platform_id', 'dismissed_by']))->toBe(['platform_id' => '76561190000000001', 'dismissed_by' => $this->leader->id])
        ->and(AuditLogEntry::query()->where('action', 'game_player.dismissed')->count())->toBe(1);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page->where('unmatched', []));

    // A later practice that captures the same player does not list them either.
    $next = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => '2026-10-10 00:00:00']);
    capturedPlayer($next, 'Ortega', '76561190000000001');
    expect(app(PracticeCapturePlayerRepository::class)->unmatchedFor($next->id))->toHaveCount(0);
});

// #176: a dismissal can be undone, from the toast or the drawer's "Dismissed" list.

it('lists this practice\'s dismissed players for the drawer, and undoing one lists them again, audited', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/dismiss", linkBody($this))->assertOk();

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
        ->where('unmatched', [])
        ->where('dismissed', [['platform' => 'hll', 'platformLabel' => 'Hell Let Loose (WW2)', 'playerName' => 'Ortega', 'platformId' => '76561190000000001', 'retired' => false, 'idSource' => null, 'minutes' => null, 'hintForumName' => null, 'hintMilpacId' => null]]));

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/restore", linkBody($this))
        ->assertOk()->assertJsonPath('restored', true);

    $entry = AuditLogEntry::query()->where('action', 'game_player.restored')->sole();
    expect($entry->actor_id)->toBe($this->leader->id)
        ->and(GamePlayerDismissal::query()->count())->toBe(0);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
        ->where('dismissed', [])
        ->where('unmatched.0.platformId', '76561190000000001'));

    // And on later practices that see them.
    $next = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => '2026-10-10 00:00:00']);
    capturedPlayer($next, 'Ortega', '76561190000000001');
    expect(app(PracticeCapturePlayerRepository::class)->unmatchedFor($next->id))->toHaveCount(1);
});

it('does not list a dismissal of a player this practice never saw', function () {
    GamePlayerDismissal::query()->create(['game_id' => game('hll')->id, 'platform_id' => '76561190000000777', 'player_name' => 'Elsewhere', 'dismissed_by' => $this->leader->id]);

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page->where('dismissed', []));
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/restore", linkBody($this, ['platform_id' => '76561190000000777']))
        ->assertStatus(422);

    expect(GamePlayerDismissal::query()->count())->toBe(1);
});

it('answers a clean 422 for undoing a player who is not dismissed, and records nothing', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/restore", linkBody($this))
        ->assertStatus(422)
        ->assertJsonPath('message', 'That player is not dismissed, so there is nothing to undo. Reload to see the current list.');

    expect(AuditLogEntry::query()->count())->toBe(0);
});

it('denies undoing a dismissal for a section outside the leader\'s scope (AD-8)', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/dismiss", linkBody($this))->assertOk();
    $stranger = User::factory()->serving()->create();

    $this->actingAs($stranger)->postJson("/rollcall/{$this->section->id}/unmatched/restore", linkBody($this))->assertForbidden();

    expect(GamePlayerDismissal::query()->count())->toBe(1)
        ->and(AuditLogEntry::query()->where('action', 'game_player.restored')->count())->toBe(0);
});

it('refuses an undo with no week or platform', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/restore", ['platform_id' => '76561190000000001'])->assertStatus(422);
});

it('lists a dismissed player again once they are linked, then unlinked', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/dismiss", linkBody($this))->assertOk();

    // Linked on the 7.2 screen: the dismissal is cleared by the identity writer.
    $this->actingAs($this->leader)->put("/game-identities/{$this->ortega->id}/hll", ['platform_id' => '76561190000000001'])->assertRedirect();
    expect(GamePlayerDismissal::query()->count())->toBe(0);

    $this->actingAs($this->leader)->delete("/game-identities/{$this->ortega->id}/hll")->assertRedirect();

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page->has('unmatched', 1));
});

it('does not dismiss a player who has been linked since the capture', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000001']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/dismiss", linkBody($this))->assertStatus(422);

    expect(GamePlayerDismissal::query()->count())->toBe(0);
});

it('is idempotent when the same link is submitted twice', function () {
    $url = "/rollcall/{$this->section->id}/unmatched/link";
    $this->actingAs($this->leader)->postJson($url, linkBody($this))->assertOk()->assertJsonPath('marked', true);
    $this->actingAs($this->leader)->postJson($url, linkBody($this))->assertOk()->assertJsonPath('marked', true);

    expect(TrooperGameIdentity::query()->count())->toBe(1)
        ->and(AuditLogEntry::query()->where('action', 'game_identity.linked')->count())->toBe(1)
        ->and(Attendance::query()->count())->toBe(1);
});

it('refuses to link or dismiss a player the capture stored as linked to another section', function () {
    $elsewhere = unmatchedTrooper(Unit::factory()->create(['type' => UnitType::Section, 'path' => '933/']));
    capturedPlayer($this->practice, 'Visitor', '76561190000000050', $elsewhere->id);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['platform_id' => '76561190000000050']))->assertStatus(422);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/dismiss", linkBody($this, ['platform_id' => '76561190000000050']))->assertStatus(422);

    expect(TrooperGameIdentity::query()->count())->toBe(0)->and(GamePlayerDismissal::query()->count())->toBe(0);
});

it('keeps an existing LOA mark when linking', function () {
    Attendance::factory()->create([
        'trooper_id' => $this->ortega->id, 'section_practice_id' => $this->practice->id,
        'status' => AttendanceStatus::Loa, 'source' => AttendanceSource::Manual,
    ]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertOk()->assertJsonPath('marked', false)->assertJsonPath('trooper.status', 'loa');
});

it('leaves no audit trail behind a refused collision, and nothing is consumed by a denied link', function () {
    $owner = unmatchedTrooper($this->section);
    TrooperGameIdentity::factory()->create(['trooper_id' => $owner->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000001']);
    $before = AuditLogEntry::query()->count();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))->assertStatus(422);

    expect(AuditLogEntry::query()->count())->toBe($before);
});

it('sends each unmatched player\'s time on the server, so the row can show it', function () {
    $this->seen->forceFill(['minutes' => 42])->save();

    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")->assertInertia(fn (Assert $page) => $page->where('unmatched.0.minutes', 42));
});

function unlinkBody(object $test, array $override = []): array
{
    return ['week' => '2026-10-03', 'platform' => 'hll', 'platform_id' => '76561190000000001', 'trooper_id' => $test->ortega->id, 'clear_mark' => true, ...$override];
}

it('says what the mark was before the link, so an Undo can put it back', function () {
    Attendance::factory()->create([
        'trooper_id' => $this->ortega->id, 'section_practice_id' => $this->practice->id,
        'status' => AttendanceStatus::Missed, 'source' => AttendanceSource::Auto,
    ]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))
        ->assertOk()
        ->assertJsonPath('before', ['status' => 'missed', 'source' => 'auto'])
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'present', 'source' => 'auto']);
});

it('undoes a link: the player is unmatched again, the ID removed and the attended mark taken back, audited', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))->assertOk();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this))
        ->assertOk()
        ->assertJsonPath('cleared', true)
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => null, 'source' => null]);

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and(Attendance::query()->where('trooper_id', $this->ortega->id)->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'attendance.auto_unmarked')->where('actor_id', $this->leader->id)->count())->toBe(1);
    $this->actingAs($this->leader)->get("/rollcall/{$this->section->id}")
        ->assertInertia(fn (Assert $page) => $page->where('unmatched.0.platformId', '76561190000000001'));
});

it('puts an automatic missed back, and keeps the row with its signature', function () {
    Attendance::factory()->create([
        'trooper_id' => $this->ortega->id, 'section_practice_id' => $this->practice->id,
        'status' => AttendanceStatus::Missed, 'source' => AttendanceSource::Auto,
    ]);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))->assertOk();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this, ['restore_missed' => true]))
        ->assertOk()
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'missed', 'source' => 'auto']);
});

it('leaves a mark changed since the link, and still undoes the link', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))->assertOk();
    Attendance::query()->where('trooper_id', $this->ortega->id)->update(['status' => 'excused', 'source' => 'manual']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this))
        ->assertOk()
        ->assertJsonPath('cleared', false)
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'excused', 'source' => 'manual']);

    expect(TrooperGameIdentity::query()->count())->toBe(0);
});

it('puts back the ID a replace link overwrote', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000099']);
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this, ['replace' => true, 'replacing' => '76561190000000099']))->assertOk();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this, ['replaced' => '76561190000000099']))->assertOk();

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000099');
});

it('refuses to undo a link whose ID changed since, and changes nothing', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000077']);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this))
        ->assertStatus(422)
        ->assertJsonPath('message', UnmatchedPlayerResolutionException::linkChanged()->getMessage());

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561190000000077');
});

it('denies undoing a link for a section outside the leader\'s scope (AD-8)', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))->assertOk();
    $other = User::factory()->commanding(Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']))->create();

    $this->actingAs($other)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this))->assertForbidden();

    expect(TrooperGameIdentity::query()->count())->toBe(1);
});

it('leaves the mark of a confirmed practice, and still undoes the link', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))->assertOk();
    $this->practice->forceFill(['confirmed_at' => now(), 'confirmed_by' => $this->leader->id])->save();

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this))
        ->assertOk()
        ->assertJsonPath('cleared', false)
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'present', 'source' => 'auto']);
});

it('leaves the mark of a week whose report was sent, and still undoes the link', function () {
    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/link", linkBody($this))->assertOk();
    WeeklyReport::factory()->sent()->create(['unit_id' => $this->section->id, 'week_start' => $this->practice->week_start]);

    $this->actingAs($this->leader)->postJson("/rollcall/{$this->section->id}/unmatched/unlink", unlinkBody($this))
        ->assertOk()
        ->assertJsonPath('cleared', false)
        ->assertJsonPath('trooper', ['id' => $this->ortega->id, 'status' => 'present', 'source' => 'auto']);

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'attendance.auto_unmarked')->count())->toBe(0);
});
