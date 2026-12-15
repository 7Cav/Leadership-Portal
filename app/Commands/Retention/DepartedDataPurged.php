<?php

namespace App\Commands\Retention;

/**
 * What one `portal:purge-departed` run removed, or on a dry run would remove (#1089). `$periods` are the retention
 * periods it ran with, in days, null for a kind that is never removed.
 */
final readonly class DepartedDataPurged
{
    /**
     * @param  array<string, int|null>  $periods  keyed as `config('portal.retention')`
     * @param  list<string>  $invalid  the periods set to something that is not a valid number of days, so never applied
     */
    public function __construct(
        public bool $dryRun,
        public array $periods,
        public int $gameIdentities = 0,
        public int $loas = 0,
        public int $troopers = 0,
        public int $users = 0,
        public array $invalid = [],
    ) {}

    /** Whether no period is set, so the run had nothing it could remove. */
    public function isOff(): bool
    {
        return array_filter($this->periods, fn (?int $days) => $days !== null) === [];
    }

    public function rowsChanged(): int
    {
        return $this->gameIdentities + $this->loas + $this->troopers + $this->users;
    }

    /**
     * One line per kind, as the audit entry and the console show them.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $verb = fn (string $done, string $would) => $this->dryRun ? $would : $done;

        return [
            "Game identities and rejections {$verb('deleted', 'to delete')}: {$this->gameIdentities}",
            "LOAs with forum text {$verb('cleared', 'to clear')}: {$this->loas}",
            "Troopers {$verb('anonymised', 'to anonymise')}: {$this->troopers}",
            "Never-admitted accounts {$verb('deleted', 'to delete')}: {$this->users}",
            'Periods in days: '.implode(', ', array_map(
                fn (string $key, ?int $days) => str_replace('_days', '', $key).' '.($days ?? 'never'),
                array_keys($this->periods),
                $this->periods,
            )),
            ...($this->invalid === [] ? [] : ['Refused, so never applied (not a whole number of days, or below the minimum): '.implode(', ', $this->invalid)]),
        ];
    }
}
