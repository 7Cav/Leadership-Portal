<?php

namespace App\Commands\Ics;

use App\Authorization\ScopeResolver;
use App\Integration\Forum\ForumApi;
use App\Models\IcsAutoAdd;
use App\Models\IcsBotSend;
use App\Models\Trooper;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitLeadRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\IcsMessage;
use App\Support\Audit\ActingFor;
use App\Support\Audit\AuditEnvelope;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Queues ICS forum PMs of a section (Epic 11): one audited `ics.bot_queued` per trooper. The caller dispatches a job
 * per returned send, so the forum is never called on the request. The PM is sent from the leader's own forum account
 * (15DEC26), so it reads as theirs.
 *
 * Who may: anyone whose write scope holds the section, as for marking, who has a forum account, and not while acting as
 * someone (the PM would come from the person acted as). Refused when the feature switch is off or the PM key is not
 * set, when a trooper is not in the section or has no forum account, and when a trooper already has a portal PM for the
 * section that did not fail, or is marked sent (one per trooper and section, decided 07DEC26). A generous cap per
 * leader (HOURLY_CAP an hour) stops a runaway, not normal use.
 *
 * The conversation holds the trooper and whoever holds the section's SL and ASL billets at send time (its command team,
 * or its lead). A PSG, PL or anyone above who turned on "Always add me" for a unit they command is added too, for as
 * long as they still command it; once they don't (reassigned, discharged), their setting is removed here.
 */
class SendIcsViaBotHandler
{
    public const QUEUED = 'ics.bot_queued';

    public const HOURLY_CAP = 60;

    public const AUTO_ADD_ENDED = 'ics.auto_add_ended';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly IcsRepository $ics,
        private readonly UnitCommandMappingRepository $commands,
        private readonly UnitLeadRepository $leads,
        private readonly ForumApi $forum,
        private readonly AuditEnvelope $audit,
        private readonly ActingFor $acting,
    ) {}

    /**
     * @return list<IcsBotSend> the sends queued, in the order asked
     *
     * @throws IcsForbiddenException when the section is outside the actor's write scope, or does not exist.
     * @throws InvalidIcsException when the bot is off, or any trooper may not be sent one; nothing is queued then.
     */
    public function handle(User $actor, SendIcsViaBot $command): array
    {
        if (! $this->forum->pmConfigured()) {
            throw InvalidIcsException::botOff();
        }

        if ($this->acting->snapshot() !== null) {
            throw InvalidIcsException::notWhileActing();
        }

        if ($actor->forum_user_id === null) {
            throw InvalidIcsException::senderHasNoForumAccount();
        }

        $section = $this->units->find($command->sectionId);

        if ($section === null || ! $this->scope->writeScope($actor)->contains($section->id)) {
            throw new IcsForbiddenException($command->sectionId);
        }

        if ($section->type !== UnitType::Section) {
            throw InvalidIcsException::notASection();
        }

        $ids = array_map('intval', array_keys($command->messages));
        $members = $this->troopers->placedIn($section->id)->keyBy('id');
        $existing = $this->ics->botSendsIn($section->id, $ids);
        $records = $this->ics->recordsIn($section->id, $ids);

        foreach ($command->messages as $trooperId => $message) {
            $trooper = $members->get((int) $trooperId);

            if ($trooper === null) {
                throw InvalidIcsException::notInSection();
            }

            if ($trooper->forum_user_id === null) {
                throw InvalidIcsException::noForumAccount();
            }

            if (trim($message) === '') {
                throw InvalidIcsException::emptyMessage();
            }

            $send = $existing->get($trooper->id);

            if (($send !== null && $send->status !== IcsBotSend::FAILED) || $records->has($trooper->id)) {
                throw InvalidIcsException::botBusy();
            }
        }

        $key = "ics-bot:{$actor->id}";

        if (RateLimiter::remaining($key, self::HOURLY_CAP) < count($ids)) {
            throw InvalidIcsException::botLimit();
        }

        $base = $this->baseRecipients($actor, $section->id);
        $snapshot = $this->acting->snapshot();
        $acting = $snapshot === null ? null : ['admin' => $snapshot->adminId, 'user' => $snapshot->userId, 'unit' => $snapshot->unitId];
        $title = IcsMessage::title($section);
        $queued = [];

        foreach ($command->messages as $trooperId => $message) {
            /** @var Trooper $trooper */
            $trooper = $members->get((int) $trooperId);
            $recipients = array_values(array_unique([(int) $trooper->forum_user_id, ...$base]));

            $send = $this->audit->record(
                actorId: $actor->id,
                action: self::QUEUED,
                reason: null,
                reasonRequired: false,
                mutation: fn () => $this->ics->queueBotSend($trooper->id, $section->id, $actor->id, $title, $message, $recipients, $acting) ?? throw InvalidIcsException::botBusy(),
            );

            RateLimiter::hit($key, 3600);
            $queued[] = $send;
        }

        return $queued;
    }

    /**
     * The section's SL and ASL, the sender and the auto-add leaders above it, as forum user ids.
     *
     * @return list<int>
     */
    private function baseRecipients(User $actor, int $sectionId): array
    {
        $section = $this->units->find($sectionId);
        $ids = [];

        foreach ($this->commands->teamsOf([$sectionId])->get($sectionId, collect()) as $leader) {
            $ids[] = $leader->forum_user_id;
        }

        $ids[] = $this->leads->leadsOf([$sectionId])->get($sectionId)?->trooper?->forum_user_id;

        $above = $this->units->chainOf($section)->map(fn ($unit) => $unit->id)->reject(fn (int $id) => $id === $sectionId)->values()->all();

        foreach ($this->ics->autoAddsOn($above) as $add) {
            /** @var IcsAutoAdd $add */
            if ($add->user !== null && $add->unit !== null && $this->scope->commandsUnit($add->user, $add->unit) && ! $this->scope->isAdmin($add->user)) {
                $ids[] = $add->user->forum_user_id;
            } else {
                // They no longer hold a billet over that unit: the setting ends with it.
                $this->audit->recordAsSystem(self::AUTO_ADD_ENDED, fn () => $this->ics->clearAutoAdd($add->user_id, $add->unit_id));
            }
        }

        // The sender starts the conversation, so they are on it without being listed.
        return array_values(array_diff(array_unique(array_map('intval', array_filter($ids, fn ($id) => $id !== null))), [(int) $actor->forum_user_id]));
    }
}
