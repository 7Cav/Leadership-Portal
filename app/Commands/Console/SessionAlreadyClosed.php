<?php

namespace App\Commands\Console;

use RuntimeException;

/** Thrown inside a close's or a line's audit transaction when the session closed first, so the entry rolls back. */
final class SessionAlreadyClosed extends RuntimeException {}
