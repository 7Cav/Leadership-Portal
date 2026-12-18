<?php

namespace App\Repositories\GuideFeedbackRepository;

use App\Models\GuideFeedback;
use App\Repositories\GuideFeedbackRepository;
use Illuminate\Database\Eloquent\Collection;

class Eloquent implements GuideFeedbackRepository
{
    public function record(int $userId, string $guide, bool $helpful): ?GuideFeedback
    {
        $latest = GuideFeedback::query()
            ->where('user_id', $userId)
            ->where('guide', $guide)
            ->orderByDesc('id')
            ->value('helpful');
        if ($latest !== null && (bool) $latest === $helpful) {
            return null;
        }

        return GuideFeedback::query()->create([
            'user_id' => $userId,
            'guide' => $guide,
            'helpful' => $helpful,
            'created_at' => now(),
        ]);
    }

    public function forGuide(string $guide, int $limit): Collection
    {
        return GuideFeedback::query()
            ->with('user:id,username')
            ->where('guide', $guide)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function tally(string $guide): array
    {
        // Each person's latest press: the highest id per user, since rows are only ever added.
        $latest = GuideFeedback::query()
            ->selectRaw('max(id)')
            ->where('guide', $guide)
            ->groupBy('user_id');

        $yes = GuideFeedback::query()->whereIn('id', $latest)->where('helpful', true)->count();
        $no = GuideFeedback::query()->whereIn('id', $latest)->where('helpful', false)->count();

        return ['yes' => $yes, 'no' => $no];
    }
}
