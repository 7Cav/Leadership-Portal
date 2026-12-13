<?php

namespace App\Jobs;

use App\Commands\DataTransfer\RunPortalImport;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Queued wrapper for a data transfer import ({@see RunPortalImport}), off the request path because a whole portal's
 * data takes longer than a proxy waits for a response. Encrypted on the queue: it carries the file's passphrase. Never
 * retried: a second run would import over the first.
 */
class ImportPortalDataJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly string $path,
        #[\SensitiveParameter] public readonly string $passphrase,
        public readonly int $importerForumId,
        public readonly bool $leaveOutDemo,
        public readonly string $label,
    ) {}

    public function handle(RunPortalImport $import): void
    {
        $import->run($this->path, $this->passphrase, $this->importerForumId, $this->leaveOutDemo, $this->label);
    }
}
