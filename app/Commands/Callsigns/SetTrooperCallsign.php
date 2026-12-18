<?php

namespace App\Commands\Callsigns;

use App\Authorization\ScopeResolver;
use App\Models\TrooperCallsign;
use App\Models\User;
use App\Repositories\CallsignRepository;
use App\Repositories\TrooperRepository;
use App\Rollcall\TrooperCallsigns;
use App\Support\Audit\AuditEnvelope;

/**
 * Set a trooper's aviator callsign in the AO of their primary unit (17DEC26), with the story of where it comes from or
 * the "Unknown" tick; an empty callsign clears it and its story. A callsign asks for wings earned in the AO's game,
 * unless `$wingsOverride` says the AO's HQ gives it without them. Only the AO's staff may: whoever commands the unit that
 * sets the AO's game ({@see ScopeResolver::commandsUnit()}), so its HQ and anyone above it, and Admins. They are also the
 * only ones who read the story. Audited as `callsign.set` (AD-16) without the story's words; a save that changes
 * nothing is not logged. The callsigns the trooper holds in other AOs are left as they are.
 */
class SetTrooperCallsign
{
    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly TrooperRepository $troopers,
        private readonly TrooperCallsigns $trooperCallsigns,
        private readonly CallsignRepository $callsigns,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws CallsignForbiddenException when the actor is not the AO's staff (or the trooper does not exist).
     * @throws InvalidCallsignException when the trooper has no AO, a text is too long, a callsign has no story, or the
     *                                  trooper holds no wings and the override is not ticked.
     */
    public function handle(User $actor, int $trooperId, ?string $callsign, ?string $story, bool $storyUnknown, bool $wingsOverride = false): ?TrooperCallsign
    {
        $trooper = $this->troopers->find($trooperId);
        $ao = $trooper === null ? null : $this->trooperCallsigns->aoOf($trooper);

        if ($trooper === null || ($ao !== null && ! $this->scope->commandsUnit($actor, $ao['unit']))) {
            throw CallsignForbiddenException::make();
        }

        if ($ao === null) {
            if (! $this->scope->isAdmin($actor)) {
                throw CallsignForbiddenException::make();
            }

            throw InvalidCallsignException::noAo();
        }

        $callsign = self::clean($callsign);
        $story = $callsign === null || $storyUnknown ? null : self::cleanStory($story);
        $storyUnknown = $callsign !== null && $storyUnknown;

        if ($callsign !== null && mb_strlen($callsign) > TrooperCallsign::MAX_CALLSIGN) {
            throw InvalidCallsignException::callsignTooLong();
        }

        if ($story !== null && mb_strlen($story) > TrooperCallsign::MAX_STORY) {
            throw InvalidCallsignException::storyTooLong();
        }

        if ($callsign !== null && $story === null && ! $storyUnknown) {
            throw InvalidCallsignException::storyNeeded();
        }

        // The override is kept only where it is what lets the callsign through.
        $wingsOverride = $callsign !== null && $wingsOverride && ! $this->trooperCallsigns->hasWings($trooper, $ao['game']);

        if ($callsign !== null && ! $wingsOverride && ! $this->trooperCallsigns->hasWings($trooper, $ao['game'])) {
            throw InvalidCallsignException::noWings($ao['game']->name);
        }

        $gameId = $ao['game']->id;
        $current = $this->callsigns->allFor($trooper->id)[$gameId] ?? null;

        if (($current?->callsign ?? null) === $callsign && ($current?->story ?? null) === $story && (bool) $current?->story_unknown === $storyUnknown && (bool) $current?->wings_override === $wingsOverride) {
            return null;
        }

        return $this->audit->record($actor->id, 'callsign.set', null, false, fn () => $this->callsigns->save($trooper->id, $gameId, $callsign, $story, $storyUnknown, $wingsOverride));
    }

    /** A callsign as stored: trimmed, inner runs of spaces made one; empty is none. */
    public static function clean(?string $callsign): ?string
    {
        $callsign = trim((string) preg_replace('/\s+/u', ' ', (string) $callsign));

        return $callsign === '' ? null : $callsign;
    }

    /** A story as stored: trimmed, line breaks kept; empty is none. */
    private static function cleanStory(?string $story): ?string
    {
        $story = trim(str_replace("\r\n", "\n", (string) $story));

        return $story === '' ? null : $story;
    }
}
