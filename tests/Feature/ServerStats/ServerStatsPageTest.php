<?php

use App\Models\Game;
use App\Models\GameServer;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\Unit;
use App\Models\UnitOversight;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\ServerStatsRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

// The Server stats page: for each AO's leadership (their own AO's game) and Admins, from the stored hours. A member is a player whose platform ID
// is linked to a trooper for the game (without case); everyone else is a guest. No platform ID reaches the page.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 12:05:00', 'UTC'));
    $this->hll = game('hll');
    $this->public = GameServer::factory()->create(['game_id' => $this->hll->id, 'selected' => true, 'name' => 'Public 1']);
    $this->training = GameServer::factory()->trainingFor($this->hll->id)->create(['name' => 'Training']);
    $this->trooper = Trooper::factory()->create(['username' => 'Brandt.K', 'rank_short' => 'SGT']);
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->trooper->id, 'game_id' => $this->hll->id, 'platform_id' => 'ABC123MEMBER']);
    $this->viewer = User::factory()->admin()->create();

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
    $this->actingAs($this->viewer)->get('/settings/server-stats?span=7')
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

    $this->get('/settings/server-stats?span=7&who=guests')->assertInertia(fn (AssertableInertia $page) => $page->has('top', 1)->where('top.0.name', 'Randy'));
    $this->get('/settings/server-stats?span=7&who=members')->assertInertia(fn (AssertableInertia $page) => $page->has('top', 1)->where('top.0.member', 'SGT Brandt.K'));
    $this->get("/settings/server-stats?span=7&server={$this->training->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('summary.players', 1)->where('top.0.hours', 1));
    $this->get('/settings/server-stats?span=all')->assertInertia(fn (AssertableInertia $page) => $page->where('summary.players', 3)->where('filters.span', 'all'));
});

it('never sends a platform ID to the page', function () {
    $html = $this->actingAs($this->viewer)->get('/settings/server-stats?span=all')->assertOk()->getContent();

    expect($html)->not->toContain('76561199999999999')->not->toContain('abc123member')->not->toContain('ABC123MEMBER');
});

it('refuses a span it does not offer', function () {
    $this->actingAs($this->viewer)->get('/settings/server-stats?span=3')->assertSessionHasErrors('span');
});

it('says when no server is selected', function () {
    GameServer::query()->update(['selected' => false]);

    $this->actingAs($this->viewer)->get('/settings/server-stats')->assertInertia(fn (AssertableInertia $page) => $page->has('servers', 0)->has('games', 0));
});

it('keeps the old address working, filters and all', function () {
    $this->actingAs($this->viewer)->get('/server-stats?span=7&who=guests')->assertRedirect('/settings/server-stats?span=7&who=guests');
    $this->actingAs($this->viewer)->get('/server-stats')->assertRedirect('/settings/server-stats');
});

it('sends an Admin the counts on the other Games and servers tabs, and nobody else', function () {
    $this->actingAs($this->viewer)->get('/settings/server-stats')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tabs.servers', 2)->where('tabs.games', Game::query()->count()));
});

describe('AO leadership', function () {
    beforeEach(function () {
        // Alpha Company plays Hell Let Loose (its own game: the AO); its platoon and section inherit it. Bravo plays Squad.
        $tree = function (?Unit $parent, UnitType $type, ?int $gameId = null): Unit {
            $unit = Unit::factory()->create(['type' => $type, 'parent_id' => $parent?->id, 'game_id' => $gameId]);
            $unit->forceFill(['path' => ($parent?->path ?? '')."{$unit->id}/"])->save();

            return $unit;
        };
        $this->battalion = $tree(null, UnitType::Battalion);
        $this->alpha = $tree($this->battalion, UnitType::Company, $this->hll->id);
        $this->platoon = $tree($this->alpha, UnitType::Platoon);
        $this->section = $tree($this->platoon, UnitType::Section);
        $this->squad = game('arma');
        $this->bravo = $tree($this->battalion, UnitType::Company, $this->squad->id);
        GameServer::factory()->create(['game_id' => $this->squad->id, 'selected' => true, 'name' => 'Squad public']);
    });

    it('lets whoever leads the AO read its own game only, and the commander above every AO under them', function () {
        $this->actingAs(User::factory()->commanding($this->alpha)->create())->get('/settings/server-stats?span=all')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('games', [['id' => $this->hll->id, 'name' => $this->hll->name, 'abbreviation' => $this->hll->abbreviation]])
                ->has('servers', 2)
                ->where('tabs', null));

        $this->actingAs(User::factory()->commanding($this->battalion)->create())->get('/settings/server-stats')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('games', 2)->has('servers', 3));
    });

    it('counts an overseer of the AO as its leadership', function () {
        $overseer = User::factory()->serving()->create();
        UnitOversight::query()->create(['unit_id' => $this->alpha->id, 'trooper_id' => Trooper::query()->where('cav_id', $overseer->cav_id)->value('id')]);

        $this->actingAs($overseer)->get('/settings/server-stats')->assertOk();
    });

    it('refuses a leader below the AO, and anyone who leads nothing', function () {
        $this->actingAs(User::factory()->commanding($this->platoon)->create())->get('/settings/server-stats')->assertForbidden();
        $this->actingAs(User::factory()->commanding($this->section)->create())->get('/server-stats')->assertRedirect('/settings/server-stats');
        $this->actingAs(User::factory()->commanding($this->section)->create())->get('/settings/server-stats')->assertForbidden();
        $this->actingAs(User::factory()->serving()->create())->get('/settings/server-stats')->assertForbidden();
    });

    it('never counts a game the viewer does not lead into the numbers, even on every game', function () {
        $stats = app(ServerStatsRepository::class);
        $squadServer = GameServer::query()->where('name', 'Squad public')->sole();
        $stats->recordHour($squadServer->id, $this->squad->id, CarbonImmutable::parse('2026-12-13 09:00', 'UTC'), [['platform_id' => '76561190000000002', 'id_source' => null, 'player_name' => 'SquadOnly', 'minutes' => null]], null, now());

        $this->actingAs(User::factory()->commanding($this->alpha)->create())->get('/settings/server-stats?span=7')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('summary.players', 2)->where('top.1.name', 'Randy'));
        // A game outside their AOs, asked for by id, is ignored.
        $this->actingAs(User::factory()->commanding($this->alpha)->create())->get("/settings/server-stats?span=7&game={$this->squad->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.game', null)->where('summary.players', 2));
    });

    it('shows the sidebar link to AO leadership only', function () {
        $this->actingAs(User::factory()->commanding($this->alpha)->create())->get('/settings/server-stats')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canSeeServerStats', true));
        $this->actingAs(User::factory()->commanding($this->platoon)->create())->get('/home')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canSeeServerStats', false));
    });
});
