<?php

namespace App\Integration\Dragnet\Requests;

use DateTimeImmutable;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Who was on one DCS server during a window, one entry per UCID (#155): `GET {base}/presence?server=&start=&end=`. With
 * the server listing, the only request class in `Integration/Dragnet`: nothing that changes Dragnet (rollcall finalize,
 * mission plans) is modelled anywhere. The contract is in docs/operations.md, "DCS Dragnet".
 */
class FetchPresenceRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $server,
        private readonly DateTimeImmutable $start,
        private readonly DateTimeImmutable $end,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/presence';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return [
            'server' => $this->server,
            'start' => $this->start->format('Y-m-d\TH:i:s\Z'),
            'end' => $this->end->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
