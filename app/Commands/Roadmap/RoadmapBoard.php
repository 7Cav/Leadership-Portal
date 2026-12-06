<?php

namespace App\Commands\Roadmap;

use App\Authorization\RoadmapAccess;
use App\Models\RoadmapEpic;
use App\Models\RoadmapItem;
use App\Models\RoadmapStatus;
use App\Models\User;
use App\Repositories\RoadmapRepository;
use App\Support\Audit\AuditEnvelope;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * Every write to the roadmap board (AD-16): topics and epics added, edited, moved and removed. Each is checked against
 * {@see RoadmapAccess} before anything is written, so someone acted as, or a view-as preview, is refused whatever the
 * caller forgot to gate.
 *
 * S6 HQ's topic lands in Topics as an idea, whatever they send. An editor may add one straight into a month and give it
 * a status. A scheduled topic is never an idea: scheduling one makes it planned. S6 HQ may also add an epic; only the
 * editors change or remove one.
 */
class RoadmapBoard
{
    public function __construct(
        private readonly RoadmapRepository $roadmap,
        private readonly AuditEnvelope $audit,
        private readonly RoadmapAccess $access,
    ) {}

    public function addTopic(User $actor, string $title, ?string $details, ?int $epicId = null, ?int $issueNumber = null, ?string $month = null, ?RoadmapStatus $status = null): RoadmapItem
    {
        if (! $this->access->mayAdd($actor)) {
            throw new AuthorizationException('Only the roadmap editors and S6 HQ, signed in as themselves, may add a roadmap topic.');
        }
        [$title, $details] = $this->clean($title, $details);
        $epicId = $this->epic($epicId);
        if ($this->access->mayManage($actor)) {
            $month = $this->month($month);
            $status = $this->scheduled($month, $status ?? ($month === null ? RoadmapStatus::Idea : RoadmapStatus::Planned));
        } else {
            [$month, $status] = [null, RoadmapStatus::Idea];
        }

        return $this->audit->record(
            actorId: $actor->id,
            action: 'roadmap.topic_created',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->roadmap->createItem($title, $details, $month, $status, $epicId, $this->issue($issueNumber), $actor->id),
        );
    }

    /** Edit a topic's text, epic, issue and status (null keeps the status). */
    public function updateTopic(User $actor, RoadmapItem $item, string $title, ?string $details, ?int $epicId, ?int $issueNumber, ?RoadmapStatus $status = null): RoadmapItem
    {
        $this->authorizeChange($actor, $item);
        [$title, $details] = $this->clean($title, $details);
        $epicId = $this->epic($epicId);
        $status = $this->access->mayManage($actor) && $status !== null ? $this->scheduled($item->month, $status) : $item->status;

        return $this->audit->record(
            actorId: $actor->id,
            action: 'roadmap.topic_updated',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->roadmap->updateItem($item, $title, $details, $status, $epicId, $this->issue($issueNumber), $actor->id),
        );
    }

    /**
     * Put a topic in a month's column (null for Topics) at `$index`, as an editor drags it. Moving it nowhere new writes
     * nothing.
     */
    public function moveTopic(User $actor, RoadmapItem $item, ?string $month, int $index): RoadmapItem
    {
        $this->authorizeManage($actor);
        $month = $this->month($month);
        $index = max(0, $index);
        if ($month === $item->month && $index === $item->position) {
            return $item;
        }

        return $this->audit->record(
            actorId: $actor->id,
            action: 'roadmap.topic_moved',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->roadmap->moveItem($item, $month, $index, $this->scheduled($month, $item->status), $actor->id),
        );
    }

    public function deleteTopic(User $actor, RoadmapItem $item, ?string $reason = null): RoadmapItem
    {
        $this->authorizeChange($actor, $item);

        return $this->audit->record(
            actorId: $actor->id,
            action: 'roadmap.topic_deleted',
            reason: blank($reason) ? null : trim((string) $reason),
            reasonRequired: false,
            mutation: fn () => $this->roadmap->deleteItem($item),
        );
    }

