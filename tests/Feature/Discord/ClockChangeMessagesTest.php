<?php

use App\Commands\Practices\ConfirmClockChange;
use App\Commands\Practices\SendClockChangeMessages;
use App\Commands\Practices\SetPracticeSlot;
use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\Requests\SendDirectMessagesRequest;
use App\Models\AuditLogEntry;
use App\Models\DiscordLink;
use App\Models\DiscordMessage;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitCommandMapping;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

// Epic 9.2: a platoon leader whose sections' practice slots still wait for a keep-or-move answer for a clock change
// gets a Discord message in the week before the change and the week of it. US clocks go back 01NOV26 0600Z.

function clockMessageCommander(Unit $unit, int $positionId, array $trooper = [], array $user = []): User
{
    UnitCommandMapping::factory()->create(['unit_id' => $unit->id, 'cav_position_id' => $positionId]);
    $leader = Trooper::factory()->create(['cav_position_id' => $positionId, 'status' => 'combat', ...$trooper]);

    return User::factory()->create(['cav_id' => $leader->cav_id, ...$user]);
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-10-24 12:00:00');
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $battalion = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $regiment->id);
    $company = $units->create(UnitType::Company, 'Bravo Company', 'B/2-7', $battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/B/2-7', $company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/B/2-7', $this->platoon->id);
    $this->other = $units->create(UnitType::Section, '2nd Section', '2/1/B/2-7', $this->platoon->id);
    $this->sl = clockMessageCommander($this->section, 7201);
    $this->pl = clockMessageCommander($this->platoon, 7202, ['forum_user_id' => 601, 'username' => 'Hicks.D'], ['timezone' => 'America/New_York', 'forum_user_id' => 601]);
    app(SetPracticeSlot::class)->handle($this->sl, $this->section->id, 4, 120); // Thu 0200Z
    app(SetPracticeSlot::class)->handle($this->pl, $this->other->id, 4, 120);

    config(['services.cavbot' => ['base_url' => 'https://bot.example.test', 'api_key' => 'secret']]);
    app()->forgetInstance(CavbotApi::class);
    $this->sent = [];
    MockClient::global([SendDirectMessagesRequest::class => function ($pending) {
        $this->sent[] = $pending->body()->all();

        return MockResponse::make(['sent' => [601], 'unknown' => []]);
    }]);
});

function clockMessagesAt(string $now): int
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($now, 'UTC'));
    app()->forgetInstance(ConfirmClockChange::class);

    return app(SendClockChangeMessages::class)->handle(CarbonImmutable::now());
}

it('messages the platoon leader from Monday of the week before the change, once, listing each section', function () {
    // Monday 26OCT26 0000 in New York is 0400Z.
    expect(clockMessagesAt('2026-10-26 03:25:00'))->toBe(0);

    clockMessagesAt('2026-10-26 04:25:00');
    clockMessagesAt('2026-10-26 05:25:00');

    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['recipients'])->toBe([['forum_user_id' => 601, 'username' => 'Hicks.D']])
        ->and($this->sent[0]['reason'])->toBe('clock-change')
        ->and($this->sent[0]['url'])->toBe(route('rollcall.show', ['unit' => $this->section->id, 'week' => '2026-10-24']))
        ->and($this->sent[0]['message'])->toContain('Clocks change on 01NOV26 in America/New_York.')
        ->and($this->sent[0]['message'])->toContain('- 1/1/B/2-7: Thursday 0200Z, Wednesday 2200 your time before the change and Wednesday 2100 after it if kept. Moving it to Thursday 0300Z keeps Wednesday 2200.')
        ->and($this->sent[0]['message'])->toContain('- 2/1/B/2-7: Thursday 0200Z');

    $audit = AuditLogEntry::query()->where('action', 'discord.message.clock-change')->sole();
    expect(json_encode($audit->details, JSON_UNESCAPED_SLASHES))->toContain('Sections: 1/1/B/2-7, 2/1/B/2-7');
});

it('messages again in the week of the change only for the sections still not confirmed, and not once all are', function () {
    clockMessagesAt('2026-10-26 04:25:00');

    $this->actingAs($this->pl)->postJson("/rollcall/{$this->section->id}/slot/clock-change", ['week' => '2026-10-24', 'move' => true])->assertOk();

    clockMessagesAt('2026-11-02 05:25:00');
    expect($this->sent)->toHaveCount(2)
        ->and($this->sent[1]['message'])->toContain('2/1/B/2-7')
        ->and($this->sent[1]['message'])->not->toContain('1/1/B/2-7:');

    $this->actingAs($this->pl)->postJson("/rollcall/{$this->other->id}/slot/clock-change", ['week' => '2026-10-31', 'move' => false])->assertOk();
    DiscordMessage::query()->delete();

    expect(clockMessagesAt('2026-11-03 05:25:00'))->toBe(0);
});

it('sends nothing to a platoon leader known to have no Discord linked, or without cavbot2', function () {
    DiscordLink::query()->create(['forum_user_id' => 601, 'linked' => false, 'checked_at' => now()]);

    expect(clockMessagesAt('2026-10-26 04:25:00'))->toBe(0);

    DiscordLink::query()->delete();
    config(['services.cavbot' => ['base_url' => null, 'api_key' => null]]);
    app()->forgetInstance(CavbotApi::class);

    expect(clockMessagesAt('2026-10-26 04:25:00'))->toBe(0)
        ->and($this->sent)->toBe([]);
});

it('sends nothing in a week with no clock change near it', function () {
    expect(clockMessagesAt('2026-10-12 12:25:00'))->toBe(0)
        ->and($this->sent)->toBe([]);
});
