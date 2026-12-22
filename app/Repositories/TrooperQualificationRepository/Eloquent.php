<?php

namespace App\Repositories\TrooperQualificationRepository;

use App\Models\TrooperQualification;
use App\Repositories\TrooperQualificationRepository;
use App\Repositories\TrooperQualificationWrite;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Eloquent implements TrooperQualificationRepository
{
    public function sync(array $awardsByTrooperId): array
    {
        return DB::transaction(function () use ($awardsByTrooperId) {
            $inserted = 0;
            $updated = 0;
            $deleted = 0;

            $stored = collect();
            foreach (array_chunk(array_keys($awardsByTrooperId), 500) as $chunk) {
                $stored = $stored->concat(TrooperQualification::query()->whereIn('trooper_id', $chunk)->orderBy('id')->get());
            }
            $stored = $stored->groupBy('trooper_id');

            foreach ($awardsByTrooperId as $trooperId => $awards) {
                /** @var Collection<int, TrooperQualification> $left */
                $left = ($stored->get($trooperId) ?? collect())->values();

                foreach ($awards as $award) {
                    $values = [
                        'award' => $award->name,
                        'details' => $award->details,
                        'same_day_records' => $award->sameDayRecords,
                        'prior_course' => $award->priorCourse,
                        'awarded_on' => $award->awardedOn?->format('Y-m-d'),
                        'image_url' => $award->imageUrl,
                        'award_uid' => $award->uid,
                    ];

                    // The same award as one stored: by its id on the milpac, else by its name and date.
                    $index = $left->search(fn (TrooperQualification $row) => $this->same($row, $award));

                    if ($index === false) {
                        TrooperQualification::query()->create(['trooper_id' => $trooperId, ...$values]);
                        $inserted++;

                        continue;
                    }

                    $row = $left->pull($index);
                    $left = $left->values();
                    $row->fill($values);

                    if ($row->isDirty()) {
                        $row->save();
                        $updated++;
                    }
                }

                if ($left->isNotEmpty()) {
                    $deleted += TrooperQualification::query()->whereIn('id', $left->pluck('id'))->delete();
                }
            }

            return ['inserted' => $inserted, 'updated' => $updated, 'deleted' => $deleted];
        });
    }

    public function forTroopers(array $trooperIds): Collection
    {
        if ($trooperIds === []) {
            return collect();
        }

        return TrooperQualification::query()
            ->whereIn('trooper_id', $trooperIds)
            ->orderBy('id')
            ->get()
            ->groupBy('trooper_id');
    }

    private function same(TrooperQualification $row, TrooperQualificationWrite $award): bool
    {
        if ($row->award_uid !== null && $award->uid !== null) {
            return $row->award_uid === $award->uid;
        }

        return mb_strtolower($row->award) === mb_strtolower($award->name)
            && $row->awarded_on?->format('Y-m-d') === $award->awardedOn?->format('Y-m-d');
    }
}
