<?php

namespace App\Integration\Cav\Data;

use App\Integration\Cav\CavRequestException;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Throwable;

/**
 * A trooper's Cav-authoritative roster record (AD-5): rank, billet and MOS as api.7cav.us
 * reports them, for the full-roster read (story 2.1) rather than the single-trooper lookup.
 *
 * Deliberately distinct from {@see CavRosterProfile}: that DTO exists to resolve a *forum*
 * identity and throws when it cannot, but a roster sweep must not lose an otherwise-good
 * trooper record just because Cav has no forum account linked to it yet. Only `cavId` — the
 * milpac relation id, which is always the caller's map key, never the payload's — is strict
 * here. Every other field degrades to null on drift, per AC #6: a bad row costs a caller a
 * field, not the record.
 *
 * `tis`/`tig` are the *dates* Cav reports (`joinDate`/`promotionDate`) — points in time, not
 * durations. A caller wanting an actual time-in-service/time-in-grade span computes it from
 * these against the current date; that is a display concern, not this seam's.
 *
 * `positionId` is the primary billet's numeric id (2.5): Cav's API names a trooper's role, never
 * their section — `positionId` is the only stable key a portal-owned mapping (billet → section)
 * can be keyed on, since `billet`/`positionTitle` is free text a reorg could rename.
 *
 * `secondaryBillets` are the titles of the secondary billets (`secondaries[].positionTitle`), trimmed, blanks and
 * repeats dropped; a missing or malformed list degrades to an empty one. Only the sign-in rule reads them.
 *
 * `username`/`forumUserId` are the linked forum account (2.10), how 7Cav names a member
 * (`SGT Vasquez.R`). Both degrade to null independently — a roster row with no forum account
 * (`"user": null`) is still a trooper. The payload's `realName` is deliberately never read: the
 * portal has no use for it (data minimisation).
 *
 * `discordId` is the trooper's Discord user id (`discordId`, #1228), which the portal only turns into a link to their Discord
 * profile. Kept as a string, never parsed to an int (a snowflake is up to 20 digits), and only when it is 17 to 20 digits;
 * Cav sends `''` for a trooper with none, and anything else degrades to null, so it is always safe in a URL.
 *
 * `rankImageUrl` is the rank insignia Cav serves (`rank.rankImageUrl`), which the rollcall template prints into an
 * [IMG] tag (3.10). Only an https URL on 7cav.us with a plain path is kept, plus the numeric cache-busting query
 * the forum adds (`22.jpg?1741376831`); anything else degrades to null, so a changed or hostile payload can never
 * put another host or a BBCode tag into a forum post.
 */
