<?php

use App\Authorization\PortalRole;
use App\Authorization\ServingSession;
use App\Integration\Cav\Data\RosterType;
use App\Models\PortalRoleGrant;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\UnitCommandMapping;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Sync\SyncRosterHandler;

/**
 * The sign-in gate holds for the whole session: a member the roster cache later shows departed, or a
 * non-Admin with no milpac link at all, is bounced on their next request, while Admins and linked users
 * the cache does not know are left alone.
 */
it('ends the session of a member the cache now shows departed', function () {
    $user = User::factory()->serving()->create();

    $this->actingAs($user)->get(route('home'))->assertOk();

    Trooper::query()->where('cav_id', $user->cav_id)->update(['status' => TrooperStatus::Inactive->value]);

    $this->get(route('home'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', 'Your forum account is not linked to a serving 7Cav milpac.');
    $this->assertGuest();
});

it('ends a former holder\'s session before a reassigned Cav id can confer its new billet', function () {
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $oldSection = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $regiment->id);
    $newSection = $units->create(UnitType::Section, '2nd Section', '2/1/A/1-7', $regiment->id);
    $oldHolder = User::factory()->commanding($oldSection)->create();
    $newPosition = UnitCommandMapping::factory()->create(['unit_id' => $newSection->id]);

    $this->actingAs($oldHolder)->get(route('roster.index', $oldSection->id))->assertOk();

    // Roster sync upserts by cav_id, replacing the forum identity and billet in this row.
    $cached = Trooper::query()->where('cav_id', $oldHolder->cav_id)->sole();
    app(TrooperRepository::class)->sync([[
        'cav_id' => $cached->cav_id,
        'forum_user_id' => $oldHolder->forum_user_id + 1,
        'rank' => $cached->rank,
        'mos' => $cached->mos,
        'tis' => $cached->tis,
        'tig' => $cached->tig,
        'cav_position_id' => $newPosition->cav_position_id,
        'status' => TrooperStatus::Combat,
    ]], [$oldHolder->cav_id]);

    expect(app(ServingSession::class)->mustEndAmong(collect([$oldHolder]))->all())->toBe([$oldHolder->id]);

    $this->get(route('roster.index', $newSection->id))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', 'Your forum account is not linked to a serving 7Cav milpac.');
    $this->assertGuest();
});

it('never ends an Admin session over roster data', function () {
    $admin = User::factory()->admin()->serving()->create();
    Trooper::query()->where('cav_id', $admin->cav_id)->update(['status' => TrooperStatus::Inactive->value]);

    $this->actingAs($admin)->get(route('home'))->assertOk();
});

it('ends a flag Admin session when its Cav id now belongs to another forum identity', function () {
    $admin = User::factory()->admin()->serving()->create();
    $this->actingAs($admin)->get(route('home'))->assertOk();

    Trooper::query()->where('cav_id', $admin->cav_id)->update(['forum_user_id' => $admin->forum_user_id + 1]);

    $this->get(route('home'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('keeps a session whose cached trooper has no forum account recorded yet', function () {
    $user = User::factory()->serving()->create();
    Trooper::query()->where('cav_id', $user->cav_id)->update(['forum_user_id' => null]);

    $this->actingAs($user)->get(route('home'))->assertOk();
});

it('never ends an Admin session for want of a milpac link', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('home'))->assertOk();
});

it('ends the session of a non-Admin with no milpac link, such as an Admin whose flag was revoked', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user)->get(route('home'))->assertOk();

    $user->forceFill(['is_admin' => false])->save();

    $this->get(route('home'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', 'Your forum account is not linked to a serving 7Cav milpac.');
    $this->assertGuest();
});

it('answers a background fetch with a 401 when it ends the session, not a redirect it cannot follow', function () {
    $user = User::factory()->serving()->create();
    Trooper::query()->where('cav_id', $user->cav_id)->update(['status' => TrooperStatus::Inactive->value]);

    $this->actingAs($user)->getJson('/view-as/options')
        ->assertUnauthorized()
        ->assertJson(['message' => 'Your forum account is not linked to a serving 7Cav milpac.']);
    $this->assertGuest();
});

it('lets through a user the cache holds no trooper for, such as one admitted live ahead of the sync', function () {
    $user = User::factory()->create(['cav_id' => 987654]);

    $this->actingAs($user)->get(route('home'))->assertOk();
});

it('judges serving standing the same way in the sign-in gate and the roster sync', function (?RosterType $roster) {
    $statusFor = new ReflectionMethod(SyncRosterHandler::class, 'statusFor');

    expect($statusFor->invoke(app(SyncRosterHandler::class), $roster)->isServing())
        ->toBe($roster?->isServing() ?? false);
})->with([...array_map(fn (RosterType $r) => [$r], RosterType::cases()), 'unrecognised' => [null]]);

// The portal is for leadership (13DEC26, `portal.sign_in_requires_role`, pinned off for the other tests): a serving
// trooper with no role in it has no session.

it('ends the session of a serving trooper who holds no role in the portal', function () {
    config()->set('portal.sign_in_requires_role', true);
    $user = User::factory()->serving()->create();

    $this->actingAs($user)->get(route('home'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', PortalRole::MESSAGE);
    $this->assertGuest();
});

it('answers a JSON request from a trooper with no role with a 401', function () {
    config()->set('portal.sign_in_requires_role', true);

    $this->actingAs(User::factory()->serving()->create())->getJson('/notifications')
        ->assertStatus(401)
        ->assertJsonPath('message', PortalRole::MESSAGE);
});

it('keeps the session of everyone with a role', function (Closure $make) {
    config()->set('portal.sign_in_requires_role', true);
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $regiment->id);
    $section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $company->id);

    $this->actingAs($make($section, $company))->get(route('home'))->assertOk();
})->with([
    'an Admin' => [fn () => User::factory()->admin()->create()],
    'a leader by billet' => [fn ($section) => User::factory()->commanding($section)->create()],
    'a staff grant holder' => [function ($section) {
        $user = User::factory()->serving()->create();
        PortalRoleGrant::factory()->create(['user_id' => $user->id, 'unit_id' => $section->id]);

        return $user;
    }],
    'S6 HQ by billet title' => [function () {
        $user = User::factory()->serving()->create();
        Trooper::query()->where('cav_id', $user->cav_id)->update(['billet' => 's6 2ic']);

        return $user;
    }],
    ...collect([
        'DEVCOM 1IC', 'DEVCOM 2IC', 'DEVCOM Lead', 'devcom lead Charlie', 'Lead Support Coordinator', 'RDC Commander',
        'Auxiliary Commander', 'Auxiliary Executive Officer', 'Auxiliary Sergeant Major', '2-7 Sergeant Major',
        'Assistant Section Leader 1/1/A/1-7', 'Platoon Sergeant 1/A/1-7',
    ])->mapWithKeys(fn (string $billet) => ["the billet {$billet}" => [function () use ($billet) {
        $user = User::factory()->serving()->create();
        Trooper::query()->where('cav_id', $user->cav_id)->update(['billet' => $billet]);

        return $user;
    }]])->all(),
    'company HQ staff, who send a staff report' => [function ($section, $company) {
        $user = User::factory()->serving()->create();
        Trooper::query()->where('cav_id', $user->cav_id)->update(['primary_section_id' => $company->id]);

        return $user;
    }],
]);

it('signs a leader out on the next request once their billet no longer commands anything', function () {
    config()->set('portal.sign_in_requires_role', true);
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $regiment->id);
    $leader = User::factory()->commanding($section)->create();

    $this->actingAs($leader)->get(route('home'))->assertOk();

    Trooper::query()->where('cav_id', $leader->cav_id)->update(['cav_position_id' => null]);

    $this->get(route('home'))->assertRedirect(route('login'))->assertSessionHas('error', PortalRole::MESSAGE);
    $this->assertGuest();
});

it('keeps out a trooper whose billet is not a leadership one', function (string $billet) {
    config()->set('portal.sign_in_requires_role', true);
    $user = User::factory()->serving()->create();
    Trooper::query()->where('cav_id', $user->cav_id)->update(['billet' => $billet]);

    $this->actingAs($user)->get(route('home'))->assertRedirect(route('login'));
})->with(['Rifleman', 'Combat Medic', 'DEVCOM Leadership Trainee', 'Support Coordinator']);

it('lets every serving trooper in while the rule is off', function () {
    config()->set('portal.sign_in_requires_role', false);

    $this->actingAs(User::factory()->serving()->create())->get(route('home'))->assertOk();
});
