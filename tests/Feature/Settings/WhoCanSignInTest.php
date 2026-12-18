<?php

use App\Authorization\PortalRole;
use App\Authorization\SignInRoster;
use App\Commands\SignIn\ConfirmUnheldTitle;
use App\Commands\SignIn\UndoUnheldTitle;
use App\Models\AdminBillet;
use App\Models\AdminBilletStatus;
use App\Models\AuditLogEntry;
use App\Models\PortalRoleGrant;
use App\Models\SignInTitleConfirmation;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\Unit;
use App\Models\UnitActingLead;
use App\Models\UnitCommandMapping;
use App\Models\UnitKind;
use App\Models\UnitOversight;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;

// Administration > Who can sign in: every serving trooper checked against the sign-in rule, with each role that lets
// them in. The list must say exactly what PortalRole::holds() says at sign-in, for the same people.

/** A serving trooper placed on `$at` (or nowhere), with no portal account. */
function wcsTrooper(array $attributes = [], ?Unit $at = null): Trooper
{
    $trooper = Trooper::factory()->create($attributes);
    $trooper->forceFill(['primary_section_id' => $at?->id])->save();

    return $trooper;
}

/** The account a trooper has once they sign in: linked to their milpac, no flag. */
function wcsAccount(Trooper $trooper): User
{
    return User::factory()->create(['cav_id' => $trooper->cav_id]);
}

/** The page's props, read as an Admin. */
function wcsPage(User $admin): array
{
    return test()->actingAs($admin)->get(route('settings.who-can-sign-in'))->assertOk()->viewData('page')['props'];
}

/** The reasons the page gives for one person, as `key detail` strings. */
function wcsReasons(array $props, Trooper|User $who): array
{
    $key = $who instanceof Trooper ? "t{$who->id}" : "u{$who->id}";
    $person = collect($props['people'])->firstWhere('key', $key);
    expect($person)->not->toBeNull("{$key} is not listed");

    return collect($person['reasons'])->map(fn (array $r) => trim("{$r['key']} {$r['detail']}"))->all();
}

beforeEach(function () {
    config()->set('portal.sign_in_requires_role', true);
    config()->set('portal.sign_in_billet_titles', ['DEVCOM Lead', 'Lead Support Coordinator', 'RDC Commander']);
    config()->set('portal.admin_billet_titles', ['S6 1IC', 'S6 2IC']);

    $units = app(UnitRepository::class);
    $this->regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $this->regiment->id);
    $this->company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $this->battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $this->platoon->id);
    $this->closed = $units->create(UnitType::Section, '2nd Section', '2/1/A/1-7', $this->platoon->id);
    $units->setDeactivated($this->closed, now(), null);
    $this->s1 = $units->create(UnitType::Group, 'S1 Department', 'S1', $this->regiment->id, UnitKind::Staff);

    $this->admin = User::factory()->admin()->create(['username' => 'Admin.A']);
    $this->leader = User::factory()->commanding($this->section)->create();
    $this->newLeader = wcsTrooper(['cav_position_id' => UnitCommandMapping::factory()->create(['unit_id' => $this->platoon->id])->cav_position_id]);
    $this->closedLeader = wcsTrooper(['cav_position_id' => UnitCommandMapping::factory()->create(['unit_id' => $this->closed->id])->cav_position_id]);
    $this->acting = wcsTrooper(['billet' => 'Rifleman']);
    UnitActingLead::query()->create(['unit_id' => $this->platoon->id, 'trooper_id' => $this->acting->id, 'assigned_by' => null]);
    $this->granted = User::factory()->serving()->create();
    PortalRoleGrant::factory()->create(['user_id' => $this->granted->id, 'unit_id' => $this->s1->id]);
    $this->grantedClosed = User::factory()->serving()->create();
    PortalRoleGrant::factory()->create(['user_id' => $this->grantedClosed->id, 'unit_id' => $this->closed->id]);
    $this->overseer = wcsTrooper(['billet' => 'Regimental Adjutant']);
    UnitOversight::query()->create(['unit_id' => $this->battalion->id, 'trooper_id' => $this->overseer->id]);
    $this->chief = wcsTrooper(['billet' => 'Regimental Chief of Staff', 'cav_position_id' => 9010], $this->regiment);
    AdminBillet::query()->create(['cav_position_id' => 9010, 'proposed_title' => 'Regimental Chief of Staff', 'proposed_group_title' => AdminBillet::REGIMENTAL_HQ, 'status' => AdminBilletStatus::Pending]);
    $this->s6 = wcsTrooper(['billet' => 'S6 1IC', 'cav_position_id' => 9050]);
    AdminBillet::query()->create(['cav_position_id' => 9050, 'title' => 'S6 1IC', 'group_title' => 'Support Attachment', 'proposed_title' => 'S6 1IC', 'proposed_group_title' => 'Support Attachment', 'status' => AdminBilletStatus::Approved]);
    $this->battalionStaff = wcsTrooper(['billet' => '1-7 S1 Clerk'], $this->battalion);
    $this->companyStaff = wcsTrooper(['billet' => 'Company Clerk'], $this->company);
    $this->devcomLead = wcsTrooper(['billet' => 'DEVCOM Lead']);
    // A listed title held as a secondary billet lets its holder in like a primary one; a plain secondary does not.
    $this->secondaryLsc = wcsTrooper(['billet' => 'Rifleman', 'secondary_billets' => ['NCOA Instructor', 'Lead Support Coordinator']], $this->section);
    $this->secondaryOnly = wcsTrooper(['billet' => 'Rifleman', 'secondary_billets' => ['NCOA Instructor']], $this->section);
    $this->psg = wcsTrooper(['billet' => 'Platoon Sergeant 1/A/1-7'], $this->platoon);
    $this->rifleman = wcsTrooper(['billet' => 'Rifleman'], $this->section);
    $this->riflemanUser = wcsAccount($this->rifleman);
    $this->departed = wcsTrooper(['billet' => 'Platoon Leader 1/A/1-7', 'status' => TrooperStatus::Inactive]);
});

