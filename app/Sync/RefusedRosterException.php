<?php

namespace App\Sync;

use RuntimeException;

/**
 * Cav's roster answer was refused before anything was written, because believing it would depart troopers who most
 * likely never left (AD-4: a sync never wipes the cache on the strength of a bad response). Its message says why in
 * plain words, so the sync settings page shows it as the run's problem instead of an internal error.
 */
abstract class RefusedRosterException extends RuntimeException {}
