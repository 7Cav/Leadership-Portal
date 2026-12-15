<?php

namespace App\Integration\Dragnet;

use App\Integration\RefusesRedirects;
use Saloon\Enums\Method;
use Saloon\Http\Auth\TokenAuthenticator;
use Saloon\Http\Connector;
use Saloon\Http\PendingRequest;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\Traits\Plugins\HasTimeout;

/**
 * Saloon connector for DCS Dragnet's read-only integration API (#155). The concrete outbound edge (AD-3), reached only
 * from {@see DragnetApi}.
 *
 * **GET-only, integration paths only.** A boot hook refuses, before anything is sent, any method other than GET and any
 * path that is not strictly under the configured base (`DRAGNET_BASE_URL`, the integration API's root). Redirects are
 * not followed ({@see RefusesRedirects}), so that check covers the only hop. The service token is read-only on
 * Dragnet's side too, so this is the second lock. The token is the connector's default bearer auth, so no request goes
 * out unauthenticated by omission.
 */
class DragnetConnector extends Connector
{
    use AcceptsJson, HasTimeout, RefusesRedirects;

    protected int $connectTimeout = 5;

    protected int $requestTimeout = 20;

    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $token,
    ) {}

    public function resolveBaseUrl(): string
    {
        return $this->baseUrl;
    }

    protected function defaultAuth(): TokenAuthenticator
    {
        return new TokenAuthenticator($this->token);
    }

    public function boot(PendingRequest $pendingRequest): void
    {
        if ($pendingRequest->getMethod() !== Method::GET) {
            throw new DragnetRequestRefused('Dragnet is read-only: only GET requests are allowed.');
        }

        $base = parse_url(rtrim($this->baseUrl, '/'));
        $target = parse_url($pendingRequest->getUri()->__toString());
        $basePath = $base['path'] ?? '';
        $targetPath = rawurldecode($target['path'] ?? '');

        $inside = ($target['scheme'] ?? null) === ($base['scheme'] ?? null)
            && ($target['host'] ?? null) === ($base['host'] ?? null)
            && ($target['port'] ?? null) === ($base['port'] ?? null)
            && str_starts_with($targetPath, $basePath.'/')
            && ! in_array('..', explode('/', $targetPath), true);

        if (! $inside) {
            throw new DragnetRequestRefused('Dragnet requests must stay under the configured integration base.');
        }
    }
}
