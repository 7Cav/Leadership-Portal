<?php

namespace App\Commands\Console;

use RuntimeException;

/** Thrown inside a close's audit transaction when another close won the race, so its entry rolls back. */
final class SessionAlreadyClosed extends RuntimeException {}
