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
 * at Enter and its tab. The bridge waits for this before the shell gets the Enter, and closes the session when it
 * fails, so a line that is not here never ran. What the line printed is never sent here.
 */
class RecordConsoleLine
{
    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly AuditEnvelope $audit,
        private readonly ConsoleAccess $access,
    ) {}

    /** @throws ConsoleRefused when the session is closed or its user lost access: the line must not run */
    public function handle(ConsoleSession $session, string $line): ConsoleCommand
    {
        if (! $session->isOpen() || ! $this->access->holds($session->user)) {
            throw new ConsoleRefused(ConsoleRefused::CLOSED, 'The console session is no longer open.');
        }

        return $this->audit->record(
            actorId: $session->user_id,
            action: 'console.command',
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->sessions->addCommand($session, $line, CarbonImmutable::now()),
            notes: ["Tab {$session->tab}", $line === '' ? '(an empty line)' : $line],
        );
    }
}
