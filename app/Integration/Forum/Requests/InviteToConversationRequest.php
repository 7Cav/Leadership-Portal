<?php

namespace App\Integration\Forum\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasFormBody;

/**
 * Invites people into a conversation the key's account started (IMO.Bot, Epic 11).
 * `POST {base}/api/conversations/{id}/invite` (XenForo 2.3), form-encoded `recipient_ids[]`. Answers `{success}`.
 */
class InviteToConversationRequest extends Request implements HasBody
{
    use HasFormBody;

    protected Method $method = Method::POST;

    /** @param  list<int>  $recipientIds */
    public function __construct(
        private readonly int $conversationId,
        private readonly array $recipientIds,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/api/conversations/{$this->conversationId}/invite";
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['recipient_ids' => array_values($this->recipientIds)];
    }
}
