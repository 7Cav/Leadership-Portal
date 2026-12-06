<?php

namespace App\Commands\Units;

use App\Authorization\ScopeResolver;
use App\Models\UnitPatch;
use App\Models\User;
use App\Repositories\UnitPatchFiles;
use App\Repositories\UnitPatchRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\ActingFor;
use App\Support\Audit\AuditEnvelope;
use Throwable;

/**
 * Saves a unit's patch (#757). Who may: whoever commands the unit (its command team, the command above it, and
 * Admins: `ScopeResolver::commandsUnit()`), the same people as for a guidon, for any unit. A view-as preview never
 * writes (the middleware refuses it before this runs).
 *
 * The image is checked and redrawn as the portal's own PNG first ({@see PatchImage}); only that PNG is written, under
 * a new random name, and the row then points at it inside the audited mutation. The earlier file is deleted only once
 * the new row is saved, and the new file is deleted again if saving the row fails, so a row never points at a missing
 * file. Saving the same picture again changes nothing and logs nothing.
 */
class SaveUnitPatchHandler
{
    public const ACTION = 'unit.patch_saved';

    public const IMPORT_ACTION = 'unit.patch_imported';

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly UnitPatchRepository $patches,
        private readonly UnitPatchFiles $files,
        private readonly AuditEnvelope $audit,
        private readonly ActingFor $acting,
    ) {}

    /**
     * @throws PatchForbiddenException when the actor does not command the unit, or it does not exist.
     * @throws InvalidPatchException when the image is not one the portal takes.
     */
    public function handle(User $actor, SaveUnitPatch $command): UnitPatch
    {
        $unit = $this->units->find($command->unitId);
        if ($unit === null || ! $this->scope->commandsUnit($actor, $unit)) {
            throw new PatchForbiddenException($command->unitId);
        }

        $image = PatchImage::normalize($command->bytes);
        $sha256 = hash('sha256', $image['png']);

        $current = $this->patches->find($unit->id);
        if ($current !== null && $current->sha256 === $sha256) {
            return $current;
        }

        $path = $this->files->store($image['png']);
        [$by] = $this->acting->attribute($actor->id);

        try {
            $saved = $this->audit->record(
                actorId: $actor->id,
                action: $command->source === UnitPatch::SOURCE_WIKI ? self::IMPORT_ACTION : self::ACTION,
                reason: null,
                reasonRequired: false,
                mutation: fn () => $this->patches->save($unit->id, $path, $image['width'], $image['height'], $sha256, $command->source, $command->sourceUrl, $by),
            );
        } catch (Throwable $e) {
            $this->files->delete($path);

            throw $e;
        }

        if ($current !== null && $current->path !== $path) {
            $this->files->delete($current->path);
        }

        return $saved;
    }
}
