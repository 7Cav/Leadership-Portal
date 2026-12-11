<?php

namespace App\Commands\Console;

use App\Models\ConsoleSession;
use App\Models\ConsoleSessionEnd;
use App\Repositories\ConsoleSessionRepository;
use App\Support\Audit\AuditEnvelope;
use Carbon\CarbonImmutable;

/**
 * Close a console tab (#834): `console.session_closed` in the audit log with how it ended, how long it lasted and how
 * many lines it took. Only once: whichever ending comes first is the one recorded, and the rest change nothing.
 */
class CloseConsoleSession
{
    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly AuditEnvelope $audit,
    ) {}

    /** @return bool whether this call closed it */
    public function handle(ConsoleSession $session, ConsoleSessionEnd $ended): bool
    {
        if (! $session->isOpen()) {
            return false;
        }

        $now = CarbonImmutable::now();

        try {
            $this->audit->record(
                actorId: $session->user_id,
                action: 'console.session_closed',
                reason: null,
                reasonRequired: false,
                mutation: fn () => $this->sessions->close($session, $ended, $now) ? $session : throw new SessionAlreadyClosed,
                notes: [
                    $ended->label(),
                    'Lasted '.self::lasted($session->created_at, $now),
                    $session->lines === 1 ? '1 line entered' : "{$session->lines} lines entered",
                ],
            );
        } catch (SessionAlreadyClosed) {
            // Something else closed it a moment before, and wrote its own entry; this one rolled back.
            return false;
        }

        return true;
    }

    /** "12 min", "1 h 4 min", "under a minute". */
    public static function lasted(\DateTimeInterface $from, \DateTimeInterface $to): string
    {
        $minutes = intdiv(max(0, $to->getTimestamp() - $from->getTimestamp()), 60);

        return match (true) {
            $minutes < 1 => 'under a minute',
            $minutes < 60 => "{$minutes} min",
            default => intdiv($minutes, 60).' h'.($minutes % 60 > 0 ? ' '.($minutes % 60).' min' : ''),
        };
    }
}
