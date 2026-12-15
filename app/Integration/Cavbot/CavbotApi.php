<?php

namespace App\Integration\Cavbot;

use App\Integration\Cavbot\Data\CavbotDelivery;
use App\Integration\Cavbot\Data\CavbotRecipient;
use App\Integration\Cavbot\Requests\SendDirectMessagesRequest;
use Throwable;

/**
 * The single door out to cavbot2, the regiment's Discord bot (Epic 9, AD-3). The portal asks it to send Discord direct
 * messages to troopers named by their forum account; cavbot2 holds the Discord side (the bot token and the link from a
 * forum account to a Discord one).
 *
 * **Optional.** Without `CAVBOT_BASE_URL` and `CAVBOT_API_KEY` {@see isConfigured()} is false and every Discord option
 * in the portal stays hidden. The key reaches this class only via injected config (AD-23).
 *
 * **Every failure leaves through {@see CavbotUnavailable}**: missing config, unreachable, an HTTP error, an unusable
 * answer. A {@see CavbotDelivery} means cavbot2 took the request.
 */
class CavbotApi
{
    /**
     * `?array`: `config('services.cavbot')` is null if the block is missing.
     *
     * @param  array{base_url?: string|null, api_key?: string|null}|null  $config
     */
    public function __construct(private readonly ?array $config = []) {}

    /** Whether cavbot2 is set up for this install: a base URL and a key. */
    public function isConfigured(): bool
    {
        return filled($this->config['base_url'] ?? null) && filled($this->config['api_key'] ?? null);
    }

    /**
     * Send `$message` with a link to `$url` to each recipient as a Discord direct message.
     *
     * @param  list<CavbotRecipient>  $recipients
     *
     * @throws CavbotUnavailable when cavbot2 is not configured or could not take the request
     */
    public function sendDirectMessages(array $recipients, string $message, string $url, string $reason): CavbotDelivery
    {
        if (! $this->isConfigured()) {
            throw CavbotUnavailable::misconfigured();
        }

        if ($recipients === []) {
            return new CavbotDelivery([], []);
        }

        $connector = new CavbotConnector(rtrim((string) $this->config['base_url'], '/'), (string) $this->config['api_key']);

        try {
            $response = $connector->send(new SendDirectMessagesRequest(array_values($recipients), $message, $url, $reason));
        } catch (Throwable $e) {
            throw CavbotUnavailable::unreachable($e);
        }

        if ($response->failed()) {
            throw CavbotUnavailable::httpError($response->status());
        }

        try {
            $body = $response->json();
        } catch (Throwable) {
            throw CavbotUnavailable::malformed('not JSON');
        }

        $sent = $body['sent'] ?? null;
        $unknown = $body['unknown'] ?? [];

        if (! is_array($sent) || ! is_array($unknown)) {
            throw CavbotUnavailable::malformed('no `sent` list');
        }

        return new CavbotDelivery(
            array_values(array_map('strval', array_filter($sent, 'is_scalar'))),
            array_values(array_map('strval', array_filter($unknown, 'is_scalar'))),
        );
    }
}
