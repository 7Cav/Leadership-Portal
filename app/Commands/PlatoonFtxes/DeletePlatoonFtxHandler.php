<?php

namespace App\Commands\PlatoonFtxes;

use App\Authorization\ScopeResolver;
use App\Models\User;
use App\Repositories\PlatoonFtxRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * Takes a platoon FTX off the portal (13DEC26), audited: every practice it stood in for goes back to its slot's hour.
 * Refused for an actor who may not write the platoon's FTXs, an FTX already read from the game servers (its make-ups
 * rest on it), and one whose replaced practices can no longer change (report sent, practice read).
 */
class DeletePlatoonFtxHandler
{
    public const DELETED = 'platoon_ftx.deleted';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly PlatoonFtxRules $rules,
        private readonly PlatoonFtxRepository $ftxes,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * @throws PlatoonFtxForbiddenException
     * @throws InvalidPlatoonFtxException
     */
    public function handle(User $actor, int $platoonId, int $ftxId): void
    {
        $platoon = $this->scope->resolve($actor)->contains($platoonId) ? $this->units->find($platoonId) : null;

        if ($platoon === null || ! $this->rules->mayWrite($actor, $platoon)) {
            throw PlatoonFtxForbiddenException::write();
        }

        $ftx = $this->ftxes->find($ftxId);

        if ($ftx === null || $ftx->platoon_id !== $platoon->id) {
            throw InvalidPlatoonFtxException::gone();
        }

        if ($this->ftxes->wasRead($ftx)) {
            throw InvalidPlatoonFtxException::alreadyRead();
        }

        foreach ($ftx->replacedPractices as $practice) {
            $section = $this->units->find($practice->section_id);

            if ($section !== null && ($why = $this->rules->sectionRefusal($section, $practice->week_start, $practice, $ftx)) !== null) {
                throw new InvalidPlatoonFtxException($why);
            }
        }

        $this->audit->record($actor->id, self::DELETED, null, false, function () use ($ftx) {
            $this->ftxes->delete($ftx);

            return $ftx;
        });
    }
}
