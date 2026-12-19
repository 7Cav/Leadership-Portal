<?php

namespace App\Commands\SignIn;

use DomainException;

/**
 * A confirmation on Staff grants > Who can sign in the rules refuse: a title that is not one that counts by name, one
 * someone holds now, one confirmed already, or an undo with nothing confirmed. The controller turns it into a form error.
 */
class InvalidTitleConfirmationException extends DomainException
{
    public static function notListed(): self
    {
        return new self('This title is not one that counts by name for sign-in.');
    }

    public static function held(): self
    {
        return new self('Someone serving holds this title now, so there is nothing to confirm.');
    }

    public static function alreadyConfirmed(): self
    {
        return new self('This title is confirmed already.');
    }

    public static function notConfirmed(): self
    {
        return new self('This title is not confirmed, so there is nothing to undo.');
    }
}
