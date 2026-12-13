<?php

namespace App\Commands\DataTransfer;

use App\Commands\Demo\PurgeDemoHistory;
use App\Commands\Demo\PurgeDemoHistoryHandler;
use App\Models\User;
use App\Repositories\PortalDataTables;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use App\Support\Audit\AuditEnvelope;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Replaces this portal's data with a transfer file's ({@see ExportPortalData}). {@see check()} reads the whole file and
 * changes nothing: it refuses a wrong passphrase, a cut or altered file and an export from a portal on another release
 * (the two must have run the same migrations), and says what would come over. {@see apply()} checks again, writes a
 * backup of this portal (same passphrase), swaps every travelling table in one transaction, then the uploads, leaves
 * out generated demo history, signs everyone out and empties the cache (which also turns the switch off).
 */
class ImportPortalData
{
    /** What the summary names, in this order. */
    private const HIGHLIGHTS = [
        'users' => 'Users', 'units' => 'Units', 'troopers' => 'Troopers', 'trooper_game_identities' => 'Game identities',
        'unit_guidons' => 'Guidons', 'unit_patches' => 'Unit patches', 'templates' => 'Templates', 'games' => 'Games',
        'game_servers' => 'Game servers', 'section_practice_slots' => 'Practice slots', 'section_practices' => 'Roll calls',
        'attendance' => 'Attendance marks', 'weekly_reports' => 'Weekly reports', 'staff_reports' => 'Staff reports',
        'audit_log' => 'Audit log entries',
    ];

    private const DEMO_TABLES = ['section_practices', 'attendance', 'weekly_reports'];

    /**
     * Left behind on a portal that ran code which was later reverted (the developer console, #867, reverted by #899):
     * the rows in its migrations table, its tables and its columns. No release has them, so they never count as a
     * newer release and never come over.
     */
    private const RETIRED_MIGRATIONS = [
        '2026_12_11_100000_add_console_access_to_users_table',
        '2026_12_11_100100_create_console_sessions_tables',
    ];

    private const RETIRED_TABLES = ['console_sessions', 'console_commands'];

    /** @var array<string, list<string>> */
    private const RETIRED_COLUMNS = ['users' => ['has_console_access']];

