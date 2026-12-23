<?php

namespace App\Commands\Attendance;

use App\Models\MakeupKind;
use App\Support\Time\WeekLabel;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * A submitted attendance batch asks for something no leader may record. Thrown before anything is
 * written — the batch is all-or-nothing — and lives in the CommandHandler layer so the rollcall
 * controller (3.8) can turn it into a form error (Controller → CommandHandler is allowed).
 */
class InvalidAttendanceMarkException extends RuntimeException
{
    /**
     * The troopers the batch was refused for, when the refusal is about specific troopers
     * (`notPlacedInSection`, `loaCovered`) — so a caller can say which marks cannot be saved. Empty otherwise.
     *
     * @var list<int>
     */
    public array $trooperIds = [];

    /**
     * Why those troopers were refused, when `$trooperIds` is set: `not_placed` (moved out of the section) or
     * `loa_covered` (their leave covers the week). A caller drops a moved trooper for good, but keeps a covered
     * trooper's signature, which is a separate fact the handler accepts. Null otherwise.
     */
    public ?string $reason = null;

    public static function notAThreadLink(): self
    {
        return new self('That link is not a forum thread. Open the roll call thread you started and paste its link, not the link to the forum section.');
    }

    public static function nothingToRecord(int $trooperId): self
    {
        return new self('Each trooper needs a practice mark or a roll call signature. Reload the page and try again.');
    }

    public static function loaIsDerived(int $trooperId): self
    {
        return new self('A trooper cannot be marked LOA by hand: LOA comes from LOA records.');
    }

    /**
     * The troopers are named in `$trooperIds`, not in the message, which stays in plain words for a toast or a
     * log: the caller (the rollcall screen's autosave) drops just these and keeps saving the rest.
     *
     * @param  list<int>  $trooperIds
     */
    public static function loaCovered(array $trooperIds): self
    {
        $exception = new self('These troopers are on LOA this week, so their mark comes from their LOA and cannot be set by hand.');
        $exception->trooperIds = $trooperIds;
        $exception->reason = 'loa_covered';

        return $exception;
    }

    public static function notASection(int $unitId): self
    {
        return new self('This unit is not a section; attendance is marked at a section practice.');
    }

    public static function duplicateTrooper(int $trooperId): self
    {
        return new self('A trooper appears more than once in this change. Reload the page and try again.');
    }

    /** The week is older than `WeekOf::floor()`, too far back to write. */
    public static function weekBeforeFloor(CarbonInterface $weekStart): self
    {
        return new self('The '.WeekLabel::phrase($weekStart).' is too far back to change.');
    }

    /** "I edited the forum post" has no mark posted to undo: none was made, or it was undone already (#766). */
    public static function nothingToUndo(): self
    {
        return new self('There is no posted mark to undo. Reload the page to see the roll call as it is.');
    }

    /** "Count this week" for a week the portal does not excuse automatically: nothing to count (13DEC26). */
    public static function notAutoExcused(): self
    {
        return new self('This week is not excused automatically for this trooper, so there is nothing to count. Reload the page to see the roll call as it is.');
    }

    /**
     * @param  list<int>  $trooperIds
     */
    /** A make-up marked by hand without what it stands for (#661), or with only part of it. */
    public static function makeupIncomplete(MakeupKind $kind): self
    {
        $exception = new self(match ($kind) {
            MakeupKind::Practice => "Pick which section's practice the make-up was at.",
            MakeupKind::Operation, MakeupKind::Ftx => 'Pick the '.($kind === MakeupKind::Ftx ? 'FTX' : 'operation').' from the calendar.',
            MakeupKind::ClassType => 'Pick the S7 class from the calendar, or name it.',
            MakeupKind::Event => 'Pick the event from the calendar, or name it.',
            MakeupKind::ServerHour => 'Say which server and which leader was present.',
        });
        $exception->reason = 'makeup_incomplete';

        return $exception;
    }

    /** A make-up marked by hand that names nothing it stands for (#661). */
    public static function makeupWithoutSource(array $trooperIds): self
    {
        $exception = new self('A make-up marked by hand needs what it was: pick the practice, event or class it stands for.');
        $exception->trooperIds = $trooperIds;
        $exception->reason = 'makeup_refused';

        return $exception;
    }

    /** An S7 class accepted without saying how the leader confirmed it. */
    public static function classNotConfirmed(): self
    {
        $exception = new self('Confirm the class with S7, or check the graduation post, before you accept it as a make-up.');
        $exception->reason = 'makeup_incomplete';

        return $exception;
    }

    public static function graduationPostLink(): self
    {
        $exception = new self('Paste the link to the graduation post.');
        $exception->reason = 'makeup_incomplete';

        return $exception;
    }

    public static function makeupNoteTooLong(): self
    {
        $exception = new self('The make-up note is too long. Keep it under 500 characters.');
        $exception->reason = 'makeup_incomplete';

        return $exception;
    }

    /** A make-up the section's accountability options do not count, or one that names a practice or event that cannot be it. */
    public static function makeupRefused(array $trooperIds, string $why): self
    {
        $exception = new self($why);
        $exception->trooperIds = $trooperIds;
        $exception->reason = 'makeup_refused';

        return $exception;
    }

    public static function notPlacedInSection(array $trooperIds, int $sectionId): self
    {
        $exception = new self(sprintf(
            'Some troopers are not placed in this section, and a trooper is marked only at their own section practice. Reload the page to see the section as it is now.',
            implode(', ', $trooperIds),
            $sectionId,
        ));
        $exception->trooperIds = $trooperIds;
        $exception->reason = 'not_placed';

        return $exception;
    }
}
