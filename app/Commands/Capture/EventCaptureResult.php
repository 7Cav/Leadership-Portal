<?php

namespace App\Commands\Capture;

/**
 * What one event capture did (#891): whether every server answered, how many linked troopers were seen, how many got
 * an automatic make-up from it, and the reasons a server could not be read.
 */
final readonly class EventCaptureResult
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public bool $captured,
        public int $seen = 0,
        public int $madeUp = 0,
        public array $reasons = [],
    ) {}
}
