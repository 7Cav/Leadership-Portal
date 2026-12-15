<?php

namespace App\Integration\Cavbot\Data;

/**
 * What cavbot2 said about a list of forum accounts: which have a Discord account linked and which have none. A forum
 * account in neither list was not answered for and stays as the portal last knew it.
 */
final class CavbotLinks
{
    /**
     * @param  list<int>  $linked
     * @param  list<int>  $unlinked
     */
    public function __construct(
        public readonly array $linked,
        public readonly array $unlinked,
    ) {}
}
