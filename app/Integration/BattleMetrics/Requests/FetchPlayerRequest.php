<?php

namespace App\Integration\BattleMetrics\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Reads one player with their identifiers (#1004): `GET {base}/players/{id}?include=identifier`. A read, asked only for
 * a player whose sessions came with no game ID, since BattleMetrics does not always include it there.
 */
class FetchPlayerRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $playerId) {}

    public function resolveEndpoint(): string
    {
        return '/players/'.rawurlencode($this->playerId);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultQuery(): array
    {
        return ['include' => 'identifier'];
    }
}
