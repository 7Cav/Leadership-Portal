<?php

namespace App\Commands\DataTransfer;

use App\Models\User;
use App\Repositories\PortalDataTables;
use App\Support\Audit\AuditEnvelope;

/**
 * Writes this portal's data to a transfer file ({@see TransferFile}): the migration list, every travelling table
 * ({@see PortalDataTables}) and every upload under storage/app, then a closing record with the counts the reader checks
 * against. Used for the Admin's download and for the backup an import takes first.
 */
class ExportPortalData
{
    public const FORMAT = 1;

    /** Raw bytes of an upload per record (base64 makes a line about a third bigger). */
    private const FILE_PART = 4194304;

    public function __construct(
        private readonly PortalDataTables $tables,
        private readonly DataTransferStorage $storage,
        private readonly AuditEnvelope $audit,
    ) {}

    /** An Admin's download, recorded before the file is streamed to them. */
    public function recordDownload(User $actor): void
    {
        $this->audit->recordEvent($actor->id, 'data-transfer.exported', $actor);
    }

    /**
     * @param  resource  $out
     * @return array{tables: array<string, int>, files: int, bytes: int}
     */
    public function write($out, #[\SensitiveParameter] string $passphrase): array
    {
        $file = TransferFile::writer($out, $passphrase);
        $file->write([
            't' => 'manifest',
            'format' => self::FORMAT,
            'source' => (string) config('app.url'),
            'exported_at' => now('UTC')->toIso8601String(),
            'migrations' => $this->tables->migrations(),
        ]);

        $counts = [];
        foreach ($this->tables->tables() as $table => $columns) {
            $file->write(['t' => 'table', 'name' => $table, 'columns' => $columns]);
            $counts[$table] = 0;
            foreach ($this->tables->chunks($table, $columns) as $rows) {
                $file->write(['t' => 'rows', 'name' => $table, 'rows' => $rows]);
                $counts[$table] += count($rows);
            }
        }

        $files = 0;
        $bytes = 0;
        foreach ($this->storage->uploads() as $relative) {
            $in = fopen($this->storage->uploadPath($relative), 'rb');
            $part = 0;
            do {
                $data = (string) fread($in, self::FILE_PART);
                if ($data === '' && $part > 0) {
                    break;
                }
                $file->write(['t' => 'file', 'path' => $relative, 'part' => $part++, 'data' => base64_encode($data)]);
                $bytes += strlen($data);
            } while (! feof($in));
            fclose($in);
            $files++;
        }

        $file->write(['t' => 'end', 'tables' => $counts, 'files' => $files, 'bytes' => $bytes]);
        $file->close();

        return ['tables' => $counts, 'files' => $files, 'bytes' => $bytes];
    }
}
