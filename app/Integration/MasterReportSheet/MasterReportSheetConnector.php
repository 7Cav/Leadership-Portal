<?php

namespace App\Integration\MasterReportSheet;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Saloon\Http\Connector;
use Saloon\Http\PendingRequest;
use Saloon\Http\Response;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\Traits\Plugins\HasTimeout;

/**
 * S6 HQ's web endpoint for the Master report sheet (AD-3, #185), reached only from {@see MasterReportSheetApi}. The
 * whole address is the env's URL; every record is one JSON POST to it, with the API key in the body as the endpoint
 * asks.
 *
 * Redirects: a Google Apps Script web app answers a POST with a 302 to the page holding its output, after it has
 * already taken the record, so a 301, 302 or 303 is followed as a GET without the body (the key stays behind) and the
 * answer read there. A 307 or 308 would send the body, key included, again to wherever it points: it is refused, and
 * so is any hop that is not https. A redirect left unfollowed counts as a failed call.
 *
 * A boot hook refuses, before anything is sent, anything but a POST to an https address.
 */
class MasterReportSheetConnector extends Connector
{
    use AcceptsJson, HasTimeout;

    protected int $connectTimeout = 5;

    // Apps Script can take a while to start; the job runs on the queue, so nobody waits on it.
    protected int $requestTimeout = 30;

    public function __construct(private readonly string $url) {}

    public function resolveBaseUrl(): string
    {
        return $this->url;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return ['allow_redirects' => [
            'max' => 3,
            'strict' => false,
            'referer' => false,
            'protocols' => ['https'],
            'track_redirects' => false,
            'on_redirect' => static function (RequestInterface $request, ResponseInterface $response): void {
                if (in_array($response->getStatusCode(), [307, 308], true)) {
                    throw MasterReportSheetUnavailable::refused('it redirected the record with its key elsewhere');
                }
            },
        ]];
    }

    public function hasRequestFailed(Response $response): ?bool
    {
        return $response->redirect() ? true : null;
    }

    public function boot(PendingRequest $pendingRequest): void
    {
        $uri = $pendingRequest->getUri();

        if ($pendingRequest->getMethod()->value !== 'POST' || $uri->getScheme() !== 'https') {
            throw MasterReportSheetUnavailable::refused('only https POSTs are sent');
        }
    }
}
