<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Commands\DataTransfer\DataTransferException;
use App\Commands\DataTransfer\DataTransferStorage;
use App\Commands\DataTransfer\DataTransferSwitch;
use App\Commands\DataTransfer\ExportPortalData;
use App\Commands\DataTransfer\ImportPortalData;
use App\Commands\DataTransfer\RunPortalImport;
use App\Commands\DataTransfer\TransferFile;
use App\Http\Controllers\Controller;
use App\Jobs\ImportPortalDataJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Settings > Data transfer: temporary tools for moving one portal's data into another (a test portal into the live
 * one). Admin only. The page always shows the switch ("Data transfer options enabled"); export, upload, check, import
 * and restore answer 404 while it is off. Export streams an encrypted file; import uploads one in chunks, checks it,
 * then queues the swap ({@see ImportPortalDataJob}) and the page polls its status.
 */
class DataTransferController extends Controller
{
    /** Bytes per upload request, well under the proxy's and PHP's body limits. */
    public const CHUNK = 8388608;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly PageAccess $pages,
        private readonly DataTransferSwitch $switch,
        private readonly DataTransferStorage $storage,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureOffered();
        $this->pages->adminSetting($request->user(), 'Only an Admin may move portal data.')->orAbort();
        $on = $this->switch->isOn();

        return Inertia::render('Settings/DataTransfer', [
            'enabled' => $on,
            'host' => $request->getHost(),
            'chunkBytes' => self::CHUNK,
            'minPassphrase' => TransferFile::MIN_PASSPHRASE,
            'upload' => $on ? $this->storage->upload() : null,
            'backups' => $on ? $this->storage->backups() : [],
            'status' => $this->storage->status(),
            'check' => $request->session()->get('data_transfer_check'),
            'error' => $request->session()->get('data_transfer_error'),
            // The export is a plain form post (the browser saves the streamed file), which carries the token itself.
            'csrfToken' => $on ? csrf_token() : '',
        ]);
    }

    public function toggle(Request $request): RedirectResponse
    {
        $this->ensureAdmin($request);
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $this->switch->set($request->user(), (bool) $data['on']);

        return to_route('settings.data-transfer');
    }

    public function export(Request $request, ExportPortalData $export): StreamedResponse|RedirectResponse
    {
        $this->ensureOn($request);
        $passphrase = (string) $request->input('passphrase', '');
        try {
            TransferFile::assertPassphrase($passphrase);
        } catch (DataTransferException $e) {
            return to_route('settings.data-transfer')->with('data_transfer_error', $e->getMessage());
        }

        $export->recordDownload($request->user());
        $name = 'portal-data-'.$request->getHost().'-'.now('UTC')->format('Ymd\THis\Z').'.lpdt';

        return response()->streamDownload(function () use ($export, $passphrase) {
            @set_time_limit(0);
            $out = fopen('php://output', 'wb');
            $export->write($out, $passphrase);
            fclose($out);
        }, $name, ['Content-Type' => 'application/octet-stream', 'X-Accel-Buffering' => 'no', 'Cache-Control' => 'no-store']);
    }

    public function upload(Request $request): JsonResponse
    {
        $this->ensureOn($request);
        $data = $request->validate([
            'chunk' => ['required', 'file', 'max:'.((int) ceil(self::CHUNK / 1024) + 1)],
            'index' => ['required', 'integer', 'min:0'],
            'total' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);
        $bytes = $this->storage->appendUpload($data['chunk']->getRealPath(), (int) $data['index'] === 0);

        return response()->json(['bytes' => $bytes, 'complete' => (int) $data['index'] + 1 === (int) $data['total']]);
    }

    public function check(Request $request, ImportPortalData $import): RedirectResponse
    {
        $this->ensureOn($request);
        $data = $request->validate(['passphrase' => ['required', 'string']]);
        @set_time_limit(0);

        try {
            $summary = $import->check(DataTransferStorage::UPLOAD, $data['passphrase']);
        } catch (DataTransferException $e) {
            return to_route('settings.data-transfer')->with('data_transfer_error', $e->getMessage());
        }

        return to_route('settings.data-transfer')->with('data_transfer_check', $summary);
    }

    public function import(Request $request, RunPortalImport $runner): RedirectResponse
    {
        return $this->queue($request, $runner, DataTransferStorage::UPLOAD, 'Import');
    }

    public function restore(Request $request, RunPortalImport $runner): RedirectResponse
    {
        $this->ensureOn($request);
        $path = $this->storage->backup((string) $request->input('backup'));
        abort_if($path === null, 404);

        return $this->queue($request, $runner, $path, 'Restore of '.basename($path));
    }

    public function status(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        return response()->json($this->storage->status());
    }

    private function queue(Request $request, RunPortalImport $runner, string $path, string $label): RedirectResponse
    {
        $this->ensureOn($request);
        $data = $request->validate([
            'passphrase' => ['required', 'string'],
            'confirm' => ['required', 'string'],
            'leave_out_demo' => ['boolean'],
        ]);

        try {
            TransferFile::assertPassphrase($data['passphrase']);
            if (trim($data['confirm']) !== $request->getHost()) {
                throw DataTransferException::confirmation($request->getHost());
            }
            if ($runner->busy()) {
                throw DataTransferException::busy();
            }
            if (! $this->storage->disk()->exists($path)) {
                throw DataTransferException::noUpload();
            }
        } catch (DataTransferException $e) {
            return to_route('settings.data-transfer')->with('data_transfer_error', $e->getMessage());
        }

        $this->storage->setStatus(['state' => 'queued', 'label' => $label, 'step' => 'Waiting for the queue', 'started_at' => now()->toIso8601String()]);
        ImportPortalDataJob::dispatch($path, $data['passphrase'], (int) $request->user()->forum_user_id, (bool) ($data['leave_out_demo'] ?? true), $label);

        return to_route('settings.data-transfer');
    }

    /** The whole page is there only while the host's DATA_TRANSFER setting is on. */
    private function ensureOffered(): void
    {
        abort_unless($this->switch->offered(), 404);
    }

    private function ensureAdmin(Request $request): void
    {
        $this->ensureOffered();
        abort_unless($this->scope->isAdmin($request->user()), 403, 'Only an Admin may move portal data.');
    }

    private function ensureOn(Request $request): void
    {
        $this->ensureAdmin($request);
        abort_unless($this->switch->isOn(), 404);
    }
}
