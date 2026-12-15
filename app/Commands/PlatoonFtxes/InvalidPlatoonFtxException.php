<?php

namespace App\Commands\PlatoonFtxes;

use App\Support\Time\WeekLabel;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * A platoon FTX that cannot be saved or deleted as asked. Thrown before anything is written (or inside the write's
 * transaction, which rolls it back); the message is worded for the leader, so the controller shows it as a form error.
 */
class InvalidPlatoonFtxException extends RuntimeException
{
    public static function notAPlatoon(): self
    {
        return new self('Only a platoon schedules a platoon FTX.');
    }

    public static function noGame(): self
    {
        return new self('Set the game this platoon plays first: the FTX is read from that game\'s servers.');
    }

    public static function badTimes(): self
    {
        return new self('The FTX has to end after it starts.');
    }

    public static function tooShort(int $minutes): self
    {
        return new self("An FTX lasts at least {$minutes} minutes.");
    }

    public static function tooLong(int $hours): self
    {
        return new self("An FTX lasts at most {$hours} hours.");
    }

    public static function outOfRange(): self
    {
        return new self('This date is too far back, or more than a year ahead.');
    }

    public static function titleMissing(): self
    {
        return new self('Give the FTX a name.');
    }

    public static function notInPlatoon(): self
    {
        return new self('Only this platoon\'s own sections can have their practice replaced. Reload the page and try again.');
    }

    public static function weekSent(string $section, CarbonInterface $weekStart): self
    {
        return new self("{$section}'s report for the ".WeekLabel::phrase($weekStart).' is already sent, so its practice can no longer change.');
    }

    public static function practiceRead(string $section): self
    {
        return new self("{$section}'s practice this week was already read from the game servers, so it can no longer be replaced or put back.");
    }

    public static function replacedByAnother(string $section, string $other): self
    {
        return new self("{$section}'s practice this week is already replaced by {$other}. Untick it there first.");
    }

    public static function alreadyRead(): self
    {
        return new self('This FTX was already read from the game servers, so it can no longer change.');
    }

    public static function gone(): self
    {
        return new self('That FTX is no longer scheduled. Reload the page.');
    }
}
