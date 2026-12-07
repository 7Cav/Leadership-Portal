<?php

namespace App\Integration\Wiki;

use App\Integration\RefusesRedirects;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Saloon\Http\Connector;
use Saloon\Traits\Plugins\HasTimeout;

/**
 * Saloon connector for the 7Cav wiki (#757). The concrete outbound edge (AD-3), reached only from {@see WikiApi}.
 *
 * Always `https://wiki.7cav.us`, never a configured or a passed-in host. No redirect is followed (one counts as a
 * failure, {@see RefusesRedirects}), short timeouts, and no answer may be larger than {@see WikiApi::MAX_BYTES}: one
 * that says so in its headers is dropped before its body is read, and one that does not is cut off once it passes
 * the cap.
 */
class WikiConnector extends Connector
{
    use HasTimeout, RefusesRedirects {
        RefusesRedirects::defaultConfig as private refuseRedirects;
    }

    public const BASE_URL = 'https://wiki.7cav.us';

    protected int $connectTimeout = 5;

    protected int $requestTimeout = 15;

    public function resolveBaseUrl(): string
    {
        return self::BASE_URL;
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return ['User-Agent' => '7Cav-Leadership-Portal (patch import)'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        $cap = WikiApi::MAX_BYTES;

        return [
            ...$this->refuseRedirects(),
            'on_headers' => function (ResponseInterface $response) use ($cap) {
                $length = $response->getHeaderLine('Content-Length');
                if ($length !== '' && (int) $length > $cap) {
                    throw new RuntimeException('The wiki answer is too large.');
                }
            },
            'progress' => function ($total, $downloaded) use ($cap) {
                if ($downloaded > $cap) {
                    throw new RuntimeException('The wiki answer is too large.');
                }
            },
        ];
    }
}
