<?php

use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\Requests\SendDirectMessagesRequest;
use App\Models\AuditLogEntry;
use App\Models\DiscordLink;
use App\Models\DiscordMessage;
use App\Models\DiscordSubscription;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Notifications\FeedFailing;
use App\Notifications\Reminder;
use App\Notifications\RollcallReplied;
use App\Support\Audit\ActingFor;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

// Epic 9.4: each new notification in the bell also goes to Discord for whoever turned that on in the bell, and the
// bell's Discord options themselves.

beforeEach(function () {
    $this->user = User::factory()->admin()->create(['username' => 'Mercer.J', 'forum_user_id' => 501]);
});

function notifyCavbot(): void
{
    config(['services.cavbot' => ['base_url' => 'https://bot.example.test', 'api_key' => 'secret']]);
    app()->forgetInstance(CavbotApi::class);
}

function subscribe(User $user, string $topic): void
{
    DiscordSubscription::query()->create(['forum_user_id' => $user->forum_user_id, 'topic' => $topic, 'via' => 'portal']);
}

it('shows no Discord options and sends nothing without cavbot2', function () {
    subscribe($this->user, DiscordSubscription::NOTIFICATIONS);
    $mock = MockClient::global([]);

    $this->actingAs($this->user)->getJson('/notifications')->assertOk()->assertJsonPath('discord', null);
    $this->actingAs($this->user)->postJson('/notifications/discord', ['topic' => 'notifications', 'on' => true])->assertNotFound();

    $this->user->notify(new FeedFailing('The CRCON feed failed.', '/settings/servers'));

    $mock->assertNothingSent();
    expect(DiscordMessage::query()->count())->toBe(0);
});

it('lets a person turn each kind on and off themselves, off until they do, audited', function () {
    notifyCavbot();

    $this->actingAs($this->user)->getJson('/notifications')
        ->assertJsonPath('discord', ['reminders' => false, 'notifications' => false, 'unlinked' => false]);

    $this->actingAs($this->user)->postJson('/notifications/discord', ['topic' => 'notifications', 'on' => true])
        ->assertOk()->assertJsonPath('discord.notifications', true)->assertJsonPath('discord.reminders', false);
    $this->actingAs($this->user)->postJson('/notifications/discord', ['topic' => 'notifications', 'on' => true])->assertOk();
    $this->actingAs($this->user)->postJson('/notifications/discord', ['topic' => 'reminders', 'on' => true])->assertOk();
    $this->actingAs($this->user)->postJson('/notifications/discord', ['topic' => 'notifications', 'on' => false])
        ->assertOk()->assertJsonPath('discord', ['reminders' => true, 'notifications' => false, 'unlinked' => false]);

    expect(DiscordSubscription::query()->pluck('topic')->all())->toBe(['reminders'])
        ->and(AuditLogEntry::query()->where('action', 'discord.subscription.on')->count())->toBe(2)
        ->and(AuditLogEntry::query()->where('action', 'discord.subscription.off')->count())->toBe(1);

    $this->actingAs($this->user)->postJson('/notifications/discord', ['topic' => 'everything', 'on' => true])->assertStatus(422);
});

it('says when CavBot has no Discord account linked to their forum account', function () {
    notifyCavbot();
    DiscordLink::query()->create(['forum_user_id' => 501, 'linked' => false, 'checked_at' => now()]);

    $this->actingAs($this->user)->getJson('/notifications')->assertJsonPath('discord.unlinked', true);
});

it('refuses to change it during act as', function () {
    notifyCavbot();
    $admin = User::factory()->admin()->create(['forum_user_id' => 502]);
    $section = Unit::factory()->create(['type' => UnitType::Section]);
    $this->actingAs($admin)->post('/act-as', ['kind' => 'unit', 'id' => $section->id])->assertRedirect('/home');

    $this->actingAs($admin)->postJson('/notifications/discord', ['topic' => 'notifications', 'on' => true])->assertForbidden();
    expect(DiscordSubscription::query()->count())->toBe(0);
});

