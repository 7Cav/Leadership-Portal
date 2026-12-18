<?php

namespace App\Repositories;

use App\Models\GuideFeedback;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sole DB access for `guide_feedback` (AD-2): the Yes and No presses under each guide. Only added to, never changed.
 */
interface GuideFeedbackRepository
{
    /**
     * Log one press by the user on the guide `{section}/{slug}`, only when it changes their answer: null, logging
     * nothing, when their latest press on the guide was the same answer.
     */
    public function record(int $userId, string $guide, bool $helpful): ?GuideFeedback;

    /**
     * The guide's presses, newest first, each with its user, at most `$limit`.
     *
     * @return Collection<int, GuideFeedback>
     */
    public function forGuide(string $guide, int $limit): Collection;

    /**
     * How many people answered Yes and No on the guide, counting only each person's latest press.
     *
     * @return array{yes: int, no: int}
     */
    public function tally(string $guide): array;
}
