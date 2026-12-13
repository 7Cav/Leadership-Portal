<?php

namespace App\Commands\GameIdentities\AutoLink;

/**
 * What one run of the game identity link did (#1002): who it linked, who it saw but left for a leader and why, and the
 * servers it could not read. Each row names the trooper and the game in words, for the console and the Game identities
 * page. `$dryRun` says nothing was written: the links are what a real run would make.
 */
final readonly class AutoLinkResult
{
    /**
     * @param  list<array{trooperId: int, trooper: string, game: string, platformId: string, sessions: int}>  $linked
     * @param  list<array{trooperId: int, trooper: string, game: string, reason: string}>  $doubtful
     * @param  list<string>  $failures
     */
    public function __construct(
        public array $linked,
        public array $doubtful,
        public array $failures,
        public bool $dryRun = false,
    ) {}

    public function summary(): string
    {
        $linked = count($this->linked);
        $summary = sprintf(
            '%s %d %s, left %d for a leader.',
            $this->dryRun ? 'Would link' : 'Linked',
            $linked,
            $linked === 1 ? 'trooper' : 'troopers',
            count($this->doubtful),
        );

        return $this->failures === [] ? $summary : $summary.' Could not read: '.implode('; ', $this->failures).'.';
    }

    /** @return array{linked: list<array<string, mixed>>, doubtful: list<array<string, mixed>>, failures: list<string>, summary: string} */
    public function toArray(): array
    {
        return ['linked' => $this->linked, 'doubtful' => $this->doubtful, 'failures' => $this->failures, 'summary' => $this->summary()];
    }
}
