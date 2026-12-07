<?php

namespace App\Repositories\RoadmapRepository;

use App\Models\RoadmapEpic;
use App\Models\RoadmapItem;
use App\Models\RoadmapStatus;
use App\Repositories\RoadmapRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Eloquent implements RoadmapRepository
{
    public function items(): Collection
    {
        return RoadmapItem::query()->with('author')
            ->orderByRaw('month is not null')->orderBy('month')->orderBy('position')->orderBy('id')
            ->get();
    }

    public function epics(): Collection
    {
        return RoadmapEpic::query()
            ->orderByRaw('starts_month is null')->orderBy('starts_month')->orderBy('title')->orderBy('id')
            ->get();
    }

    public function findItem(int $id): ?RoadmapItem
    {
        return RoadmapItem::query()->find($id);
    }

    public function findEpic(int $id): ?RoadmapEpic
    {
        return RoadmapEpic::query()->find($id);
    }

    public function createItem(string $title, ?string $details, ?string $month, RoadmapStatus $status, ?int $epicId, ?int $issueNumber, int $userId): RoadmapItem
    {
        return RoadmapItem::query()->create([
            'title' => $title,
            'details' => $details,
            'month' => $month,
            'position' => $this->column($month)->count(),
            'status' => $status,
            'epic_id' => $epicId,
            'issue_number' => $issueNumber,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }

    public function updateItem(RoadmapItem $item, string $title, ?string $details, RoadmapStatus $status, ?int $epicId, ?int $issueNumber, int $userId): RoadmapItem
    {
        $item->fill([
            'title' => $title,
            'details' => $details,
            'status' => $status,
            'epic_id' => $epicId,
            'issue_number' => $issueNumber,
            'updated_by' => $userId,
        ])->save();

        return $item;
    }

    public function moveItem(RoadmapItem $item, ?string $month, int $index, RoadmapStatus $status, int $userId): RoadmapItem
    {
        return DB::transaction(function () use ($item, $month, $index, $status, $userId) {
            $from = $item->month;
            $others = $this->column($month, except: $item->id)->all();
            array_splice($others, max(0, min($index, count($others))), 0, [$item]);

            $item->fill(['month' => $month, 'status' => $status, 'updated_by' => $userId]);
            foreach ($others as $position => $row) {
                $row->position = $position;
                if ($row->isDirty()) {
                    $row->save();
                }
            }

            if ($from !== $month) {
                $this->renumber($from);
            }

            return $item;
        });
    }

    public function deleteItem(RoadmapItem $item): RoadmapItem
    {
        return DB::transaction(function () use ($item) {
            $item->delete();
            $this->renumber($item->month);

            return $item;
        });
    }

    public function createEpic(string $title, ?string $details, ?string $startsMonth, ?int $issueNumber, int $userId): RoadmapEpic
    {
        return RoadmapEpic::query()->create([
            'title' => $title,
            'details' => $details,
            'starts_month' => $startsMonth,
            'issue_number' => $issueNumber,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }

    public function updateEpic(RoadmapEpic $epic, string $title, ?string $details, ?string $startsMonth, ?int $issueNumber, int $userId): RoadmapEpic
    {
        $epic->fill(['title' => $title, 'details' => $details, 'starts_month' => $startsMonth, 'issue_number' => $issueNumber, 'updated_by' => $userId])->save();

        return $epic;
    }

    public function deleteEpic(RoadmapEpic $epic): RoadmapEpic
    {
        return DB::transaction(function () use ($epic) {
            // Done here as well as by the foreign key, which SQLite enforces only with its pragma on.
            RoadmapItem::query()->where('epic_id', $epic->id)->update(['epic_id' => null]);
            $epic->delete();

            return $epic;
        });
    }

    /** @return Collection<int, RoadmapItem> */
    private function column(?string $month, ?int $except = null): Collection
    {
        return RoadmapItem::query()
            ->when($month === null, fn ($query) => $query->whereNull('month'), fn ($query) => $query->where('month', $month))
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->orderBy('position')->orderBy('id')->get();
    }

    private function renumber(?string $month): void
    {
        foreach ($this->column($month)->values() as $position => $row) {
            if ($row->position !== $position) {
                $row->position = $position;
                $row->save();
            }
        }
    }
}
