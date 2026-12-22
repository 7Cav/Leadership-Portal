<?php

namespace App\Integration\Cav\Data;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Throwable;

/**
 * One award on a trooper's milpac, as the full roster reports it (`awards[]`): its name, the citation text, the date,
 * the image Cav serves for it and its id. Only the name is required; every other field degrades to null on drift.
 * `sameDayRecords` is the text of the trooper's service records dated the day of the award ("Graduated DCS ITW Ground
 * School"), set by the caller: when the citation does not say which game the badge was earned in, those records do.
 * Wings are often given days after the evaluation, on a day whose records name no game, so `priorCourse` keeps the
 * nearest aviation course passed or graduated in the {@see PRIOR_COURSE_DAYS} days before the award ("Passed Foxhole
 * Ground School Evaluation"), which names it then.
 *
 * The image is written into a roll call's [IMG] tag (`{{qualification}}`), so it is kept only when it has the shape of
 * the rank insignia Cav serves ({@see CavRosterEntry::RANK_IMAGE}): https on 7cav.us, a plain path and an optional
 * numeric version. Anything else is dropped, so a changed or hostile payload can never put another host or a BBCode tag
 * into a forum post.
 */
readonly class CavAward
{
    /** The longest citation kept; longer text is cut, as only its words about the game are read. */
    public const DETAILS_LENGTH = 2000;

    /** How many days before the award a passed or graduated course is still read as the one it was given for. */
    public const PRIOR_COURSE_DAYS = 30;

    /** A record of a passed or graduated aviation course, as milpacs word them. */
    private const AVIATION_COURSE = '/^(?:graduated|passed)\b.*\b(?:ground\s+school|rotary|fixed\s+wing|aviation|flight|carrier|aircrew|pilot)\b/iu';

    public function __construct(
        public string $name,
        public ?string $details = null,
        public ?DateTimeImmutable $awardedOn = null,
        public ?string $imageUrl = null,
        public ?string $uid = null,
        public ?string $sameDayRecords = null,
        public ?string $priorCourse = null,
    ) {}

    /**
     * Null when the entry is not an object or carries no name. `$records` is the trooper's `records[]`, whose entries
     * dated the day of the award are kept as {@see $sameDayRecords}, one per line.
     *
     * @param  array<mixed>  $records
     */
    public static function fromPayload(mixed $payload, array $records = []): ?self
    {
        if (! is_array($payload)) {
            return null;
        }

        $name = self::text($payload['awardName'] ?? null);

        if ($name === null) {
            return null;
        }

        $details = self::text($payload['awardDetails'] ?? null);
        $image = self::text($payload['awardImageUrl'] ?? null);
        $uid = self::text($payload['awardUid'] ?? null);

        $awardedOn = self::date($payload['awardDate'] ?? null);

        return new self(
            name: mb_substr($name, 0, 100),
            details: $details === null ? null : mb_substr($details, 0, self::DETAILS_LENGTH),
            awardedOn: $awardedOn,
            imageUrl: $image !== null && preg_match(CavRosterEntry::RANK_IMAGE, $image) === 1 ? $image : null,
            uid: $uid !== null && strlen($uid) <= 64 ? $uid : null,
            sameDayRecords: $awardedOn === null ? null : self::recordsOn($awardedOn, $records),
            priorCourse: $awardedOn === null ? null : self::courseBefore($awardedOn, $records),
        );
    }

    /**
     * The text of the records dated the same day as `$day`, one per line, cut to {@see DETAILS_LENGTH}; null with none.
     *
     * @param  array<mixed>  $records
     */
    private static function recordsOn(DateTimeImmutable $day, array $records): ?string
    {
        $lines = [];

        foreach ($records as $record) {
            if (! is_array($record)) {
                continue;
            }

            $text = self::text($record['recordDetails'] ?? null);
            $date = self::date($record['recordDate'] ?? null);

            if ($text !== null && $date !== null && $date->format('Y-m-d') === $day->format('Y-m-d')) {
                $lines[] = $text;
            }
        }

        return $lines === [] ? null : mb_substr(implode("\n", $lines), 0, self::DETAILS_LENGTH);
    }

    /**
     * The text of the latest aviation course record dated in the {@see PRIOR_COURSE_DAYS} days before `$day`, null
     * with none. The day itself is left to {@see recordsOn()}.
     *
     * @param  array<mixed>  $records
     */
    private static function courseBefore(DateTimeImmutable $day, array $records): ?string
    {
        $to = $day->format('Y-m-d');
        $from = $day->modify('-'.self::PRIOR_COURSE_DAYS.' days')->format('Y-m-d');
        $best = null;
        $bestDate = null;

        foreach ($records as $record) {
            if (! is_array($record)) {
                continue;
            }

            $text = self::text($record['recordDetails'] ?? null);
            $date = self::date($record['recordDate'] ?? null)?->format('Y-m-d');

            if ($text === null || $date === null || $date < $from || $date >= $to || preg_match(self::AVIATION_COURSE, $text) !== 1) {
                continue;
            }

            if ($bestDate === null || $date > $bestDate) {
                $best = $text;
                $bestDate = $date;
            }
        }

        return $best === null ? null : mb_substr($best, 0, self::DETAILS_LENGTH);
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        $text = self::text($value);

        if ($text === null) {
            return null;
        }

        try {
            return new CarbonImmutable($text);
        } catch (Throwable) {
            return null;
        }
    }
}
