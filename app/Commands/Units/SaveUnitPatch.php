<?php

namespace App\Commands\Units;

use App\Models\UnitPatch;

/**
 * Save a unit's patch (#757) from an untrusted image: an upload on the roster's Admin tab, or one the wiki import
 * read. The bytes are never stored as they are ({@see PatchImage}).
 */
final readonly class SaveUnitPatch
{
    public function __construct(
        public int $unitId,
        #[\SensitiveParameter] public string $bytes,
        public string $source = UnitPatch::SOURCE_UPLOAD,
        public ?string $sourceUrl = null,
    ) {}
}
