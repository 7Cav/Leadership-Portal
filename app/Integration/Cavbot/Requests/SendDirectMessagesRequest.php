<?php

namespace App\Integration\Cavbot\Requests;

use App\Integration\Cavbot\Data\CavbotRecipient;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Asks cavbot2 to send one Discord direct message to each recipient. A recipient is named by their forum account (user
 * id, and the username for a trooper whose forum id the portal has not cached yet): cavbot2 already links forum
 * accounts to Discord ones, so the portal never sends a Discord id and never holds a bot token. (`troopers.discord_id`,
 * Cav's own roster field, is only for the link to a trooper's Discord profile, #1228; sending never reads it.)
 *
 * Body: `{recipients: [{forum_user_id, username}], message, url, reason}`. `reason` is a short machine word
 * (`rollcall-unsigned`, `rollcall-reply`) for cavbot2's own log. Answer: `{sent: [forum_user_id or username, ...],
 * unknown: [...]}`, `unknown` being those with no Discord account linked.
 */
class SendDirectMessagesRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  list<CavbotRecipient>  $recipients
     */
    public function __construct(
        private readonly array $recipients,
        private readonly string $message,
        private readonly string $url,
        private readonly string $reason,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/portal/direct-messages';
    }

    /** @return array<string, mixed> */
    protected function defaultBody(): array
    {
        return [
            'recipients' => array_map(fn (CavbotRecipient $recipient) => $recipient->toArray(), $this->recipients),
            'message' => $this->message,
            'url' => $this->url,
            'reason' => $this->reason,
        ];
    }
}
