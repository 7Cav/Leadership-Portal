<?php

namespace App\Models;

/**
 * How a developer console session ended (#834), as Console history and the `console.session_closed` entry name it.
 * The bridge reports the ones it sees (the user, idle, the shell exiting, a dropped connection, and an error: an audit
 * write that failed, a line too long to record, or the portal no longer answering); Laravel decides the rest (the 4-hour limit, revoked access, a sign-out, a token never claimed).
 */
enum ConsoleSessionEnd: string
{
    case ByUser = 'by-user';
    case Idle = 'idle';
    case Limit = 'limit';
    case Revoked = 'revoked';
    case SignedOut = 'signed-out';
    case Exited = 'exited';
    case Dropped = 'dropped';
    case Unclaimed = 'unclaimed';
    case Error = 'error';

    /** The ends the bridge may report; the others are Laravel's to decide. */
    public static function reportable(): array
    {
        return [self::ByUser, self::Idle, self::Exited, self::Dropped, self::Error];
    }

    public function label(): string
    {
        return match ($this) {
            self::ByUser => 'Ended by the user',
            self::Idle => 'Closed after 30 minutes without input',
            self::Limit => 'Closed at the 4-hour limit',
            self::Revoked => 'Closed: console access was revoked',
            self::SignedOut => 'Closed: the user signed out',
            self::Exited => 'The shell exited',
            self::Dropped => 'The connection dropped',
            self::Unclaimed => 'Never connected',
            self::Error => 'Closed: a line could not be recorded or the portal stopped answering',
        };
    }
}
