<?php

use App\Models\AuditLogEntry;
use App\Models\IcsAutoAdd;
use App\Models\IcsBotSend;
use App\Models\IcsRecord;
use App\Models\PlacementSource;
use App\Models\Trooper;
use App\Models\TrooperPlacement;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

// Epic 11: a leader sends a trooper their ICS as a forum conversation started from the leader's own forum account
// (15DEC26), with the section's SL and ASL on it. Off by default; one per trooper and section unless the first failed; every step audited.

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-15 12:00:00');
    config(['portal.forum_pm' => true, 'services.sevencav.pm_api_key' => 'pm-key', 'services.sevencav.base_url' => 'https://forum.test']);

    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $battalion = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $regiment->id);
    $this->company = $units->create(UnitType::Company, 'Bravo Company', 'B/2-7', $battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/B/2-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/B/2-7', $this->platoon->id);

    $this->sl = User::factory()->commanding($this->section, ['username' => 'Vasquez.R'])->create();
    $this->pl = User::factory()->commanding($this->platoon)->create();
    $this->outsider = User::factory()->commanding($units->create(UnitType::Section, '2nd Section', '2/1/B/2-7', $this->platoon->id))->create();

    $this->newbie = Trooper::factory()->create(['username' => 'Reyes.M', 'primary_section_id' => $this->section->id]);
    TrooperPlacement::query()->create(['trooper_id' => $this->newbie->id, 'unit_id' => $this->section->id, 'placed_from' => '2026-12-14 06:00:00', 'source' => PlacementSource::Sync->value]);

    $this->sent = [];
    MockClient::global([
        '*/api/conversations/' => function ($pending) {
            $this->sent[] = [...$pending->body()->all(), 'as' => $pending->headers()->get('XF-Api-User')];

            return MockResponse::make(['conversation' => ['conversation_id' => 77]]);
        },
        '*/api/conversations/77/invite' => MockResponse::make(['success' => true]),
    ]);
});

afterEach(function () {
    MockClient::destroyGlobal();
    CarbonImmutable::setTestNow();
});

function botSend(object $test, User $user, array $messages)
{
    return $test->actingAs($user)->post("/ics/{$test->section->id}/bot", ['messages' => $messages]);
}

it('sends the ICS from the leader\'s own account to the trooper and the SL, and marks the trooper sent', function () {
    botSend($this, $this->pl, [$this->newbie->id => 'Welcome aboard'])->assertSessionHasNoErrors();

    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['title'])->toBe('ICS: 1/1/B/2-7')
        ->and($this->sent[0]['message'])->toBe('Welcome aboard')
        ->and($this->sent[0]['as'])->toBe((string) $this->pl->forum_user_id)
        ->and(array_map('intval', $this->sent[0]['recipient_ids']))->toContain($this->newbie->forum_user_id, $this->sl->forum_user_id)
        ->not->toContain($this->pl->forum_user_id);

    $record = IcsRecord::query()->sole();
    expect($record->sent_via)->toBe(IcsRecord::VIA_BOT)
        ->and($record->conversation_id)->toBe(77)
        ->and($record->sent_by)->toBe($this->pl->id)
        ->and(IcsBotSend::query()->sole()->status)->toBe(IcsBotSend::SENT)
        ->and(AuditLogEntry::query()->pluck('action')->all())->toContain('ics.bot_queued', 'ics.bot_sent');
});

it('sends one per trooper and section: a second send is refused', function () {
    botSend($this, $this->sl, [$this->newbie->id => 'Hi']);
    botSend($this, $this->sl, [$this->newbie->id => 'Hi again'])->assertSessionHasErrors('ics');

    expect($this->sent)->toHaveCount(1);
});

it('is refused while switched off, outside the write scope, and for a trooper with no forum account', function () {
    config(['portal.forum_pm' => false]);
    botSend($this, $this->sl, [$this->newbie->id => 'Hi'])->assertSessionHasErrors('ics');

    config(['portal.forum_pm' => true]);
    botSend($this, $this->outsider, [$this->newbie->id => 'Hi'])->assertForbidden();

    $this->newbie->forceFill(['forum_user_id' => null])->save();
    botSend($this, $this->sl, [$this->newbie->id => 'Hi'])->assertSessionHasErrors('ics');

    expect($this->sent)->toBe([])->and(IcsBotSend::query()->count())->toBe(0);
});

