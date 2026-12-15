<?php

namespace App\Commands\Ics;

/** Deliver one queued portal ICS PM (Epic 11): the job's payload, the send's id alone. {@see DeliverIcsViaBotHandler}. */
final readonly class DeliverIcsViaBot
{
    public function __construct(public int $sendId) {}
}
