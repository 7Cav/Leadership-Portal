<?php

namespace App\Commands\GameIdentities;

use App\Models\GameIdentityText;
use App\Support\Time\WeekLabel;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * An unmatched player cannot be resolved the way the leader asked (Story 7.7): it is not listed
 * for that practice (any more), the chosen trooper does not fit, or the week is too far back. The
 * message is shown to them.
 *
 * `reason` marks the one refusal the leader can answer on the spot: `has_other_identity`, with the
 * identity the trooper holds now in `current` (`platformId`), so the screen asks
 * "replace or cancel" instead of only showing the message (#176). The others have no reason.
 * The ID inside the message is shown with any hidden character written out
 * ({@see GameIdentityText::reveal()}), so a direction override cannot reorder the sentence; the
 * `current` platform ID stays as stored, since the screen sends it back as `replacing`.
 */
class UnmatchedPlayerResolutionException extends RuntimeException
{
    public const HAS_OTHER_IDENTITY = 'has_other_identity';

    /**
     * @param  array{platformId: string}|null  $current
     */
    public function __construct(string $message, public readonly ?string $reason = null, public readonly ?array $current = null)
    {
        parent::__construct($message);
    }

    public static function notListed(): self
    {
        return new self('That player is no longer listed as unmatched for this practice. Reload to see the current list.');
    }

    /** Undo of a dismissal for a player who is not dismissed (any more): nothing to restore (#176). */
    public static function notDismissed(): self
    {
        return new self('That player is not dismissed, so there is nothing to undo. Reload to see the current list.');
    }

    /** Undo of a link whose identity is no longer the one the link wrote: changed or removed since, so it stays. */
    public static function linkChanged(): self
    {
        return new self("That trooper's ID on this game has changed since the link, so it was not undone. Check it on Game identities.");
    }

    /**
     * A guest link to a trooper outside the leader's scope who already holds another ID on the game: only their own
     * leader may change it, so no replace is offered.
     */
    public static function guestHasIdentity(string $name, string $gameLabel): self
    {
        return new self("{$name} already has a {$gameLabel} ID. Only their own leader can change it, on Game identities. Add them as a guest instead.");
    }

    public static function alreadyHasIdentity(string $platformId, string $gameLabel): self
    {
        $shownId = GameIdentityText::reveal($platformId);

        return new self(
            "That trooper is already linked to {$shownId} on {$gameLabel}. Replace it, or cancel to keep it.",
            self::HAS_OTHER_IDENTITY,
            ['platformId' => $platformId],
        );
    }

    /** The ID is a service's own player number read through a fallback, not the player's game ID: never linked. */
    public static function notAGameId(): self
    {
        return new self('This ID is the BattleMetrics player number, read while the game server could not be read, not the player\'s game ID. It cannot be linked. Mark the trooper by hand.');
    }

    /**
     * The trooper holds an ID of a known kind on the game, and the server reported one of another kind (or of none): a
     * replace would swap a working ID for one the capture may never see again, so it is not offered here.
     */
    public static function otherIdKind(string $heldKind, string $gameLabel): self
    {
        return new self("That trooper's {$gameLabel} ID is a {$heldKind}, and the server reported an ID of another kind, so it was not replaced. If they really changed platform, change it on the Game identities page.");
    }

    /** The practice's week is older than `WeekOf::floor()`: linking would pre-mark it. */
    public static function weekBeforeFloor(CarbonInterface $weekStart): self
    {
        return new self('The '.WeekLabel::phrase($weekStart).' is too far back to change.');
    }
}