it('fails with the reason, and does not retry, when the forum refuses', function () {
    MockClient::destroyGlobal();
    MockClient::global(['*' => MockResponse::make(['errors' => [['code' => 'no_permission']]], 403)]);

    botSend($this, $this->sl, [$this->newbie->id => 'Hi'])->assertSessionHasNoErrors();

    $send = IcsBotSend::query()->sole();
    expect($send->status)->toBe(IcsBotSend::FAILED)
        ->and($send->attempts)->toBe(1)
        ->and(IcsRecord::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->pluck('action')->all())->toContain('ics.bot_failed');

    // A failed one may be sent again.
    MockClient::destroyGlobal();
    MockClient::global(['*' => MockResponse::make(['conversation' => ['conversation_id' => 78]])]);
    botSend($this, $this->sl, [$this->newbie->id => 'Hi'])->assertSessionHasNoErrors();
    expect(IcsBotSend::query()->sole()->status)->toBe(IcsBotSend::SENT);
});

it('tries again only while the forum was never reached, then fails', function () {
    MockClient::destroyGlobal();
    MockClient::global(['*' => MockResponse::make([], 503)]);

    botSend($this, $this->sl, [$this->newbie->id => 'Hi']);

    $send = IcsBotSend::query()->sole();
    expect($send->status)->toBe(IcsBotSend::FAILED)->and($send->attempts)->toBe(4);
});

it('adds a platoon leader with auto-add on, and lets them join an earlier PM', function () {
    $this->actingAs($this->pl)->post("/ics/units/{$this->platoon->id}/auto-add", ['on' => true])->assertSessionHasNoErrors();

    botSend($this, $this->sl, [$this->newbie->id => 'Hi']);
    expect(array_map('intval', $this->sent[0]['recipient_ids']))->toContain($this->pl->forum_user_id);

    // Off again, and the PL is already on this one: joining changes nothing.
    $this->actingAs($this->pl)->post("/ics/units/{$this->platoon->id}/auto-add", ['on' => false]);
    $this->actingAs($this->pl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/join")->assertSessionHasNoErrors();

    expect(AuditLogEntry::query()->pluck('action')->all())->toContain('ics.auto_add_on', 'ics.auto_add_off')->not->toContain('ics.bot_joined');
});

it('lets a section leader join a PM they are not on', function () {
    botSend($this, $this->sl, [$this->newbie->id => 'Hi']);

    $this->actingAs($this->pl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/join")->assertSessionHasNoErrors();

    expect(IcsBotSend::query()->sole()->hasRecipient($this->pl->forum_user_id))->toBeTrue()
        ->and(AuditLogEntry::query()->pluck('action')->all())->toContain('ics.bot_joined');
});

it('shows the page what it can send, and the sent row with its conversation', function () {
    botSend($this, $this->sl, [$this->newbie->id => 'Hi']);

    $this->actingAs($this->sl)->get('/ics')->assertInertia(fn (Assert $page) => $page
        ->where('bot.available', true)
        ->where('troopers.0.hasForum', true)
        ->where('troopers.0.sent.via', 'bot')
        ->where('troopers.0.sent.conversationUrl', 'https://forum.test/conversations/77/')
        ->where('troopers.0.bot.status', 'sent')
        ->where('troopers.0.bot.joined', true));

    $this->actingAs($this->pl)->get("/ics?section={$this->section->id}")->assertInertia(fn (Assert $page) => $page
        ->where('bot.autoAdd.0.unitId', $this->platoon->id)
        ->where('bot.autoAdd.0.on', false));
});

it('keeps Send PM greyed out while switched off', function () {
    config(['portal.forum_pm' => false]);

    $this->actingAs($this->sl)->get('/ics')->assertInertia(fn (Assert $page) => $page
        ->where('bot.available', false)
        ->where('troopers.0.bot', null));
});

it('ends Always add me once the leader no longer commands the unit', function () {
    $this->actingAs($this->pl)->post("/ics/units/{$this->platoon->id}/auto-add", ['on' => true])->assertSessionHasNoErrors();
    // Reassigned: their billet no longer maps to the platoon.
    Trooper::query()->where('cav_id', $this->pl->cav_id)->update(['cav_position_id' => null]);

    botSend($this, $this->sl, [$this->newbie->id => 'Hi']);

    expect(array_map('intval', $this->sent[0]['recipient_ids']))->not->toContain($this->pl->forum_user_id)
        ->and(IcsAutoAdd::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->pluck('action')->all())->toContain('ics.auto_add_ended');
});

it('lets a company leader turn on Always add me, but not on a section', function () {
    $co = User::factory()->commanding($this->company)->create();

    $this->actingAs($co)->post("/ics/units/{$this->company->id}/auto-add", ['on' => true])->assertSessionHasNoErrors();
    $this->actingAs($this->sl)->post("/ics/units/{$this->section->id}/auto-add", ['on' => true])->assertSessionHasErrors('ics');

    botSend($this, $this->sl, [$this->newbie->id => 'Hi']);
    expect(array_map('intval', $this->sent[0]['recipient_ids']))->toContain($co->forum_user_id);
});
