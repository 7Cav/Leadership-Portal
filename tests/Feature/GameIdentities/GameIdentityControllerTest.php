<?php

use App\Commands\GameIdentities\SetTrooperGameIdentity;
use App\Commands\GameIdentities\SetTrooperGameIdentityHandler;
use App\Models\Attendance;
use App\Models\AuditLogEntry;
use App\Models\Game;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\TrooperStatus;
use App\Models\Unit;
use App\Models\UnitKind;
use App\Models\UnitType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Inertia\Testing\AssertableInertia as Assert;

// 7.2 / AD-8, AD-16, AD-19, AD-22: the leader's link-identity screen and its audited writes.

beforeEach(function () {
    $this->platoon = Unit::factory()->create(['type' => UnitType::Platoon, 'path' => '910/']);
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'parent_id' => $this->platoon->id, 'path' => '910/911/', 'callsign' => '1/A']);
    $this->other = Unit::factory()->create(['type' => UnitType::Section, 'parent_id' => $this->platoon->id, 'path' => '910/912/']);
    $this->leader = User::factory()->commanding($this->section)->create();
    $this->mine = placedTrooper($this->section, ['username' => 'Ortega.M', 'rank_short' => 'SGT']);
    $this->theirs = placedTrooper($this->other, ['username' => 'Nakamura.T']);
});

function placedTrooper(Unit $section, array $attributes = []): Trooper
{
    $trooper = Trooper::factory()->create($attributes);
    $trooper->forceFill(['primary_section_id' => $section->id])->save();

    return $trooper;
}

function identityUrl(Trooper $trooper, string $platform = 'hll'): string
{
    return "/game-identities/{$trooper->id}/{$platform}";
}

it('lists only the troopers in scope with their identities and every platform slot', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->mine->id, 'platform_id' => '76561198000000656']);
    placedTrooper($this->section, ['status' => TrooperStatus::Inactive]);

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->component('GameIdentities')
        ->has('platforms', 4)
        ->where('platforms.0', ['value' => 'hll', 'label' => 'Hell Let Loose (WW2)', 'abbreviation' => game('hll')->abbreviation, 'idKinds' => ['Steam ID', 'Epic ID', 'Xbox ID', 'PlayStation ID'], 'idHints' => ['Steam ID' => 'A Steam ID is 17 digits starting 7656119, for example 76561198012345678.', 'Epic ID' => 'An Epic ID is 32 characters, the digits 0 to 9 and the letters a to f.'], 'accounts' => ['Steam ID' => 'steam', 'Epic ID' => 'epic'], 'requiredKind' => null, 'retired' => false, 'lookup' => true, 'readBy' => 'CRCON'])
        ->has('troopers', 1)
        ->where('troopers.0.id', $this->mine->id)
        ->where('troopers.0.displayName', 'SGT Ortega.M')
        ->where('troopers.0.section', '1/A')
        ->where('troopers.0.sectionName', $this->section->name)
        ->where('troopers.0.mainGame', null)
        ->where('troopers.0.mainGameUnit', null)
        ->where('troopers.0.identities.hll', ['platformId' => '76561198000000656', 'idKind' => 'Steam ID', 'source' => 'typed', 'gamertag' => null, 'gamertagFromServer' => false])
        ->missing('troopers.0.identities.arma'));
});

it('shows an Admin the whole roster and a user with no scope nobody', function () {
    $this->actingAs(User::factory()->serving()->create(['is_admin' => true]))->get('/game-identities')
        ->assertInertia(fn (Assert $page) => $page->has('troopers', 2));

    $this->actingAs(User::factory()->serving()->create())->get('/game-identities')
        ->assertInertia(fn (Assert $page) => $page->has('troopers', 0));
});

it('links a trooper through the audited Command', function () {
    $this->actingAs($this->leader)
        ->put(identityUrl($this->mine), ['platform_id' => ' 76561198000000656 '])
        ->assertRedirect();

    $row = TrooperGameIdentity::query()->sole();
    expect($row->trooper_id)->toBe($this->mine->id)->and($row->platform_id)->toBe('76561198000000656');

    $log = AuditLogEntry::query()->sole();
    expect($log->action)->toBe('game_identity.linked')
        ->and($log->actor_id)->toBe($this->leader->id)
        ->and($log->target_type)->toBe('TrooperGameIdentity')
        ->and($log->target_id)->toBe((string) $row->id);
});

