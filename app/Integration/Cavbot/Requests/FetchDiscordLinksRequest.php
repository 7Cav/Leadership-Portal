<?php

namespace App\Integration\Cavbot\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Asks cavbot2 which of these forum accounts have a Discord account linked (Epic 9), so a leader sees who cannot be
 * reached before sending. Only whether one is linked: the Discord account cavbot2 messages stays with cavbot2.
 *
 * Body: `{forum_user_ids: [12, 34]}`. Answer: `{linked: [12], unlinked: [34]}`.
 */
class FetchDiscordLinksRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /** @param  list<int>  $forumUserIds */
    public function __construct(private readonly array $forumUserIds) {}

    public function resolveEndpoint(): string
    {
        return '/portal/discord-links';
    }

    /** @return array<string, mixed> */
    protected function defaultBody(): array
    {
        return ['forum_user_ids' => $this->forumUserIds];
    }
}
