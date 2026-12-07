<?php

namespace App\Commands\Ics;

use App\Models\ArtifactType;

/**
 * A leader picks which ICS a trooper gets (07DEC26): one of {@see ArtifactType::ics()}, with where a transfer came from
 * when they know it, or null to go back to the kind the portal read. Handled by {@see SetIcsKindHandler}.
 */
final readonly class SetIcsKind
{
    public function __construct(
        public int $sectionId,
        public int $trooperId,
        public ?ArtifactType $type,
        public ?string $fromUnit = null,
    ) {}
}
