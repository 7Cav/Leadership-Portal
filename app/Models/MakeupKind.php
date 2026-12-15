<?php

namespace App\Models;

/**
 * What a make-up stands for (#661): the kinds of attendance a section's accountability options can count as a make-up
 * (`Commands\Units\AccountabilityRules`). Stored in `attendance.makeup_kind` and `makeup_checks.kind`; the values are the option
 * keys, except another section's practice, which three options decide between them (in own unit, elsewhere in the
 * battalion, in another game).
 */
enum MakeupKind: string
{
    case Practice = 'sp';
    case Operation = 'operation';
    case ClassType = 'class';
    case Ftx = 'ftx';
    case Event = 'event';
    case ServerHour = 'server_hour';

    /** The label the leader picks it by. */
    public function label(): string
    {
        return match ($this) {
            self::Practice => "Another section's practice",
            self::Operation => 'Operation',
            self::ClassType => 'S7 class',
            self::Ftx => 'FTX',
            self::Event => 'Other official event',
            self::ServerHour => 'Server hour with a leader present',
        };
    }

    /** The same, in a sentence: "doesn't count S7 classes as make-ups". */
    public function plural(): string
    {
        return match ($this) {
            self::Practice => "other sections' practices",
            self::Operation => 'operations',
            self::ClassType => 'S7 classes',
            self::Ftx => 'FTXs',
            self::Event => 'other official events',
            self::ServerHour => 'server hours with a leader present',
        };
    }

    /** The calendar kind an event must have to stand for this make-up (`Game::eventKind()`), or null for none. */
    public function calendarKind(): ?string
    {
        return match ($this) {
            self::Operation => 'operation',
            self::ClassType => 'class',
            self::Ftx => 'ftx',
            default => null,
        };
    }
}
