<?php

namespace App\Commands\Ics;

use App\Authorization\ScopeResolver;
use App\Integration\Forum\ForumApi;
use App\Integration\Forum\ForumRequestException;
use App\Models\IcsBotSend;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * A leader with the section in their write scope joins a conversation the portal started (Epic 11, #885): the bot invites
 * them, audited `ics.bot_joined`. Joining one they are already on changes nothing. Runs on the request: one call.
 */
class JoinIcsConversationHandler
{
    public const JOINED = 'ics.bot_joined';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly IcsRepository $ics,
        private readonly ForumApi $forum,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws IcsForbiddenException when the section is outside the actor's write scope.
     * @throws InvalidIcsException when there is no sent conversation, the bot is off, the leader has no forum account, or the forum refused.
     */
    public function handle(User $actor, JoinIcsConversation $command): IcsBotSend
    {
        $section = $this->units->find($command->sectionId);

        if ($section === null || ! $this->scope->writeScope($actor)->contains($section->id)) {
            throw new IcsForbiddenException($command->sectionId);
        }

        if (! $this->forum->pmConfigured()) {
            throw InvalidIcsException::botOff();
        }

        $send = $this->ics->findBotSendFor($command->trooperId, $section->id);

        if ($send === null || $send->status !== IcsBotSend::SENT || $send->conversation_id === null) {
            throw InvalidIcsException::noConversation();
        }

        if ($actor->forum_user_id === null) {
            throw InvalidIcsException::noForumAccount();
        }

        if ($send->isOn($actor->forum_user_id)) {
            return $send;
        }

        try {
            // The leader who started it invites: invites are closed to everyone else on it.
            $starter = $send->requestedBy?->forum_user_id ?? throw InvalidIcsException::joinFailed();
            $this->forum->inviteToConversationAs((int) $starter, (int) $send->conversation_id, [(int) $actor->forum_user_id]);
        } catch (ForumRequestException) {
            throw InvalidIcsException::joinFailed();
        }

        return $this->audit->record(
            actorId: $actor->id,
            action: self::JOINED,
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->ics->addBotRecipients($send->id, [(int) $actor->forum_user_id]),
        );
    }
}
