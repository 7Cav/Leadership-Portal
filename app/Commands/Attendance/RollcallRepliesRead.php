<?php

namespace App\Commands\Attendance;

/**
 * What one run of {@see ReadRollcallRepliesHandler} did: the weeks whose thread it read, the signatures it set from a
 * reply and took back, the replies whose answer it did not recognise, the weeks it could not read, and the new
 * "can't attend" and make-up replies its leaders are told about once the run is done ({@see RollcallReplyAlerts}).
 */
final readonly class RollcallRepliesRead
{
    /**
     * @param  list<RollcallReplyAlert>  $alerts
     */
    public function __construct(
        public int $weeks = 0,
        public int $signed = 0,
        public int $cleared = 0,
        public int $unrecognised = 0,
        public int $weeksFailed = 0,
        public array $alerts = [],
    ) {}

    public function plus(self $other): self
    {
        return new self(
            $this->weeks + $other->weeks,
            $this->signed + $other->signed,
            $this->cleared + $other->cleared,
            $this->unrecognised + $other->unrecognised,
            $this->weeksFailed + $other->weeksFailed,
            [...$this->alerts, ...$other->alerts],
        );
    }

    /** Whether the read set or took back any signature. */
    public function changed(): bool
    {
        return $this->signed > 0 || $this->cleared > 0;
    }

    public function withWeeksFailed(int $weeksFailed): self
    {
        return new self($this->weeks, $this->signed, $this->cleared, $this->unrecognised, $weeksFailed, $this->alerts);
    }

    public function summary(): string
    {
        return sprintf(
            'Read %d roll call %s: %d %s set, %d taken back, %d %s with no answer recognised%s.',
            $this->weeks,
            $this->weeks === 1 ? 'thread' : 'threads',
            $this->signed,
            $this->signed === 1 ? 'signature' : 'signatures',
            $this->cleared,
            $this->unrecognised,
            $this->unrecognised === 1 ? 'reply' : 'replies',
            $this->weeksFailed === 0 ? '' : ", {$this->weeksFailed} could not be read",
        );
    }
}