it('changes an identity in place and audits it as an update', function () {
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => '76561198000000656']);
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => '76561198000000657'])->assertRedirect();

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561198000000657')
        ->and(AuditLogEntry::query()->pluck('action')->all())->toBe(['game_identity.linked', 'game_identity.updated']);
});

it('records nothing when the identity is saved unchanged', function () {
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => '76561198000000656']);
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => '76561198000000656'])->assertRedirect();

    expect(AuditLogEntry::query()->count())->toBe(1);
});

it('reports an identifier already linked elsewhere by the owner\'s name, writing nothing', function () {
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => '76561198000000656']);
    $second = placedTrooper($this->section, ['username' => 'Dube.R']);

    $this->actingAs($this->leader)
        ->from('/game-identities')
        ->put(identityUrl($second), ['platform_id' => '76561198000000656'])
        ->assertRedirect('/game-identities')
        ->assertSessionHasErrors(['platform_id' => 'Already linked to SGT Ortega.M on Hell Let Loose (WW2). One ID belongs to one trooper; remove it there first if it was linked to the wrong person.']);

    expect(TrooperGameIdentity::query()->count())->toBe(1)->and(AuditLogEntry::query()->count())->toBe(1);
});

it('allows the same identifier on a different platform', function () {
    $this->actingAs($this->leader)->put(identityUrl($this->mine, 'hll'), ['platform_id' => '76561198000000777']);
    $this->actingAs($this->leader)->put(identityUrl($this->mine, 'arma'), ['platform_id' => '76561198000000777'])->assertRedirect();

    expect(TrooperGameIdentity::query()->count())->toBe(2);
});

it('validates the fields and the platform', function () {
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => ''])
        ->assertSessionHasErrors(['platform_id']);
    $this->actingAs($this->leader)->put(identityUrl($this->mine, 'quake'), ['platform_id' => 'B'])->assertNotFound();
});

it('links a trooper on a game an Admin added, by its slug (#388)', function () {
    $squad = Game::factory()->create(['slug' => 'squad', 'name' => 'Squad', 'id_kinds' => ['Squad ID']]);

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->has('platforms', 5)
        ->where('platforms.4', ['value' => 'squad', 'label' => 'Squad', 'abbreviation' => $squad->abbreviation, 'idKinds' => ['Squad ID'], 'idHints' => [], 'accounts' => [], 'requiredKind' => null, 'retired' => false, 'lookup' => false, 'readBy' => null]));

    $this->actingAs($this->leader)->put(identityUrl($this->mine, 'squad'), ['platform_id' => 'eos-1'])->assertRedirect();

    expect(TrooperGameIdentity::query()->sole()->game_id)->toBe($squad->id);
});

it('refuses a new link on a retired game, writing nothing, and still lists and removes the links it has (#388)', function () {
    $retired = Game::factory()->retired()->create(['slug' => 'squad']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->mine->id, 'game_id' => $retired->id, 'platform_id' => 'eos-old']);

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('platforms.4.retired', true)
        ->where('troopers.0.identities.squad', ['platformId' => 'eos-old', 'idKind' => 'Player ID', 'source' => 'typed', 'gamertag' => null, 'gamertagFromServer' => false]));

    $this->actingAs($this->leader)->put(identityUrl(placedTrooper($this->section), 'squad'), ['platform_id' => 'eos-new'])
        ->assertSessionHasErrors(['platform_id' => "{$retired->name} is retired, so no identity can be linked to it."]);
    $this->actingAs($this->leader)->put(identityUrl($this->mine, 'squad'), ['platform_id' => 'eos-old'])
        ->assertSessionHasErrors(['platform_id' => "{$retired->name} is retired, so no identity can be linked to it."]);

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('eos-old')
        ->and(AuditLogEntry::query()->count())->toBe(0);

    $this->actingAs($this->leader)->delete(identityUrl($this->mine, 'squad'))->assertRedirect();

    expect(TrooperGameIdentity::query()->count())->toBe(0);
});

