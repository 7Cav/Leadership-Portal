<?php

namespace App\Repositories;

use App\Models\SignInTitleConfirmation;
use Illuminate\Support\Collection;

/**
 * The titles an Admin confirmed nobody holds on purpose (Staff grants > Who can sign in, 18DEC26), each with why.
 */
interface SignInTitleConfirmationRepository
{
    /**
     * Every confirmation with who gave it, keyed by {@see SignInTitleConfirmation::keyFor()}.
     *
     * @return Collection<string, SignInTitleConfirmation>
     */
    public function all(): Collection;

    /** The confirmation for `$title`, or null. */
    public function find(string $title): ?SignInTitleConfirmation;

    /** Record that nobody holds `$title` on purpose, replacing an earlier confirmation of it. */
    public function confirm(string $title, string $reason, int $userId): SignInTitleConfirmation;

    /** Take a confirmation back; returns the row as it was, no longer stored, or null when there was none. */
    public function remove(string $title): ?SignInTitleConfirmation;
}
