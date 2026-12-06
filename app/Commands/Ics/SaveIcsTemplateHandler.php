<?php

namespace App\Commands\Ics;

use App\Authorization\ScopeResolver;
use App\Models\IcsTemplate;
use App\Models\User;
use App\Repositories\IcsRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\IcsMessage;
use App\Support\Audit\ActingFor;
use App\Support\Audit\AuditEnvelope;

/**
 * Saves or removes a unit's ICS message as one audited action (`ics.template_saved` or `ics.template_removed`, AD-16,
 * no reason), B/2-7 feedback. Who may: anyone whose write scope holds the unit ({@see ScopeResolver::writeScope()}), so
 * a section's staff write their section's and a company's command writes one every section under it uses until a
 * section writes its own. A view-as preview never gets here (the read-only middleware). The message must pass
 * {@see IcsMessage::problem()}. An unchanged message, or removing one the unit never had, writes and logs nothing.
 */
class SaveIcsTemplateHandler
{
    public const SAVED = 'ics.template_saved';

    public const REMOVED = 'ics.template_removed';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly IcsRepository $ics,
        private readonly AuditEnvelope $audit,
        private readonly ActingFor $acting,
    ) {}

    /**
     * @throws IcsForbiddenException when the unit is outside the actor's write scope, or does not exist.
     * @throws InvalidIcsException when the message breaks the rules.
     */
    public function handle(User $actor, SaveIcsTemplate $command): ?IcsTemplate
    {
        $unit = $this->units->find($command->unitId);

        if ($unit === null || ! $this->scope->writeScope($actor)->contains($unit->id)) {
            throw new IcsForbiddenException($command->unitId);
        }

        $current = $this->ics->findTemplate($unit->id);

        if ($command->body === null) {
            if ($current === null) {
                return null;
            }

            return $this->audit->record(
                actorId: $actor->id,
                action: self::REMOVED,
                reason: null,
                reasonRequired: false,
                mutation: fn () => $this->ics->removeTemplate($unit->id),
            );
        }

        // Line endings as the forum keeps them, and no trailing blank lines.
        $body = rtrim(str_replace("\r\n", "\n", $command->body));
        if (($problem = IcsMessage::problem($body)) !== null) {
            throw InvalidIcsException::badMessage($problem);
        }

        if ($current !== null && $current->body === $body) {
            return $current;
        }

        [$by] = $this->acting->attribute($actor->id);

        return $this->audit->record(
            actorId: $actor->id,
            action: self::SAVED,
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->ics->saveTemplate($unit->id, $body, $by),
        );
    }
}
