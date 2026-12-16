<?php

namespace App\Commands\Discord;

use RuntimeException;

/** The leader may not ping this person: the section, or the unit above it for a post ping, is outside their write scope. */
class PingOnDiscordForbiddenException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('You can ping only troopers of units you lead.');
    }
}