it('lists every serving trooper with each role that lets them sign in', function () {
    $props = wcsPage($this->admin);

    expect(wcsReasons($props, $this->admin))->toBe(['admin'])
        ->and(wcsReasons($props, Trooper::query()->where('cav_id', $this->leader->cav_id)->sole()))->toBe(['leads 1/1/A/1-7'])
        ->and(wcsReasons($props, $this->newLeader))->toBe(['leads 1/A/1-7'])
        ->and(wcsReasons($props, $this->closedLeader))->toBe([])
        ->and(wcsReasons($props, $this->acting))->toBe(['acting_lead 1/A/1-7'])
        ->and(wcsReasons($props, Trooper::query()->where('cav_id', $this->granted->cav_id)->sole()))->toBe(['staff_grant S1'])
        ->and(wcsReasons($props, Trooper::query()->where('cav_id', $this->grantedClosed->cav_id)->sole()))->toBe([])
        ->and(wcsReasons($props, $this->overseer))->toBe(['oversight 1-7'])
        ->and(wcsReasons($props, $this->chief))->toBe(['regimental_hq'])
        ->and(wcsReasons($props, $this->s6))->toBe(['admin_billet S6 1IC', 's6_hq S6 1IC'])
        ->and(wcsReasons($props, $this->battalionStaff))->toBe(['battalion_hq 1-7', 'hq_staff 1-7'])
        ->and(wcsReasons($props, $this->companyStaff))->toBe(['hq_staff A/1-7'])
        ->and(wcsReasons($props, $this->devcomLead))->toBe(['title DEVCOM Lead'])
        ->and(wcsReasons($props, $this->psg))->toBe(['title PSG', 'hq_staff 1/A/1-7'])
        ->and(wcsReasons($props, $this->secondaryLsc))->toBe(['title Lead Support Coordinator'])
        ->and(wcsReasons($props, $this->secondaryOnly))->toBe([])
        ->and(wcsReasons($props, $this->rifleman))->toBe([]);

    $people = collect($props['people']);
    expect($people->pluck('key'))->not->toContain("t{$this->departed->id}")
        ->and($people->firstWhere('key', "t{$this->newLeader->id}")['account'])->toBeFalse()
        ->and($people->firstWhere('key', "t{$this->rifleman->id}")['account'])->toBeTrue()
        ->and($props['servingCount'])->toBe(Trooper::query()->whereIn('status', TrooperStatus::servingValues())->count())
        ->and($props['ruleOn'])->toBeTrue()
        ->and($people->firstWhere('key', "t{$this->secondaryLsc->id}")['secondaryBillets'])->toBe(['NCOA Instructor', 'Lead Support Coordinator'])
        ->and($people->firstWhere('key', "t{$this->rifleman->id}")['secondaryBillets'])->toBe([]);
});

it('agrees with the sign-in rule for every person it lists', function () {
    $role = app(PortalRole::class);
    ['people' => $people] = app(SignInRoster::class)->read();

    $checked = $people->map(function (array $person) use ($role) {
        // Someone who never signed in is asked as the account their first sign-in makes: their milpac link, no flag.
        $user = $person['user'] ?? (new User)->forceFill(['cav_id' => $person['trooper']->cav_id, 'is_admin' => false]);

        return [$person['trooper']?->display_name ?? $user->username, $role->holds($user), $person['reasons'] !== []];
    });

    expect($checked)->toHaveCount(Trooper::query()->whereIn('status', TrooperStatus::servingValues())->count() + 1);
    foreach ($checked as [$name, $holds, $listed]) {
        expect($listed)->toBe($holds, "{$name}: the sign-in rule says ".($holds ? 'yes' : 'no'));
    }
});

