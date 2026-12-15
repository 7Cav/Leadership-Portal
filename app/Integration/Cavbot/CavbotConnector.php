<?php

namespace App\Integration\Cavbot;

use App\Integration\RefusesRedirects;
use Saloon\Http\Auth\TokenAuthenticator;
use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\Traits\Plugins\HasTimeout;

/**
 * Saloon connector for cavbot2, the regiment's Discord bot (Epic 9). The concrete outbound edge (AD-3), reached only
 * from {@see CavbotApi}.
 *
 * The API key is the connector's default auth, so no request can go out unauthenticated by omission. Short timeouts: a
 * leader is waiting on the page, and the portal must not hang on a bot that is down.
 */
class CavbotConnector extends Connector
{
    use AcceptsJson, HasTimeout, RefusesRedirects;

    protected int $connectTimeout = 5;

    protected int $requestTimeout = 10;

    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $apiKey,
    ) {}

    public function resolveBaseUrl(): string
    {
        return $this->baseUrl;
    }

    protected function defaultAuth(): TokenAuthenticator
    {
        return new TokenAuthenticator($this->apiKey);
    }
}
