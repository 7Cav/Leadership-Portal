<?php

namespace App\Commands\SignIn;

use App\Authorization\SignInRoster;
use App\Models\SignInTitleConfirmation;
use App\Models\User;
use App\Repositories\SignInTitleConfirmationRepository;
use App\Repositories\TrooperRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * Confirm that a title that counts by name for sign-in is held by nobody on purpose (18DEC26), such as a billet the Cav
 * keeps vacant: Staff grants > Who can sign in then shows the reason instead of the warning, for as long as nobody holds
 * it. Only a title on the list ({@see SignInRoster::titles()}) that nobody serving holds now may be confirmed.
 *
 * Admin-only, enforced by the controller (AD-6). Audited with a required reason (AD-16) as `sign_in_title.confirmed`.
 */
class ConfirmUnheldTitle
{
    public const ACTION = 'sign_in_title.confirmed';

    public function __construct(
        private readonly SignInRoster $roster,
        private readonly TrooperRepository $troopers,
        private readonly SignInTitleConfirmationRepository $confirmations,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws InvalidTitleConfirmationException when the title is not listed, is held, or is confirmed already
     */
    public function handle(User $actor, string $title, string $reason): SignInTitleConfirmation
    {
        $row = collect($this->roster->titles($this->troopers->serving()))
            ->first(fn (array $row) => SignInTitleConfirmation::keyFor($row['title']) === SignInTitleConfirmation::keyFor($title))
            ?? throw InvalidTitleConfirmationException::notListed();

        if ($row['holders'] !== []) {
            throw InvalidTitleConfirmationException::held();
        }

        return $this->audit->record(
            actorId: $actor->id,
            action: self::ACTION,
            reason: $reason,
            reasonRequired: true,
            mutation: function () use ($row, $reason, $actor): SignInTitleConfirmation {
                if ($this->confirmations->find($row['title']) !== null) {
                    throw InvalidTitleConfirmationException::alreadyConfirmed();
                }

                return $this->confirmations->confirm($row['title'], $reason, $actor->id);
            },
        );
    }
}
