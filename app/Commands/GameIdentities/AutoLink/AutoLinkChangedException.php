<?php

namespace App\Commands\GameIdentities\AutoLink;

use RuntimeException;

/**
 * Thrown inside {@see UndoAutoLinkHandler}'s audited transaction when the trooper's identity on the game is no longer
 * the automatic link that was to be undone, so the transaction rolls back with no log entry. Never leaves the handler.
 */
final class AutoLinkChangedException extends RuntimeException {}
