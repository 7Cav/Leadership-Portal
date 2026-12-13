<?php

namespace App\Commands\GameIdentities\AutoLink;

/**
 * What {@see IdentityMatcher} decided for one game: the sure links, keyed by trooper id, with the ID and in how many of
 * the trooper's recent sessions it was seen; and the troopers seen but left for a leader, keyed by trooper id, each with
 * why, as a sentence. A trooper the sessions never named is in neither.
 *
 * `$unproven` names the doubtful troopers whose only doubt is that these sessions proved too little: the server gave a
 * service number for them, not a game ID, or their ID was seen in too few sessions. Other sessions may still prove them.
 */
final readonly class MatchOutcome
{
    /**
     * @param  array<int, array{platformId: string, sessions: int}>  $links
     * @param  array<int, string>  $doubtful
     * @param  list<int>  $unproven  keys of `$doubtful`
     */
    public function __construct(
        public array $links,
        public array $doubtful,
        public array $unproven = [],
    ) {}
}