it('sends a new notification to Discord once, with its text and a full link, and keeps it unread in the bell', function () {
    notifyCavbot();
    subscribe($this->user, DiscordSubscription::NOTIFICATIONS);
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [501], 'unknown' => []])]);

    $this->user->notify(new FeedFailing('The CRCON feed failed 3 reads in a row.', '/settings/servers'));

    $mock->assertSentCount(1);
    $mock->assertSent(fn ($request, $response) => $response->getPendingRequest()->body()->all() === [
        'recipients' => [['forum_user_id' => 501, 'username' => 'Mercer.J']],
        'message' => 'The CRCON feed failed 3 reads in a row.',
        'url' => url('/settings/servers'),
        'reason' => 'notification',
    ]);

    $logged = DiscordMessage::query()->sole();
    expect($logged->outcome)->toBe('sent')
        ->and($logged->user_id)->toBe($this->user->id)
        ->and($logged->subject)->toBe('notification:'.$this->user->notifications()->sole()->id)
        ->and($this->user->unreadNotifications()->count())->toBe(1)
        ->and(AuditLogEntry::query()->where('action', 'discord.message.notification')->count())->toBe(1);
});

it('sends nothing to someone who did not turn it on', function () {
    notifyCavbot();
    subscribe($this->user, DiscordSubscription::REMINDERS);
    $mock = MockClient::global([]);

    $this->user->notify(new FeedFailing('The CRCON feed failed.', '/settings/servers'));

    $mock->assertNothingSent();
});

it('leaves out roll call reply alerts, and reminders for someone who gets Discord reminders already', function () {
    notifyCavbot();
    subscribe($this->user, DiscordSubscription::NOTIFICATIONS);
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [501], 'unknown' => []])]);

    $this->user->notify(new RollcallReplied('Able.A can\'t attend.', '/rollcall/1'));
    $this->user->notify(new Reminder('reports:2026-10-03', 'Due 2359Z today: your staff report.', '/staff-report'));
    $mock->assertSentCount(1);

    subscribe($this->user, DiscordSubscription::REMINDERS);
    $this->user->notify(new Reminder('reports:2026-10-10', 'Due 2359Z today: your staff report.', '/staff-report'));
    $mock->assertSentCount(1);
});

it('sends nothing for a notification sent while an Admin acts as someone', function () {
    notifyCavbot();
    subscribe($this->user, DiscordSubscription::NOTIFICATIONS);
    $mock = MockClient::global([]);
    app(ActingFor::class)->set(User::factory()->admin()->create()->id, $this->user->id);

    $this->user->notify(new FeedFailing('The CRCON feed failed.', '/settings/servers'));

    $mock->assertNothingSent();
    app(ActingFor::class)->clear();
});

it('keeps the notification in the bell and logs nothing when cavbot2 is down, so a retry sends it', function () {
    notifyCavbot();
    subscribe($this->user, DiscordSubscription::NOTIFICATIONS);
    MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['error' => 'down'], 503)]);

    $this->user->notify(new FeedFailing('The CRCON feed failed.', '/settings/servers'));

    expect($this->user->notifications()->count())->toBe(1)
        ->and(DiscordMessage::query()->count())->toBe(0);
});

it('logs a notification to someone with no Discord linked as such, and asks no more until that changes', function () {
    notifyCavbot();
    subscribe($this->user, DiscordSubscription::NOTIFICATIONS);
    $mock = MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['sent' => [], 'unknown' => [501]])]);

    $this->user->notify(new FeedFailing('The CRCON feed failed.', '/settings/servers'));
    $this->user->notify(new FeedFailing('The CRCON feed is back.', '/settings/servers', true));

    $mock->assertSentCount(1);
    expect(DiscordMessage::query()->sole()->outcome)->toBe('unlinked');
});