it('removes an identity, audited, leaving attendance untouched', function () {
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => '76561198000000656']);
    $attendance = Attendance::factory()->create(['trooper_id' => $this->mine->id]);

    $this->actingAs($this->leader)->delete(identityUrl($this->mine))->assertRedirect();

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->latest('id')->first()->action)->toBe('game_identity.removed')
        ->and(Attendance::query()->whereKey($attendance->id)->exists())->toBeTrue();
});

it('records nothing when removing a link that is not there', function () {
    $this->actingAs($this->leader)->delete(identityUrl($this->mine))->assertRedirect();

    expect(AuditLogEntry::query()->count())->toBe(0);
});

it('denies every write for a trooper outside the scope, whatever the UI offered', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->theirs->id, 'platform_id' => '9']);

    $this->actingAs($this->leader)->put(identityUrl($this->theirs), ['platform_id' => '1'])->assertForbidden();
    $this->actingAs($this->leader)->delete(identityUrl($this->theirs))->assertForbidden();
    $this->actingAs($this->leader)->put('/game-identities/999999/hll', ['platform_id' => '1'])->assertForbidden();

    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('9')->and(AuditLogEntry::query()->count())->toBe(0);
});

it('refuses an out-of-scope write at the Command as an AuthorizationException, like every other forbidden write', function () {
    expect(fn () => app(SetTrooperGameIdentityHandler::class)->handle($this->leader, new SetTrooperGameIdentity($this->theirs->id, game('hll'), '1')))
        ->toThrow(AuthorizationException::class, 'That trooper is outside your scope.');
});

it('denies an unplaced or departed trooper', function () {
    $unplaced = Trooper::factory()->create();
    $departed = placedTrooper($this->section, ['status' => TrooperStatus::Inactive]);

    $admin = User::factory()->serving()->create(['is_admin' => true]);
    $this->actingAs($admin)->put(identityUrl($unplaced), ['platform_id' => '1'])->assertForbidden();
    $this->actingAs($admin)->put(identityUrl($departed), ['platform_id' => '1'])->assertForbidden();
});

it('requires a signed-in user', function () {
    $this->get('/game-identities')->assertRedirect('/login');
    $this->put(identityUrl($this->mine), [])->assertRedirect('/login');
});

it('refuses writes during a view-as preview, and the index narrows to the previewed scope', function () {
    $admin = User::factory()->serving()->create(['is_admin' => true]);
    $this->actingAs($admin)->post('/view-as', ['kind' => 'unit', 'id' => $this->section->id]);

    $this->get('/game-identities')->assertInertia(fn (Assert $page) => $page->has('troopers', 1));
    $this->put(identityUrl($this->mine), ['platform_id' => '1'])->assertForbidden();
    $this->delete(identityUrl($this->mine))->assertForbidden();

    expect(TrooperGameIdentity::query()->count())->toBe(0);
});

it('denies writes to a user holding no scope at all', function () {
    $nobody = User::factory()->serving()->create();

    $this->actingAs($nobody)->put(identityUrl($this->mine), ['platform_id' => '1'])->assertForbidden();
    $this->actingAs($nobody)->delete(identityUrl($this->mine))->assertForbidden();

    expect(TrooperGameIdentity::query()->count())->toBe(0);
});

it('corrects a platform id in place, freeing the old one', function () {
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => '76561198000000656']);
    $this->actingAs($this->leader)->put(identityUrl($this->mine), ['platform_id' => '76561198000000657'])->assertRedirect();
    $this->actingAs($this->leader)->put(identityUrl(placedTrooper($this->section)), ['platform_id' => '76561198000000656'])->assertRedirect();

    expect(TrooperGameIdentity::query()->count())->toBe(2)
        ->and(TrooperGameIdentity::query()->where('trooper_id', $this->mine->id)->sole()->platform_id)->toBe('76561198000000657');
});

