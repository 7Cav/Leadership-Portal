<?php

namespace App\Repositories;

use App\Models\RoadmapEpic;
use App\Models\RoadmapItem;
use App\Models\RoadmapStatus;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `roadmap_items` and `roadmap_epics` (AD-2). Portal-owned (AD-22): only the audited
 * `app/Commands/Roadmap` Commands write them. A month is `YYYY-MM`; a null month is the Topics column.
 */
interface RoadmapRepository
{
    /**
     * Every topic with its author, ordered by month (Topics first) and then position.
     *
     * @return Collection<int, RoadmapItem>
     */
    public function items(): Collection;

    /**
     * Every epic, by start month (those without one last), then title.
     *
     * @return Collection<int, RoadmapEpic>
     */
    public function epics(): Collection;

    public function findItem(int $id): ?RoadmapItem;

    public function findEpic(int $id): ?RoadmapEpic;

    /** Add a topic at the bottom of `$month`'s column. */
    public function createItem(string $title, ?string $details, ?string $month, RoadmapStatus $status, ?int $epicId, ?int $issueNumber, int $userId): RoadmapItem;

    public function updateItem(RoadmapItem $item, string $title, ?string $details, RoadmapStatus $status, ?int $epicId, ?int $issueNumber, int $userId): RoadmapItem;

    /**
     * Put the topic in `$month`'s column at `$index` (0 is the top; past the end means the bottom), with `$status`,
     * renumbering the column it left and the one it joined.
     */
    public function moveItem(RoadmapItem $item, ?string $month, int $index, RoadmapStatus $status, int $userId): RoadmapItem;

    /** Remove the topic for good, closing the gap it leaves in its column. */
    public function deleteItem(RoadmapItem $item): RoadmapItem;

    public function createEpic(string $title, ?string $details, ?string $startsMonth, ?int $issueNumber, int $userId): RoadmapEpic;

    public function updateEpic(RoadmapEpic $epic, string $title, ?string $details, ?string $startsMonth, ?int $issueNumber, int $userId): RoadmapEpic;

    /** Remove the epic for good. Its topics stay, without an epic. */
    public function deleteEpic(RoadmapEpic $epic): RoadmapEpic;
}
