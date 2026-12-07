<?php

namespace App\Repositories;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sole access to the patch images on disk (#757), the file half of `unit_patches` as {@see UnitPatchRepository} is
 * the row half. The `unit-patches` disk is private (`storage/app/unit-patches`, outside `public/` and never served by
 * the framework): an image leaves only through the patch route, as PNG bytes with its own headers.
 *
 * Only the portal's own PNG re-encoding is ever written here, never an uploaded or downloaded file. Every name is one
 * this class made up (40 random letters and digits with `.png`), and every path passed back in is re-checked against
 * that shape, so nothing can point anywhere else on the disk.
 */
class UnitPatchFiles
{
    public const DISK = 'unit-patches';

    private const NAME = '/^[A-Za-z0-9]{40}\.png\z/';

    /** Write `$png` under a new name and return the name. */
    public function store(string $png): string
    {
        $path = Str::random(40).'.png';

        if ($this->disk()->put($path, $png) === false) {
            throw new RuntimeException('The patch could not be stored.');
        }

        return $path;
    }

    public function contents(string $path): ?string
    {
        return self::isOurs($path) && $this->disk()->exists($path) ? $this->disk()->get($path) : null;
    }

    public function delete(string $path): void
    {
        if (self::isOurs($path)) {
            $this->disk()->delete($path);
        }
    }

    public static function isOurs(string $path): bool
    {
        return preg_match(self::NAME, $path) === 1;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
