<?php

use App\Integration\Dragnet\DragnetApi;
use App\Integration\Dragnet\DragnetFailureReason;
use App\Integration\Dragnet\DragnetUnavailable;
use Carbon\CarbonImmutable;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * #155 — the DCS Dragnet read seam. Every call is faked with Saloon's MockClient and uses invented UCIDs and names;
 * nothing here touches a real Dragnet.
 */
const DN_BASE = 'https://dragnet.test/api';

function dn(?array $config = ['base_url' => DN_BASE, 'api_key' => 'test-key']): DragnetApi
{
    return new DragnetApi($config);
}

function dnWindow(): array
{
    return [new DateTimeImmutable('2026-10-10 19:00:00', new DateTimeZone('UTC')), new DateTimeImmutable('2026-10-10 21:00:00', new DateTimeZone('UTC'))];
}

function dnFails(Closure $call, DragnetFailureReason $reason): void
{
    try {
        $call();
        throw new RuntimeException('no failure');
    } catch (DragnetUnavailable $e) {
        expect($e->reason)->toBe($reason);
    }
}

beforeEach(fn () => CarbonImmutable::setTestNow('2026-10-10 22:00:00'));
afterEach(fn () => CarbonImmutable::setTestNow());

it('returns each pilot once with minutes and hints, adding up repeats', function () {
    MockClient::global(['dragnet.test/api/presence*' => MockResponse::make([
        'server' => 'DCS Training',
        'ingested_until' => '2026-10-10T21:30:00Z',
        'players' => [
            ['ucid' => 'AAAA1111', 'name' => 'Viper', 'seconds' => 3600, 'forum_name' => 'Viper.J', 'milpac_id' => 1234],
            ['ucid' => 'aaaa1111', 'name' => 'Viper', 'seconds' => 1800],
            ['ucid' => 'bbbb2222', 'name' => 'Goose', 'seconds' => 0],
        ],
    ])]);

    [$start, $end] = dnWindow();
    $presence = dn()->fetchPresence($start, $end, 'DCS Training');

    expect($presence->players)->toHaveCount(1)
        ->and($presence->players[0]->platformId)->toBe('AAAA1111')
        ->and($presence->players[0]->minutes)->toBe(90)
        ->and($presence->players[0]->hintForumName)->toBe('Viper.J')
        ->and($presence->players[0]->hintMilpacId)->toBe(1234);
});

it('refuses a window Dragnet has not read up to yet, never a false empty', function () {
    MockClient::global(['dragnet.test/api/presence*' => MockResponse::make(['ingested_until' => '2026-10-10T20:00:00Z', 'players' => []])]);

    [$start, $end] = dnWindow();
    dnFails(fn () => dn()->fetchPresence($start, $end, 'DCS Training'), DragnetFailureReason::Behind);
});

it('types every failure', function (MockResponse $response, DragnetFailureReason $reason) {
    MockClient::global(['dragnet.test/api/presence*' => $response]);

    [$start, $end] = dnWindow();
    dnFails(fn () => dn()->fetchPresence($start, $end, 'DCS Training'), $reason);
})->with([
    'server error' => [MockResponse::make([], 503), DragnetFailureReason::HttpError],
    'no players' => [MockResponse::make(['ingested_until' => '2026-10-10T21:30:00Z']), DragnetFailureReason::Malformed],
    'no seconds' => [MockResponse::make(['ingested_until' => '2026-10-10T21:30:00Z', 'players' => [['ucid' => 'x']]]), DragnetFailureReason::Malformed],
]);

it('calls out to nothing without a key', function () {
    [$start, $end] = dnWindow();
    dnFails(fn () => dn(['base_url' => DN_BASE, 'api_key' => ''])->fetchPresence($start, $end, 'DCS Training'), DragnetFailureReason::Misconfigured);
});

it('lists the servers Dragnet records', function () {
    MockClient::global(['dragnet.test/api/servers' => MockResponse::make(['servers' => [['id' => 'DCS Training', 'name' => 'DCS Training']]])]);

    expect(dn()->listServers())->toHaveCount(1)
        ->and(dn()->listServers()[0]->externalId)->toBe('DCS Training');
});
