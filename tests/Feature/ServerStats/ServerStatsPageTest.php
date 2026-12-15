<?php

use App\Models\GameServer;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\User;
use App\Repositories\ServerStatsRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

// The Server stats page: for everyone who can sign in, from the stored hours. A member is a player whose platform ID
// is linked to a trooper for the game (without case); everyone else is a guest. No platform ID reaches the page.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 12:05:00', 'UTC'));
    $this->hll = game('hll');
    $this->public = GameServer::factory()->create(['game_id' => $this->hll->id, 'selected' => true, 'name' => 'Public 1']);
    $this->training = GameServer::factory()->trainingFor($this->hll->id)->create(['name' => 'Training']);
    $this->trooper = Trooper::factory()->create(['username' => 'Brandt.K', 'rank_short' => 'SGT']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->trooper->id, 'game_id' => $this->hll->id, 'platform_id' => 'ABC123MEMBER']);
    $this->viewer = User::factory()->serving()->create();

    $stats = app(ServerStatsRepository::class);
    $player = fn (string $id, string $name, ?int $minutes = null) => ['platform_id' => $id, 'id_source' => null, 'player_name' => $name, 'minutes' => $minutes];
    // The member on the public server for three hours (once as an old name), a guest for one, across two days.
    $stats->recordHour($this->public->id, $this->hll->id, CarbonImmutable::parse('2026-12-12 20:00', 'UTC'), [$player('abc123member', 'OldName', 50), $player('76561199999999999', 'Randy')], null, now());
    $stats->recordHour($this->public->id, $this->hll->id, CarbonImmutable::parse('2026-12-13 10:00', 'UTC'), [$player('ABC123MEMBER', '[7Cav] Brandt', 60)], null, now());
    $stats->recordHour($this->training->id, $this->hll->id, CarbonImmutable::parse('2026-12-13 10:00', 'UTC'), [$player('abc123member', '[7Cav] Brandt', 30)], null, now());
    $stats->recordHour($this->public->id, $this->hll->id, CarbonImmutable::parse('2026-12-13 11:00', 'UTC'), null, 'crcon: unreachable', now());
    // Outside the last 7 days.
    $stats->recordHour($this->public->id, $this->hll->id, CarbonImmutable::parse('2026-11-01 10:00', 'UTC'), [$player('76561190000000001', 'Ancient')], null, now());
});

it('shows the players, members and guests of the span, most hours first, by their latest name', function () {
    $this->actingAs($this->viewer)->get('/server-stats?span=7')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('ServerStats')
            ->where('summary.players', 2)
            ->where('summary.members', 1)
            ->where('summary.guests', 1)
            ->where('summary.playerHours', 4)
            ->where('summary.hoursRead', 3)
            ->where('summary.hoursFailed', 1)
            ->where('summary.peak.players', 2)
            ->has('top', 2)
            ->where('top.0.name', '[7Cav] Brandt')
            ->where('top.0.member', 'SGT Brandt.K')
            ->where('top.0.hours', 3)
            ->where('top.0.days', 2)
            ->where('top.0.minutes', 140)
            ->where('top.1.name', 'Randy')
            ->where('top.1.member', null)
            ->where('daily', [['day' => '2026-12-12', 'members' => 1, 'guests' => 1], ['day' => '2026-12-13', 'members' => 1, 'guests' => 0]])
            ->where('heatmap.5.20', 2)
            ->where('heatmap.6.10', 2)
            ->where('heatmap.0.0', null)
            ->has('servers', 2));
});

it('filters to members, guests, one server and everything kept', function () {
    $this->actingAs($this->viewer);

    $this->get('/server-stats?span=7&who=guests')->assertInertia(fn (AssertableInertia $page) => $page->has('top', 1)->where('top.0.name', 'Randy'));
    $this->get('/server-stats?span=7&who=members')->assertInertia(fn (AssertableInertia $page) => $page->has('top', 1)->where('top.0.member', 'SGT Brandt.K'));
    $this->get("/server-stats?span=7&server={$this->training->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('summary.players', 1)->where('top.0.hours', 1));
    $this->get('/server-stats?span=all')->assertInertia(fn (AssertableInertia $page) => $page->where('summary.players', 3)->where('filters.span', 'all'));
});

it('never sends a platform ID to the page', function () {
    $html = $this->actingAs($this->viewer)->get('/server-stats?span=all')->assertOk()->getContent();

    expect($html)->not->toContain('76561199999999999')->not->toContain('abc123member')->not->toContain('ABC123MEMBER');
});

it('refuses a span it does not offer', function () {
    $this->actingAs($this->viewer)->get('/server-stats?span=3')->assertSessionHasErrors('span');
});

it('says when no server is selected', function () {
    GameServer::query()->update(['selected' => false]);

    $this->actingAs($this->viewer)->get('/server-stats')->assertInertia(fn (AssertableInertia $page) => $page->has('servers', 0)->has('games', 0));
});
