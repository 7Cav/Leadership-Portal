<?php

namespace App\Commands\Discord;

use DateTimeImmutable;

/**
 * A leader pings one person on Discord through cavbot2 (Epic 9, 9.1). `$reason` says what for:
 * - {@see self::SIGN}: `$trooperId`, on `$sectionId`'s roll call, to sign it. Troopers sign by replying on the forum,
 *   so the message links the posted roll call thread.
 * - {@see self::POST}: the leader of `$sectionId` (worked out here, `$trooperId` is ignored), to post the roll call,
 *   linking the portal's roll call page.
 *
 * `$week` is any moment in the week. `$confirmed` sends again although the same ping went out within the hour.
 * Handled by {@see PingOnDiscordHandler}.
 */
final readonly class PingOnDiscord
{
    public const SIGN = 'rollcall-sign';

    public const POST = 'rollcall-post';

    public const REASONS = [self::SIGN, self::POST];

    public function __construct(
        public int $sectionId,
        public ?int $trooperId,
        public string $reason,
        public DateTimeImmutable $week,
        public bool $confirmed = false,
    ) {}

    /** The roll call a ping is about, the `subject` it is logged under. */
    public static function subject(int $sectionId, DateTimeImmutable $weekStart): string
    {
        return "rollcall:{$sectionId}:{$weekStart->format('Y-m-d')}";
    }
}
