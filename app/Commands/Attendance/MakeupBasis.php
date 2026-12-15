<?php

namespace App\Commands\Attendance;

use App\Models\MakeupKind;
use App\Repositories\AttendanceRepository;

/**
 * What a hand-marked make-up stands for (#661), as the leader picked it: the kind, and what backs it. Checked here for
 * its shape only; whether the section counts it, and whether the practice or event is one of that week's, is
 * {@see MarkAttendanceHandler}'s check.
 *
 * - Another section's practice (`sp`): the host section.
 * - An operation or FTX: the calendar event; an FTX may instead be a platoon FTX scheduled in the portal (13DEC26).
 * - An S7 class: the calendar event, or a note naming the class when it is not on the calendar, and always how the
 *   leader confirmed it: with S7 (`s7`), or from the graduation post (`graduation_post`), whose link is then required.
 * - Another official event: the calendar event, or a note naming it.
 * - A server hour with a leader present: a note (which server, which leader).
 */
final readonly class MakeupBasis
{
    public const CONFIRMED_S7 = 's7';

    public const CONFIRMED_GRADUATION_POST = 'graduation_post';

    public const NOTE_MAX = 500;

    public function __construct(
        public MakeupKind $kind,
        public ?int $sectionId = null,
        public ?int $eventId = null,
        public ?string $note = null,
        public ?string $confirmed = null,
        public ?string $link = null,
        public ?int $ftxId = null,
    ) {
        $note = $this->note === null ? '' : trim($this->note);

        $complete = match ($kind) {
            MakeupKind::Practice => $sectionId !== null,
            MakeupKind::Operation => $eventId !== null,
            MakeupKind::Ftx => $eventId !== null || $ftxId !== null,
            MakeupKind::ClassType, MakeupKind::Event => $eventId !== null || $note !== '',
            MakeupKind::ServerHour => $note !== '',
        };

        if (! $complete) {
            throw InvalidAttendanceMarkException::makeupIncomplete($kind);
        }

        if ($kind === MakeupKind::ClassType) {
            if (! in_array($confirmed, [self::CONFIRMED_S7, self::CONFIRMED_GRADUATION_POST], true)) {
                throw InvalidAttendanceMarkException::classNotConfirmed();
            }

            if ($confirmed === self::CONFIRMED_GRADUATION_POST && ! self::isLink($link)) {
                throw InvalidAttendanceMarkException::graduationPostLink();
            }
        }

        if (mb_strlen($note) > self::NOTE_MAX || ($link !== null && mb_strlen($link) > self::NOTE_MAX)) {
            throw InvalidAttendanceMarkException::makeupNoteTooLong();
        }
    }

    /**
     * From the roll call's request (`marks.*.makeup`, `makeup_checks.*.makeup`), already validated for types. Null
     * when none was given.
     *
     * @param  array<string, mixed>|null  $input
     */
    public static function fromInput(?array $input): ?self
    {
        if ($input === null || ! isset($input['kind'])) {
            return null;
        }

        $text = fn (string $key) => isset($input[$key]) && trim((string) $input[$key]) !== '' ? trim((string) $input[$key]) : null;

        return new self(
            kind: MakeupKind::from((string) $input['kind']),
            sectionId: isset($input['section_id']) ? (int) $input['section_id'] : null,
            eventId: isset($input['event_id']) ? (int) $input['event_id'] : null,
            note: $text('note'),
            confirmed: $text('confirmed'),
            link: $text('link'),
            ftxId: isset($input['ftx_id']) ? (int) $input['ftx_id'] : null,
        );
    }

    /** The columns {@see AttendanceRepository} writes beside the mark. */
    public function columns(?int $markedBy): array
    {
        $note = $this->note === null || trim($this->note) === '' ? null : trim($this->note);

        return [
            'makeup_kind' => $this->kind->value,
            'makeup_section_id' => $this->kind === MakeupKind::Practice ? $this->sectionId : null,
            'makeup_event_id' => $this->kind === MakeupKind::Practice || $this->ftxId !== null ? null : $this->eventId,
            'makeup_ftx_id' => $this->kind === MakeupKind::Ftx ? $this->ftxId : null,
            'makeup_note' => $this->kind === MakeupKind::Practice ? null : $note,
            'makeup_confirmed' => $this->kind === MakeupKind::ClassType ? $this->confirmed : null,
            'makeup_link' => $this->kind === MakeupKind::ClassType && $this->confirmed === self::CONFIRMED_GRADUATION_POST ? $this->link : null,
            'makeup_marked_by' => $markedBy,
        ];
    }

    private static function isLink(?string $link): bool
    {
        return $link !== null && filter_var($link, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $link) === 1;
    }
}