it('names the owner of a collision even when they are outside the leader\'s scope', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->theirs->id, 'platform_id' => '76561198000000656']);

    $this->actingAs($this->leader)->from('/game-identities')
        ->put(identityUrl($this->mine), ['platform_id' => '76561198000000656'])
        ->assertSessionHasErrors(['platform_id' => 'Already linked to '.$this->theirs->display_name.' on Hell Let Loose (WW2). One ID belongs to one trooper; remove it there first if it was linked to the wrong person.']);
});

it('shows a platoon leader the troopers of every section beneath', function () {
    $platoonLeader = User::factory()->commanding($this->platoon)->create();

    $this->actingAs($platoonLeader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page->has('troopers', 2));
    $this->actingAs($platoonLeader)->put(identityUrl($this->theirs), ['platform_id' => '76561198000000005'])->assertRedirect();
});

// Since HQ staff and groups are placed off the sections (2026-10-24), the page lists everyone placed in scope.

it('lists HQ staff placed on a platoon for the platoon leader, and lets them be linked, replaced and removed', function () {
    $platoonLeader = User::factory()->commanding($this->platoon)->create();
    $psg = placedTrooper($this->platoon, ['username' => 'Hale.S', 'rank_short' => 'SFC']);
    $this->platoon->forceFill(['callsign' => '1/A/1-7'])->save();

    $this->actingAs($platoonLeader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->has('troopers', 3)
        ->where('troopers', fn ($rows) => collect($rows)->firstWhere('id', $psg->id)['section'] === '1/A/1-7'
            && collect($rows)->firstWhere('id', $psg->id)['editable'] === true));

    $this->actingAs($platoonLeader)->put(identityUrl($psg), ['platform_id' => '76561198000000656'])->assertRedirect();
    $this->actingAs($platoonLeader)->put(identityUrl($psg), ['platform_id' => '76561198000000657'])->assertRedirect();
    expect(TrooperGameIdentity::query()->sole()->platform_id)->toBe('76561198000000657');

    $this->actingAs($platoonLeader)->delete(identityUrl($psg))->assertRedirect();
    expect(TrooperGameIdentity::query()->count())->toBe(0);
});

it('keeps HQ staff above a section leader off their page and out of their reach', function () {
    $psg = placedTrooper($this->platoon, ['username' => 'Hale.S']);

    $this->actingAs($this->leader)->get('/game-identities')
        ->assertInertia(fn (Assert $page) => $page->has('troopers', 1)->where('troopers.0.id', $this->mine->id));
    $this->actingAs($this->leader)->put(identityUrl($psg), ['platform_id' => '1'])->assertForbidden();

    expect(TrooperGameIdentity::query()->count())->toBe(0);
});

it('lists group members (ELOA, Reservists, New Recruits, staff departments) when the group is in scope', function () {
    $regiment = Unit::factory()->create(['type' => UnitType::Regiment, 'path' => '900/']);
    $members = collect([UnitKind::Eloa, UnitKind::Reserve, UnitKind::Recruit, UnitKind::Staff])->map(function (UnitKind $kind) use ($regiment) {
        $group = Unit::factory()->create(['type' => UnitType::Group, 'kind' => $kind, 'parent_id' => $regiment->id]);
        $group->forceFill(['path' => "900/{$group->id}/"])->save();

        return placedTrooper($group);
    });
    $admin = User::factory()->serving()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->has('troopers', 6)
        ->where('troopers', fn ($rows) => $members->every(fn (Trooper $m) => collect($rows)->firstWhere('id', $m->id)['editable'] === true)));
    $this->actingAs($admin)->put(identityUrl($members->first()), ['platform_id' => '76561198000000009'])->assertRedirect();

    // A section leader's scope holds none of the groups.
    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page->has('troopers', 1));
    $this->actingAs($this->leader)->put(identityUrl($members->last()), ['platform_id' => '1'])->assertForbidden();

    expect(TrooperGameIdentity::query()->count())->toBe(1);
});