    public function addEpic(User $actor, string $title, ?string $details, ?string $startsMonth, ?int $issueNumber = null): RoadmapEpic
    {
        if (! $this->access->mayAdd($actor)) {
            throw new AuthorizationException('Only the roadmap editors and S6 HQ, signed in as themselves, may add a roadmap epic.');
        }
        [$title, $details] = $this->clean($title, $details);
        $startsMonth = $this->month($startsMonth);

        return $this->audit->record(
            actorId: $actor->id,
            action: 'roadmap.epic_created',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->roadmap->createEpic($title, $details, $startsMonth, $this->issue($issueNumber), $actor->id),
        );
    }

    public function updateEpic(User $actor, RoadmapEpic $epic, string $title, ?string $details, ?string $startsMonth, ?int $issueNumber = null): RoadmapEpic
    {
        $this->authorizeManage($actor);
        [$title, $details] = $this->clean($title, $details);
        $startsMonth = $this->month($startsMonth);

        return $this->audit->record(
            actorId: $actor->id,
            action: 'roadmap.epic_updated',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->roadmap->updateEpic($epic, $title, $details, $startsMonth, $this->issue($issueNumber), $actor->id),
        );
    }

    /** Remove an epic. Its topics stay on the board, without an epic. */
    public function deleteEpic(User $actor, RoadmapEpic $epic): RoadmapEpic
    {
        $this->authorizeManage($actor);

        return $this->audit->record(
            actorId: $actor->id,
            action: 'roadmap.epic_deleted',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->roadmap->deleteEpic($epic),
        );
    }

    /** A topic in a month is at least planned. */
    private function scheduled(?string $month, RoadmapStatus $status): RoadmapStatus
    {
        return $month !== null && $status === RoadmapStatus::Idea ? RoadmapStatus::Planned : $status;
    }

    private function authorizeManage(User $actor): void
    {
        if (! $this->access->mayManage($actor)) {
            throw new AuthorizationException('Only the roadmap editors, signed in as themselves, may change the roadmap.');
        }
    }

    private function authorizeChange(User $actor, RoadmapItem $item): void
    {
        if (! $this->access->mayChange($actor, $item)) {
            throw new AuthorizationException('Only the roadmap editors, signed in as themselves, may change a topic.');
        }
    }

    /**
     * The title as one trimmed line and the details trimmed, or null when blank.
     *
     * @return array{0: string, 1: ?string}
     */
    private function clean(string $title, ?string $details): array
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        $details = $details === null ? null : trim($details);
        $details = $details === '' ? null : $details;

        if ($title === '' || mb_strlen($title) > RoadmapItem::MAX_TITLE_LENGTH) {
            throw new InvalidArgumentException('The title must be 1 to '.RoadmapItem::MAX_TITLE_LENGTH.' characters.');
        }
        if ($details !== null && mb_strlen($details) > RoadmapItem::MAX_DETAILS_LENGTH) {
            throw new InvalidArgumentException('The details must be at most '.RoadmapItem::MAX_DETAILS_LENGTH.' characters.');
        }

        return [$title, $details];
    }

    private function month(?string $month): ?string
    {
        if ($month === null || $month === '') {
            return null;
        }
        if (preg_match(RoadmapItem::MONTH_PATTERN, $month) !== 1) {
            throw new InvalidArgumentException('Give the month as YYYY-MM.');
        }

        return $month;
    }

    private function epic(?int $epicId): ?int
    {
        if ($epicId !== null && $this->roadmap->findEpic($epicId) === null) {
            throw new InvalidArgumentException('That epic no longer exists.');
        }

        return $epicId;
    }

    private function issue(?int $issueNumber): ?int
    {
        return $issueNumber !== null && $issueNumber > 0 ? $issueNumber : null;
    }
}
