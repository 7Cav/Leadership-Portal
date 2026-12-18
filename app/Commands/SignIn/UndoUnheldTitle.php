<?php

namespace App\Commands\SignIn;

use App\Models\SignInTitleConfirmation;
use App\Models\User;
use App\Repositories\SignInTitleConfirmationRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * Take back an Admin's confirmation that nobody holds a sign-in title on purpose ({@see ConfirmUnheldTitle}): the
 * warning shows again while nobody holds it.
 *
 * Admin-only, enforced by the controller (AD-6). Audited with a required reason (AD-16) as `sign_in_title.unconfirmed`.
 */
class UndoUnheldTitle
{
    public const ACTION = 'sign_in_title.unconfirmed';

    public function __construct(
        private readonly SignInTitleConfirmationRepository $confirmations,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws InvalidTitleConfirmationException when the title is not confirmed
     */
    public function handle(User $actor, string $title, string $reason): SignInTitleConfirmation
    {
        return $this->audit->record(
            actorId: $actor->id,
            action: self::ACTION,
            reason: $reason,
            reasonRequired: true,
            mutation: fn (): SignInTitleConfirmation => $this->confirmations->remove($title) ?? throw InvalidTitleConfirmationException::notConfirmed(),
        );
    }
}
