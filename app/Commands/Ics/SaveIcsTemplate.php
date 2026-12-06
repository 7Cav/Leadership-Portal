<?php

namespace App\Commands\Ics;

/**
 * A leader saves their unit's ICS message, or removes it with a null `body` so the unit uses the one above it again
 * (B/2-7 feedback). Handled by {@see SaveIcsTemplateHandler}.
 */
final readonly class SaveIcsTemplate
{
    public function __construct(
        public int $unitId,
        public ?string $body,
    ) {}
}
