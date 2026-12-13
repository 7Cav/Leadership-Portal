<?php

namespace App\Commands\DataTransfer;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Where a data transfer keeps its files, on the private `local` disk under `data-transfer/`: the uploaded export, the
 * backups taken before each import and the status of the running import (shared by the web and queue containers
 * through the storage volume). Also the uploads that travel with the data: everything under storage/app except this
 * folder and dotfiles.
 */
class DataTransferStorage
{
    public const DIR = 'data-transfer';

    public const UPLOAD = self::DIR.'/upload.lpdt';

    /**
     * Top folders under the uploads root that never travel and are never cleared: the tutorial's practice copies belong
     * to this portal's own sessions.
     */
    public const NOT_TRAVELLING = ['tutorial'];

    public const STATUS = self::DIR.'/status.json';

    public function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    public function path(string $relative): string
    {
        return $this->disk()->path($relative);
    }

    /** Start a new upload (chunk 0) or add the next chunk to it. */
    public function appendUpload(string $chunkPath, bool $first): int
    {
        File::ensureDirectoryExists(dirname($this->path(self::UPLOAD)));
        $target = fopen($this->path(self::UPLOAD), $first ? 'wb' : 'ab');
        $source = fopen($chunkPath, 'rb');
        stream_copy_to_stream($source, $target);
        fclose($source);
        fclose($target);
        clearstatcache();

        return (int) filesize($this->path(self::UPLOAD));
    }

    /** @return array{bytes: int, at: string}|null */
    public function upload(): ?array
    {
        if (! $this->disk()->exists(self::UPLOAD)) {
            return null;
        }

        return ['bytes' => $this->disk()->size(self::UPLOAD), 'at' => date(DATE_ATOM, $this->disk()->lastModified(self::UPLOAD))];
    }

    public function forgetUpload(): void
    {
        $this->disk()->delete(self::UPLOAD);
    }

    /** A new backup file's relative path. */
    public function newBackup(): string
    {
        File::ensureDirectoryExists($this->path(self::DIR));

        $stamp = self::DIR.'/backup-'.now('UTC')->format('Ymd\THis\Z');
        $path = $stamp.'.lpdt';
        for ($n = 2; $this->disk()->exists($path); $n++) {
            $path = "{$stamp}-{$n}.lpdt"; // never over another backup, the one being restored included
        }

        return $path;
    }

    /** @return list<array{name: string, bytes: int, at: string}> newest first */
    public function backups(): array
    {
        $files = array_filter($this->disk()->files(self::DIR), fn (string $file) => str_starts_with(basename($file), 'backup-'));
        // Newest first; a second backup in the same second carries -2, -3 and so on.
        $key = fn (string $file) => preg_replace_callback('/(Z)(?:-(\d+))?\.lpdt$/', fn ($m) => 'Z-'.str_pad($m[2] ?? '1', 4, '0', STR_PAD_LEFT), basename($file));
        usort($files, fn (string $a, string $b) => strcmp($key($b), $key($a)));

        return array_values(array_map(fn (string $file) => [
            'name' => basename($file),
            'bytes' => $this->disk()->size($file),
            'at' => date(DATE_ATOM, $this->disk()->lastModified($file)),
        ], $files));
    }

    /** A backup's relative path by its name, or null for anything that is not one of ours. */
    public function backup(string $name): ?string
    {
        return preg_match('/^backup-\d{8}T\d{6}Z(-\d+)?\.lpdt$/', $name) === 1 && $this->disk()->exists(self::DIR.'/'.$name) ? self::DIR.'/'.$name : null;
    }

    /** @return array<string, mixed>|null */
    public function status(): ?array
    {
        $raw = $this->disk()->exists(self::STATUS) ? $this->disk()->get(self::STATUS) : null;

        return $raw === null ? null : json_decode($raw, true);
    }

    /** @param array<string, mixed> $status */
    public function setStatus(array $status): void
    {
        $this->disk()->put(self::STATUS, json_encode($status + ['updated_at' => now()->toIso8601String()], JSON_UNESCAPED_SLASHES));
    }

    /** The root every travelling upload is relative to. */
    public function uploadsRoot(): string
    {
        return storage_path('app');
    }

    /** @return list<string> every travelling upload, relative to {@see uploadsRoot()} */
    public function uploads(): array
    {
        $root = $this->uploadsRoot();
        if (! is_dir($root)) {
            return [];
        }
        $ours = $this->path(self::DIR);
        $files = [];
        foreach (File::allFiles($root, false) as $file) {
            $path = $file->getPathname();
            if (str_starts_with($path, $ours.DIRECTORY_SEPARATOR) || str_starts_with($file->getFilename(), '.')) {
                continue;
            }
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
            if (in_array(explode('/', $relative)[0], self::NOT_TRAVELLING, true)) {
                continue;
            }
            $files[] = $relative;
        }
        sort($files);

        return $files;
    }

    /** Remove every travelling upload (the transfer folder and dotfiles stay). */
    public function clearUploads(): void
    {
        foreach ($this->uploads() as $relative) {
            File::delete($this->uploadsRoot().'/'.$relative);
        }
    }

    /** A travelling upload's absolute path, refusing anything that would land outside the root or in our folder. */
    public function uploadPath(string $relative): string
    {
        $relative = str_replace('\\', '/', $relative);
        $segments = explode('/', $relative);
        // Every segment a plain name: no empty one (a leading, trailing or doubled slash), no `.` or `..`, no NUL.
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_contains($segment, "\0")) {
                throw DataTransferException::malformed('an upload path is not allowed');
            }
        }
        if (in_array($segments[0], self::NOT_TRAVELLING, true) || str_starts_with($relative, 'private/'.self::DIR.'/') || $relative === 'private/'.self::DIR) {
            throw DataTransferException::malformed('an upload path is not allowed');
        }

        return $this->uploadsRoot().'/'.$relative;
    }
}
