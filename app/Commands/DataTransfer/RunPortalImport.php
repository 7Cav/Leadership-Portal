<?php

namespace App\Commands\DataTransfer;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One import as the queue runs it ({@see ImportPortalData::apply()}), keeping the status file the page polls up to
 * date: running with the current step, then done with the summary, or failed with the reason. A failure before the swap
 * changes nothing; one during the swap rolls the database back; one after it leaves the backup to restore from.
 */
class RunPortalImport
{
    public function __construct(
        private readonly ImportPortalData $import,
        private readonly DataTransferStorage $storage,
    ) {}

    public function run(string $path, #[\SensitiveParameter] string $passphrase, int $importerForumId, bool $leaveOutDemo, string $label): void
    {
        $started = now()->toIso8601String();
        $status = fn (array $fields) => $this->storage->setStatus(['label' => $label, 'started_at' => $started] + $fields);

        try {
            $summary = $this->import->apply($path, $passphrase, $importerForumId, $leaveOutDemo,
                fn (string $step) => $status(['state' => 'running', 'step' => $step]));
            if ($path === DataTransferStorage::UPLOAD) {
                $this->storage->forgetUpload();
            }
            $status(['state' => 'done', 'summary' => $summary, 'finished_at' => now()->toIso8601String()]);
        } catch (DataTransferException $e) {
            $status(['state' => 'failed', 'message' => $e->getMessage(), 'finished_at' => now()->toIso8601String()]);
        } catch (Throwable $e) {
            Log::error('Data transfer import failed.', ['exception' => $e]);
            $backup = collect($this->storage->backups())->first()['name'] ?? null;
            $status(['state' => 'failed', 'message' => 'The import stopped with an error: '.$e->getMessage().($backup ? " The backup {$backup} can put this portal back." : ''), 'finished_at' => now()->toIso8601String()]);
        }
    }

    /** Whether an import is running now (a status left running for over an hour is taken as dead). */
    public function busy(): bool
    {
        $status = $this->storage->status();

        return in_array($status['state'] ?? null, ['queued', 'running'], true)
            && now()->subHour()->lessThan($status['updated_at'] ?? '1970-01-01');
    }
}
