<?php

namespace App\Commands\Ics;

use App\Integration\Forum\ForumApi;
use App\Integration\Forum\ForumRequestException;
use App\Jobs\SendIcsViaBotJob;
use App\Models\IcsBotSend;
use App\Repositories\IcsRepository;
use App\Support\Audit\ActingFor;
use App\Support\Audit\ActingSnapshot;
use App\Support\Audit\AuditEnvelope;
use Carbon\CarbonImmutable;

/**
 * Has the portal start one queued ICS conversation on the forum (Epic 11, #883), run by {@see SendIcsViaBotJob}.
 * Success marks the trooper sent by the portal for the leader who asked (`ics.bot_sent`); a failure is recorded with its
 * reason (`ics.bot_failed`) and the row shows it, so the leader can send again or fall back to a forum PM.
 *
 * Only a request that never reached the forum (no connection, 429, 503) is tried again: anything else may have
 * started the conversation already, and a second try would send the trooper the ICS twice. A trooper a leader marked
 * sent by hand while it waited is not sent, and the send fails with that reason.
 */
class DeliverIcsViaBotHandler
{
    public const SENT = 'ics.bot_sent';

    public const FAILED = 'ics.bot_failed';

    /** How often a send that never reached the forum is tried before it fails. */
    public const MAX_ATTEMPTS = 4;

    public function __construct(
        private readonly IcsRepository $ics,
        private readonly ForumApi $forum,
        private readonly AuditEnvelope $audit,
        private readonly ActingFor $acting,
    ) {}

    /** @return bool true when the send should be tried again later */
    public function handle(DeliverIcsViaBot $command): bool
    {
        $send = $this->ics->findBotSend($command->sendId);

        if ($send === null || $send->status !== IcsBotSend::QUEUED || $send->requested_by === null) {
            return false;
        }

        $held = $this->acting->snapshot();
        $acting = $send->acting;
        $this->acting->restore($acting === null ? null : new ActingSnapshot((int) $acting['admin'], $acting['user'] ?? null, $acting['unit'] ?? null));

        try {
            return $this->deliver($send);
        } finally {
            $this->acting->restore($held);
        }
    }

    private function deliver(IcsBotSend $send): bool
    {
        $by = (int) $send->requested_by;

        if ($this->ics->findRecord($send->trooper_id, $send->unit_id) !== null) {
            $this->fail($by, $send, 'A leader marked this trooper sent before the portal sent it.');

            return false;
        }

        $started = $this->ics->startBotSend($send->id);

        if ($started === null) {
            return false;
        }

        try {
            $from = $started->requestedBy?->forum_user_id ?? throw ForumRequestException::noSender();
            $conversationId = $this->forum->startConversationAs((int) $from, (array) $started->recipient_ids, (string) $started->title, (string) $started->message);
        } catch (ForumRequestException $e) {
            if ($e->notDelivered && $started->attempts < self::MAX_ATTEMPTS) {
                $this->ics->failBotSend($started->id, $e->getMessage(), final: false);

                return true;
            }

            $this->fail($by, $started, $e->getMessage());

            return false;
        }

        $this->audit->record(
            actorId: $by,
            action: self::SENT,
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->ics->finishBotSend($started->id, $conversationId, CarbonImmutable::now()),
        );

        return false;
    }

    private function fail(int $by, IcsBotSend $send, string $error): void
    {
        $this->audit->record(
            actorId: $by,
            action: self::FAILED,
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->ics->failBotSend($send->id, $error, final: true),
        );
    }

    /** The job gave up (it timed out or crashed): fail the send so the row stops saying "Sending". */
    public function giveUp(DeliverIcsViaBot $command, string $error): void
    {
        $send = $this->ics->findBotSend($command->sendId);

        if ($send !== null && $send->inFlight()) {
            $this->ics->failBotSend($send->id, $error, final: true);
        }
    }
}