it('shows who holds each title that counts by name, and a title nobody holds', function () {
    $titles = collect(wcsPage($this->admin)['titles'])->keyBy('title');

    expect($titles->keys()->all())->toBe(['S6 1IC', 'S6 2IC', 'DEVCOM Lead', 'Lead Support Coordinator', 'RDC Commander'])
        ->and($titles['S6 1IC']['kind'])->toBe('s6')
        ->and($titles['DEVCOM Lead']['kind'])->toBe('listed')
        ->and(collect($titles['S6 1IC']['holders'])->pluck('trooperId')->all())->toBe([$this->s6->id])
        ->and(collect($titles['DEVCOM Lead']['holders'])->pluck('trooperId')->all())->toBe([$this->devcomLead->id])
        ->and(collect($titles['Lead Support Coordinator']['holders'])->pluck('trooperId')->all())->toBe([$this->secondaryLsc->id])
        ->and($titles['Lead Support Coordinator']['holders'][0]['billet'])->toBe('Lead Support Coordinator')
        ->and($titles['RDC Commander']['holders'])->toBe([]);
});

it('says when the sign-in rule is off', function () {
    config()->set('portal.sign_in_requires_role', false);

    expect(wcsPage($this->admin)['ruleOn'])->toBeFalse();
});

it('is for Admins only', function () {
    $this->actingAs($this->leader)->get(route('settings.who-can-sign-in'))->assertForbidden();
    $this->actingAs($this->granted)->get(route('settings.who-can-sign-in'))->assertForbidden();
});

it('lets an Admin confirm a title nobody holds, with the reason shown instead of the warning, and take it back', function () {
    $this->actingAs($this->admin)
        ->post(route('settings.who-can-sign-in.confirm'), ['title' => 'rdc commander', 'reason' => 'Vacant until the RDC is staffed again'])
        ->assertRedirect(route('settings.who-can-sign-in'));

    $titles = collect(wcsPage($this->admin)['titles'])->keyBy('title');
    expect($titles['RDC Commander']['confirmation'])->toMatchArray(['reason' => 'Vacant until the RDC is staffed again', 'by' => 'Admin.A'])
        ->and($titles['S6 2IC']['confirmation'])->toBeNull();

    $entry = AuditLogEntry::query()->where('action', ConfirmUnheldTitle::ACTION)->sole();
    expect($entry->reason)->toBe('Vacant until the RDC is staffed again')
        ->and($entry->actor_id)->toBe($this->admin->id);

    $this->actingAs($this->admin)
        ->delete(route('settings.who-can-sign-in.unconfirm'), ['title' => 'RDC Commander', 'reason' => 'Someone was named'])
        ->assertRedirect(route('settings.who-can-sign-in'));

    expect(collect(wcsPage($this->admin)['titles'])->keyBy('title')['RDC Commander']['confirmation'])->toBeNull()
        ->and(AuditLogEntry::query()->where('action', UndoUnheldTitle::ACTION)->count())->toBe(1)
        ->and(SignInTitleConfirmation::query()->count())->toBe(0);
});

it('refuses to confirm a title someone holds, one not on the list, one confirmed already, or without a reason', function () {
    $confirm = fn (array $data) => $this->actingAs($this->admin)->post(route('settings.who-can-sign-in.confirm'), $data);

    $confirm(['title' => 'DEVCOM Lead', 'reason' => 'x'])->assertSessionHasErrors('title');
    $confirm(['title' => 'Chief Cook', 'reason' => 'x'])->assertSessionHasErrors('title');
    $confirm(['title' => 'RDC Commander', 'reason' => ''])->assertSessionHasErrors('reason');
    $confirm(['title' => 'RDC Commander', 'reason' => 'Vacant'])->assertSessionHasNoErrors();
    $confirm(['title' => 'RDC Commander', 'reason' => 'Again'])->assertSessionHasErrors('title');
    $this->actingAs($this->admin)->delete(route('settings.who-can-sign-in.unconfirm'), ['title' => 'S6 2IC', 'reason' => 'x'])->assertSessionHasErrors('title');

    expect(SignInTitleConfirmation::query()->count())->toBe(1)
        ->and(AuditLogEntry::query()->whereIn('action', [ConfirmUnheldTitle::ACTION, UndoUnheldTitle::ACTION])->count())->toBe(1);
});

it('hides a confirmation while someone holds the title', function () {
    SignInTitleConfirmation::query()->create(['title_key' => 'devcom lead', 'title' => 'DEVCOM Lead', 'reason' => 'Old', 'confirmed_by' => $this->admin->id]);

    expect(collect(wcsPage($this->admin)['titles'])->keyBy('title')['DEVCOM Lead']['confirmation'])->toBeNull();
});

it('lets only an Admin confirm a title', function () {
    $this->actingAs($this->leader)->post(route('settings.who-can-sign-in.confirm'), ['title' => 'RDC Commander', 'reason' => 'x'])->assertForbidden();
    $this->actingAs($this->granted)->delete(route('settings.who-can-sign-in.unconfirm'), ['title' => 'RDC Commander', 'reason' => 'x'])->assertForbidden();

    expect(SignInTitleConfirmation::query()->count())->toBe(0);
});
