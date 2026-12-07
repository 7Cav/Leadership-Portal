<?php

namespace App\Commands\Units;

use App\Authorization\ScopeResolver;
use App\Models\UnitPatch;
use App\Models\User;
use App\Repositories\UnitPatchFiles;
use App\Repositories\UnitPatchRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * Removes a unit's own patch (#757), so it shows the nearest one above it again. Who may: as for saving one
 * ({@see SaveUnitPatchHandler}). Removing a patch the unit does not have changes nothing and logs nothing. The file
 * is deleted once the row is.
 */
class RemoveUnitPatchHandler
{
    public const ACTION = 'unit.patch_removed';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly UnitPatchRepository $patches,
        private readonly UnitPatchFiles $files,
        private readonly AuditEnvelope $audit,
    ) {}

    public function handle(User $actor, int $unitId): ?UnitPatch
    {
        $unit = $this->units->find($unitId);
        if ($unit === null || ! $this->scope->commandsUnit($actor, $unit)) {
            throw new PatchForbiddenException($unitId);
        }

        if ($this->patches->find($unit->id) === null) {
            return null;
        }

        $removed = $this->audit->record(
            actorId: $actor->id,
            action: self::ACTION,
            reason: null,
            reasonRequired: false,
            mutation: fn () => $this->patches->remove($unit->id) ?? throw new \RuntimeException('The patch is already gone.'),
        );

        $this->files->delete($removed->path);

        return $removed;
    }
}