it('links the same ID on Hell Let Loose (WW2) and Vietnam, one identity per game per trooper (#431)', function () {
    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('platforms.3', ['value' => 'hll-vietnam', 'label' => 'Hell Let Loose: Vietnam', 'abbreviation' => game('hll-vietnam')->abbreviation, 'idKinds' => ['Steam ID', 'Epic ID', 'Xbox ID', 'PlayStation ID', 'EOS ID'], 'idHints' => ['Steam ID' => 'A Steam ID is 17 digits starting 7656119, for example 76561198012345678.', 'Epic ID' => 'An Epic ID is 32 characters, the digits 0 to 9 and the letters a to f.', 'EOS ID' => 'An EOS ID is 32 characters starting 0002, the digits 0 to 9 and the letters a to f.'], 'accounts' => ['Steam ID' => 'steam', 'Epic ID' => 'epic'], 'requiredKind' => 'EOS ID', 'retired' => false, 'lookup' => false, 'readBy' => null]));

    $body = ['platform_id' => '0002105c01b748ada8d8cf5b32e70093', 'id_kind' => 'Epic ID'];
    $this->actingAs($this->leader)->put(identityUrl($this->mine, 'hll'), $body)->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->leader)->put(identityUrl($this->mine, 'hll-vietnam'), $body)->assertRedirect()->assertSessionHasNoErrors();
    // The same ID for another trooper on the same game is still a collision.
    $this->actingAs($this->leader)->put(identityUrl(placedTrooper($this->section), 'hll-vietnam'), $body)->assertSessionHasErrors('platform_id');

    expect(TrooperGameIdentity::query()->where('trooper_id', $this->mine->id)->pluck('game_id')->all())
        ->toEqualCanonicalizing([game('hll')->id, game('hll-vietnam')->id]);
});

// Add identity opens on the trooper's usual game: the game their unit plays, its own or the nearest
// unit's above, when it is not retired, else the game most of the troopers placed with them have linked.
it('sends each trooper\'s usual game: the game their unit plays, its own or the nearest unit\'s above', function () {
    $this->platoon->forceFill(['game_id' => game('wardogs')->id])->save();

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('troopers.0.game', 'wardogs'));

    // The section's own game is nearer than the platoon's, and wins over what most of the unit has linked.
    $this->section->forceFill(['game_id' => game('arma')->id])->save();
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->mine->id, 'game_id' => game('hll')->id, 'platform_id' => '76561198000000777']);

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('troopers.0.game', 'arma'));
});

it('ignores a unit\'s team label, and a retired unit game, and falls back to the game most of the unit has linked, else none', function () {
    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('troopers.0.game', null));

    // A label naming a game is a team label only now; a retired game on the unit does not count either.
    $retired = Game::factory()->retired()->create(['slug' => 'squad', 'name' => 'Squad']);
    $this->section->forceFill(['label' => 'WARDOGS', 'game_id' => $retired->id])->save();
    $first = placedTrooper($this->section);
    $second = placedTrooper($this->section);
    TrooperGameIdentity::factory()->create(['trooper_id' => $first->id, 'game_id' => game('arma')->id, 'platform_id' => 'arma-1']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $second->id, 'game_id' => game('arma')->id, 'platform_id' => 'arma-2']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $second->id, 'game_id' => $retired->id, 'platform_id' => 'eos-2']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->mine->id, 'game_id' => game('hll')->id, 'platform_id' => '76561198000000777']);

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('troopers', fn ($rows) => collect($rows)->every(fn ($row) => $row['game'] === 'arma')));
});

// Named by name and callsign, since every battalion has an Alpha Company (live review 11DEC26).
it('sends each trooper the game their line unit plays as their main game, and none when it plays none', function () {
    $this->section->forceFill(['game_id' => game('hll-vietnam')->id])->save();

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('troopers.0.mainGame', 'hll-vietnam')
        ->where('troopers.0.mainGameUnit', $this->section->name.' 1/A'));

    // A game picked above the section names the unit that picked it.
    $this->section->forceFill(['game_id' => null])->save();
    $this->platoon->forceFill(['game_id' => game('hll')->id])->save();

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('troopers.0.mainGame', 'hll')
        ->where('troopers.0.mainGameUnit', $this->platoon->name.' '.$this->platoon->callsign));

    // Without a callsign, the name alone.
    $this->platoon->forceFill(['callsign' => null])->save();

    $this->actingAs($this->leader)->get('/game-identities')->assertInertia(fn (Assert $page) => $page
        ->where('troopers.0.mainGameUnit', $this->platoon->name));
});