readonly class CavRosterEntry
{
    /** A Discord user id: a snowflake of 17 to 20 digits. */
    public const DISCORD_ID = '/^\d{17,20}$/D';

    /** The rank images Cav serves: https on 7cav.us, a plain path and an optional numeric `?version`, short enough for the column. */
    public const RANK_IMAGE = '#^https://7cav\.us/[A-Za-z0-9._~%/-]{1,200}(\?[0-9]{1,20})?$#D';

    public function __construct(
        public int $cavId,
        public DateTimeImmutable $fetchedAt,
        public ?string $rankShort = null,
        public ?string $rankFull = null,
        public ?string $username = null,
        public ?int $forumUserId = null,
        public ?string $mos = null,
        public ?string $billet = null,
        public ?int $positionId = null,
        public ?DateTimeImmutable $tis = null,
        public ?DateTimeImmutable $tig = null,
        public ?RosterType $status = null,
        public ?string $rankImageUrl = null,
        /** @var list<string> */
        public array $secondaryBillets = [],
        public ?string $discordId = null,
    ) {
        if ($cavId <= 0) {
            throw CavRequestException::malformedProfile("cav id {$cavId} is not a positive integer");
        }
    }

    /**
     * Build from a `Profile`/`LiteProfile` body. `$cavId` comes from the caller because the
     * milpac relation id is not part of the payload — it is the roster map key.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(int $cavId, array $payload, DateTimeImmutable $fetchedAt): self
    {
        // The API answers some failures with a 200 and a `{code, message, details}` body rather
        // than an error status. A genuine Profile always carries the `user` key — even when its
        // value is null for a trooper with no forum account linked — so its absence, not its
        // value, is what marks this as an error envelope.
        if (! array_key_exists('user', $payload)) {
            throw CavRequestException::malformedProfile('the response carried no `user` field, so it is likely an error envelope');
        }

        $rank = is_array($payload['rank'] ?? null) ? $payload['rank'] : [];
        $primary = is_array($payload['primary'] ?? null) ? $payload['primary'] : [];
        $user = is_array($payload['user']) ? $payload['user'] : [];
        $forumUserId = self::integer($user['userId'] ?? null);

        return new self(
            cavId: $cavId,
            fetchedAt: $fetchedAt,
            rankShort: self::label($rank['rankShort'] ?? null),
            rankFull: self::label($rank['rankFull'] ?? null),
            username: self::label($user['username'] ?? null),
            // A non-positive id names no forum account; treat it like a missing one.
            forumUserId: $forumUserId !== null && $forumUserId > 0 ? $forumUserId : null,
            mos: self::label($payload['mos'] ?? null),
            billet: self::label($primary['positionTitle'] ?? null),
            positionId: self::integer($primary['positionId'] ?? null),
            tis: self::date($payload['joinDate'] ?? null),
            tig: self::date($payload['promotionDate'] ?? null),
            // An unrecognised roster type — including the API's explicit `*_UNSPECIFIED`
            // member, and any roster added later — carries no more than null does.
            status: RosterType::tryFrom((string) self::text($payload['roster'] ?? null)),
            rankImageUrl: self::rankImage($rank['rankImageUrl'] ?? null),
            secondaryBillets: self::secondaryTitles($payload['secondaries'] ?? null),
            discordId: self::discordId($payload['discordId'] ?? null),
        );
    }

    /**
     * The secondary billets' titles, in Cav's order: each `positionTitle` trimmed, an unreadable entry, a blank title
     * and a repeat left out, at most 20, each cut to the `billet` column's 255 characters.
     *
     * @return list<string>
     */
    private static function secondaryTitles(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [];
        }

        $titles = [];
        foreach ($value as $position) {
            $title = is_array($position) ? self::label($position['positionTitle'] ?? null) : null;
            if ($title !== null && ! in_array($title = mb_substr($title, 0, 255), $titles, true)) {
                $titles[] = $title;
            }
        }

        return array_slice($titles, 0, 20);
    }

    /**
     * The rank insignia URL, kept only when it is https on 7cav.us with a plain path (letters, digits and `/._~%-`):
     * it is written into an [IMG] tag, so no other host, query, bracket or space gets through.
     */
    private static function rankImage(mixed $value): ?string
    {
        $text = self::text($value);

        return $text !== null && preg_match(self::RANK_IMAGE, $text) === 1 ? $text : null;
    }

    /**
     * The API sends an unset string as `''`; carry that through as null so callers do not have
     * to distinguish "absent" from "empty".
     */
    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * A name or title, trimmed, as the position groups' titles are ({@see CavPosition}): a stray space on the roster
     * must not make a billet title differ from the one the import recorded, which would send an approved Admin billet
     * back to pending on every sync. Text that is only spaces is missing. Ids, dates and the rank image stay strict
     * ({@see text()}): a padded value there is malformed, not a name.
     */
    private static function label(mixed $value): ?string
    {
        return self::text(is_string($value) ? trim($value) : $value);
    }

    /**
     * The Discord id when it is 17 to 20 digits, trimmed; else null ({@see DISCORD_ID}). A bare int is read too, like
     * {@see integer()}, so a JSON-encoding drift does not clear every trooper's id; a 20-digit one past PHP_INT_MAX
     * would arrive as a float and is refused rather than rounded.
     */
    private static function discordId(mixed $value): ?string
    {
        $text = match (true) {
            is_string($value) => trim($value),
            is_int($value) => (string) $value,
            default => null,
        };

        return $text !== null && preg_match(self::DISCORD_ID, $text) === 1 ? $text : null;
    }

    /**
     * `positionId`/`userId` arrive as numeric strings; accepts a bare int too in case that ever
     * changes, since a JSON-encoding drift there must not silently stop every trooper from
     * resolving a section (2.5) or a forum identity (2.10). A drift to anything but digits
     * costs this trooper that one field, not their whole record.
     */
    private static function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        $text = self::text($value);

        // Digits only, as `MilpacId::parse` reads an id: `is_numeric` would let "1e3" through as 1000 and "77.3" as 77.
        return $text !== null && ctype_digit($text) && strlen($text) <= 18 ? (int) $text : null;
    }

    /**
     * Lenient by design: a drift in the date format must cost this trooper their tis/tig, not
     * their whole roster record.
     */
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
