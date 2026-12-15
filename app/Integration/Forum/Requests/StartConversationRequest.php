<?php

namespace App\Integration\Forum\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasFormBody;

/**
 * Starts a forum conversation (a PM) from the account whose key is sent (IMO.Bot, Epic 11). `POST {base}/api/conversations/`
 * (XenForo 2.3), form-encoded: `recipient_ids[]`, `title`, `message`, `conversation_open` and `open_invite`. Open for
 * replies, and closed to invites: only the portal adds people to it. Answers `{success, conversation: {conversation_id}}`.
 */
class StartConversationRequest extends Request implements HasBody
{
    use HasFormBody;

    protected Method $method = Method::POST;

    /** @param  list<int>  $recipientIds */
    public function __construct(
        private readonly array $recipientIds,
        private readonly string $title,
        private readonly string $message,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/api/conversations/';
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return [
            'recipient_ids' => array_values($this->recipientIds),
            'title' => $this->title,
            'message' => $this->message,
            'conversation_open' => 1,
            'open_invite' => 0,
        ];
    }
}
