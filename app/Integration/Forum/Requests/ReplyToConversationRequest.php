<?php

namespace App\Integration\Forum\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasFormBody;

/**
 * Posts a follow-up in a conversation (IMO.Bot, Epic 11). `POST {base}/api/conversation-messages/` (XenForo 2.3),
 * form-encoded `conversation_id` and `message`. Answers `{success, message}`.
 */
class ReplyToConversationRequest extends Request implements HasBody
{
    use HasFormBody;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly int $conversationId,
        private readonly string $message,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/api/conversation-messages/';
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['conversation_id' => $this->conversationId, 'message' => $this->message];
    }
}
