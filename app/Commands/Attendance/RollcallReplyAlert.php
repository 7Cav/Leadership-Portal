<?php

namespace App\Commands\Attendance;

use App\Models\RollcallSignature;
use App\Support\Time\WeekLabel;
use Carbon\CarbonImmutable;

/**
 * One reply the section's leaders are told about ({@see RollcallReplyAlerts}): a trooper's latest reply on the week's
 * roll call thread that says they cannot attend or asks for a make-up, read for the first time. Worded here, so the
 * bell and the Discord message say the same thing.
 */
final readonly class RollcallReplyAlert
{
    public function __construct(
        public int $sectionId,
        public string $section,
        public CarbonImmutable $weekStart,
        public int $trooperId,
        public ?int $trooperCavId,
        public string $trooper,
        public RollcallSignature $answer,
    ) {}

    /** `PFC Doe.J can't attend 1/A/1-7's practice, Week Ending 18DEC26.`, or `... asked for a make-up for ...`. */
    public function message(): string
    {
        $practice = "{$this->section}'s practice, Week Ending ".WeekLabel::ending($this->weekStart);

        return $this->answer === RollcallSignature::MakeupRequested
            ? "{$this->trooper} asked for a make-up for {$practice}."
            : "{$this->trooper} can't attend {$practice}.";
    }

    /** The section's roll call for the week, opened on the trooper's card (`?focus=`). */
    public function url(bool $absolute = false): string
    {
        return route('rollcall.show', ['unit' => $this->sectionId, 'week' => $this->weekStart->toDateString(), 'focus' => $this->trooperId], $absolute);
    }
}
