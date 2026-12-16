<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The portal sending a trooper the ICS of a section (Epic 11): queued, sending, sent or failed. One per trooper and section,
 * so a trooper gets one portal ICS PM per section; a failed one may be sent again. Written only by `IcsRepository`, through
 * the audited ICS Commands. On success the trooper is also marked sent in `ics_records`, as a leader's mark would.
 */
#[Fillable(['trooper_id', 'unit_id', 'requested_by', 'status', 'title', 'message', 'recipient_ids', 'conversation_id', 'error', 'attempts', 'acting', 'sent_at'])]
class IcsBotSend extends Model
{
    public const QUEUED = 'queued';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'recipient_ids' => 'array',
            'acting' => 'array',
            'sent_at' => 'immutable_datetime',
            'conversation_id' => 'integer',
            'attempts' => 'integer',
        ];
    }

    /** Whether the portal may send: the switch is on and it has its key (the same test as ForumApi::pmConfigured()). */
    public static function enabled(): bool
    {
        $key = config('services.sevencav.pm_api_key');

        return (bool) config('portal.forum_pm') && is_string($key) && trim($key) !== '';
    }

    /** The forum page of a conversation the portal started. */
    public static function conversationUrl(int $conversationId): string
    {
        return rtrim((string) config('services.sevencav.base_url'), '/')."/conversations/{$conversationId}/";
    }

    /** Whether it is on its way: queued or being sent. */
    public function inFlight(): bool
    {
        return in_array($this->status, [self::QUEUED, self::SENDING], true);
    }

    /** Whether the forum person `$forumUserId` is on the conversation. */
    public function hasRecipient(?int $forumUserId): bool
    {
        return $forumUserId !== null && in_array($forumUserId, array_map('intval', (array) $this->recipient_ids), true);
    }

    /** Whether the forum person `$forumUserId` is on the conversation: listed, or the leader it came from. */
    public function isOn(?int $forumUserId): bool
    {
        return $this->hasRecipient($forumUserId) || ($forumUserId !== null && $this->requestedBy?->forum_user_id === $forumUserId);
    }

    public function trooper(): BelongsTo
    {
        return $this->belongsTo(Trooper::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
