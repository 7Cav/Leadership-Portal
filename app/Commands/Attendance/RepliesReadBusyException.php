<?php

namespace App\Commands\Attendance;

use RuntimeException;

/** Another read of the roll call replies (the hourly one, or another leader's) is running: try again in a moment. */
class RepliesReadBusyException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The replies are being read right now. Try again in a minute.');
    }
}
