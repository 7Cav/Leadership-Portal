<?php

namespace App\Commands\Console;

use App\Authorization\ConsoleAccess;
use App\Models\ConsoleCommand;
use App\Models\ConsoleSession;
use App\Repositories\ConsoleSessionRepository;
use App\Support\Audit\AuditEnvelope;
use Carbon\CarbonImmutable;

/**
 * One line entered in a console tab (#834): `console.command` in the audit log, with the line as the screen showed it
 * at Enter, the keys typed for it where they differ, and its tab. The bridge waits for this before the shell gets the
 * key that hands the line over (Enter, Ctrl+J, or Ctrl+D after text), and closes the session when it fails. What the
 * line printed is never sent here.
 */
class RecordConsoleLine
{
    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly AuditEnvelope $audit,
        private readonly ConsoleAccess $access,
    ) {}

    /** @throws ConsoleRefused when the session is closed, past its limit or its user lost access: the line must not run */
    public function handle(ConsoleSession $session, string $line, ?string $keys = null): ConsoleCommand
    {
        $now = CarbonImmutable::now();
        if (! $session->isOpen() || $session->expires_at <= $now || ! $this->access->holds($session->user)) {
            throw new ConsoleRefused(ConsoleRefused::CLOSED, 'The console session is no longer open.');
        }

        try {
            return $this->audit->record(
                actorId: $session->user_id,
                action: 'console.command',
                reason: null,
                reasonRequired: false,
                // A close that landed after the check above: the entry rolls back and the line does not run.
                mutation: fn () => $this->sessions->addCommand($session, $line, $keys, $now) ?? throw new SessionAlreadyClosed,
                notes: ["Tab {$session->tab}", $line === '' ? '(an empty line)' : $line, ...($keys === null ? [] : ["Keys typed: {$keys}"])],
            );
        } catch (SessionAlreadyClosed) {
            throw new ConsoleRefused(ConsoleRefused::CLOSED, 'The console session is no longer open.');
        }
    }
}