    public function __construct(
        private readonly PortalDataTables $tables,
        private readonly DataTransferStorage $storage,
        private readonly ExportPortalData $export,
        private readonly UserRepository $users,
        private readonly UnitRepository $units,
        private readonly PurgeDemoHistoryHandler $purgeDemo,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * Read `$path` (relative to the local disk) through and say what it holds. Changes nothing.
     *
     * @return array<string, mixed>
     *
     * @throws DataTransferException
     */
    public function check(string $path, #[\SensitiveParameter] string $passphrase): array
    {
        TransferFile::assertPassphrase($passphrase);
        $full = $this->storage->path($path);
        if (! is_file($full)) {
            throw DataTransferException::noUpload();
        }

        $here = $this->tables->tables();
        $manifest = null;
        $end = null;
        $columns = [];
        $counts = [];
        $demo = 0;
        $files = [];
        $bytes = 0;

        try {
            foreach (TransferFile::read($full, $passphrase) as $record) {
                if ($end !== null) {
                    throw DataTransferException::malformed('records after the end');
                }
                $type = $record['t'] ?? null;
                if ($manifest === null) {
                    if ($type !== 'manifest' || ($record['format'] ?? null) !== ExportPortalData::FORMAT) {
                        throw DataTransferException::malformed('no manifest');
                    }
                    $manifest = $record;
                    $this->assertSameRelease($record['migrations'] ?? []);

                    continue;
                }

                match ($type) {
                    'table' => $this->checkTable($record, $here, $columns, $counts),
                    'rows' => $this->checkRows($record, $columns, $counts, $demo),
                    'file' => $this->checkFile($record, $files, $bytes),
                    'end' => $end = $record,
                    default => throw DataTransferException::malformed('an unknown record'),
                };
            }
        } catch (\JsonException) {
            throw DataTransferException::altered();
        }

        if ($end === null) {
            throw DataTransferException::cutShort();
        }
        if (($end['tables'] ?? null) != $counts || ($end['files'] ?? null) !== count($files) || ($end['bytes'] ?? null) !== $bytes) {
            throw DataTransferException::malformed('the counts do not add up');
        }

        $current = [];
        foreach (array_keys(self::HIGHLIGHTS) as $table) {
            $current[$table] = isset($here[$table]) ? $this->tables->count($table) : 0;
        }

        return [
            'source' => $manifest['source'] ?? '',
            'exported_at' => $manifest['exported_at'] ?? null,
            'highlights' => array_map(fn (string $table, string $label) => [
                'table' => $table, 'label' => $label, 'incoming' => $counts[$table] ?? 0, 'here' => $current[$table],
            ], array_keys(self::HIGHLIGHTS), self::HIGHLIGHTS),
            'tables' => count($counts),
            'rows' => array_sum($counts),
            'demo_rows' => $demo,
            'files' => count($files),
            'bytes' => $bytes,
        ];
    }

    /**
     * Check, back up, then replace this portal's data with the file's. `$importerForumId` names the Admin who asked:
     * after the swap the users table is the other portal's, so the audit entry and the demo purge go to that person's
     * user there (none: no purge, a system note in the status only).
     *
     * @param  Closure(string): void|null  $step  told what is happening, for the status the page polls
     * @return array<string, mixed> the check's summary plus `backup`
     *
     * @throws DataTransferException|Throwable
     */
    public function apply(string $path, #[\SensitiveParameter] string $passphrase, int $importerForumId, bool $leaveOutDemo = true, ?Closure $step = null): array
    {
        $step ??= fn (string $message) => null;

        $step('Checking the file');
        $summary = $this->check($path, $passphrase);

        $step('Backing up this portal');
        $backup = $this->storage->newBackup();
        $out = fopen($this->storage->path($backup), 'wb');
        try {
            $this->export->write($out, $passphrase);
        } finally {
            fclose($out);
        }

        $step('Replacing the data');
        $hereColumns = $this->tables->tables();
        $here = array_keys($hereColumns);
        $full = $this->storage->path($path);
        $this->tables->replace($here, function (Closure $insert) use ($full, $passphrase, $hereColumns) {
            $columns = [];
            foreach (TransferFile::read($full, $passphrase) as $record) {
                if ($record['t'] === 'table') {
                    $columns[$record['name']] = $record['columns'];
                } elseif ($record['t'] === 'rows') {
                    [$names, $rows] = self::withoutRetiredColumns($columns[$record['name']], $record['rows'], $record['name'], $hereColumns[$record['name']] ?? []);
                    $insert($record['name'], $names, $rows);
                }
            }
        });

        $step('Replacing the uploads');
        $this->storage->clearUploads();
        foreach (TransferFile::read($full, $passphrase) as $record) {
            if ($record['t'] !== 'file') {
                continue;
            }
            $target = $this->storage->uploadPath($record['path']);
            File::ensureDirectoryExists(dirname($target));
            file_put_contents($target, base64_decode($record['data'], true), $record['part'] === 0 ? 0 : FILE_APPEND);
        }

        $importer = $this->users->withForumUserId($importerForumId);
        if ($leaveOutDemo && $summary['demo_rows'] > 0 && $importer !== null) {
            $step('Leaving out generated demo history');
            $this->purgeDemoHistory($importer);
        }

        $step('Signing everyone out');
        $this->tables->clearShortLived();
        Cache::flush();

        if ($importer !== null) {
            $this->audit->recordEvent($importer->id, 'data-transfer.imported', $importer, [
                'From '.$summary['source'].', exported '.$summary['exported_at'],
                'Backup of the data it replaced: '.basename($backup),
            ]);
        }

        return $summary + ['backup' => basename($backup), 'importer_found' => $importer !== null];
    }

    /** @param list<string> $theirs */
    private function assertSameRelease(array $theirs): void
    {
        $ours = $this->tables->migrations();
        $theirs = array_values(array_diff($theirs, array_diff(self::RETIRED_MIGRATIONS, $ours)));
        $missingHere = array_values(array_diff($theirs, $ours));
        $missingThere = array_values(array_diff($ours, $theirs));

        if ($missingHere !== []) {
            throw DataTransferException::newerSource($missingHere);
        }
        if ($missingThere !== []) {
            throw DataTransferException::olderSource($missingThere);
        }
    }

    /**
     * @param  array<string, list<string>>  $here
     * @param  array<string, list<string>>  $columns
     * @param  array<string, int>  $counts
     */
    private function checkTable(array $record, array $here, array &$columns, array &$counts): void
    {
        $name = (string) ($record['name'] ?? '');
        $retired = ! isset($here[$name]) && in_array($name, self::RETIRED_TABLES, true);
        if ((! isset($here[$name]) && ! $retired) || isset($columns[$name])) {
            throw DataTransferException::malformed("table {$name}");
        }
        $theirs = $record['columns'] ?? [];
        if ($retired) {
            // Counted so the end record adds up; the import leaves it out (no such table here).
            $columns[$name] = $theirs;
            $counts[$name] = 0;

            return;
        }
        $kept = array_values(array_diff($theirs, array_diff(self::RETIRED_COLUMNS[$name] ?? [], $here[$name])));
        if (array_diff($kept, $here[$name]) !== [] || array_diff($here[$name], $kept) !== []) {
            throw DataTransferException::malformed("the columns of {$name}");
        }
        $columns[$name] = $theirs;
        $counts[$name] = 0;
    }

    /**
     * @param  array<string, list<string>>  $columns
     * @param  array<string, int>  $counts
     */
    private function checkRows(array $record, array $columns, array &$counts, int &$demo): void
    {
        $name = (string) ($record['name'] ?? '');
        if (! isset($columns[$name]) || ! is_array($record['rows'] ?? null)) {
            throw DataTransferException::malformed("rows of {$name}");
        }
        $width = count($columns[$name]);
        $demoAt = in_array($name, self::DEMO_TABLES, true) ? array_search('is_demo', $columns[$name], true) : false;
        foreach ($record['rows'] as $row) {
            if (! is_array($row) || count($row) !== $width) {
                throw DataTransferException::malformed("a row of {$name}");
            }
            if ($demoAt !== false && (bool) $row[$demoAt]) {
                $demo++;
            }
        }
        $counts[$name] += count($record['rows']);
    }

    /**
     * Drops the retired columns this portal does not have from a table's column names and rows.
     *
     * @param  list<string>  $columns
     * @param  list<list<mixed>>  $rows
     * @param  list<string>  $here  the table's columns on this portal
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private static function withoutRetiredColumns(array $columns, array $rows, string $table, array $here): array
    {
        $drop = array_diff(array_intersect($columns, self::RETIRED_COLUMNS[$table] ?? []), $here);
        if ($drop === []) {
            return [$columns, $rows];
        }
        $keep = array_keys(array_diff($columns, $drop));

        return [
            array_values(array_intersect_key($columns, array_flip($keep))),
            array_map(fn (array $row) => array_values(array_intersect_key($row, array_flip($keep))), $rows),
        ];
    }

    /** @param array<string, true> $files */
    private function checkFile(array $record, array &$files, int &$bytes): void
    {
        $this->storage->uploadPath((string) ($record['path'] ?? ''));
        $data = base64_decode((string) ($record['data'] ?? ''), true);
        if ($data === false || ! is_int($record['part'] ?? null)) {
            throw DataTransferException::malformed('an upload');
        }
        $files[$record['path']] = true;
        $bytes += strlen($data);
    }

    private function purgeDemoHistory(User $importer): void
    {
        foreach ($this->units->tree()->whereNull('parent_id') as $root) {
            try {
                $this->purgeDemo->handle($importer, new PurgeDemoHistory($root->id));
            } catch (Throwable) {
                // Not an Admin there, or the unit is outside their scope: the demo weeks stay, the import still stands.
            }
        }
    }
}
