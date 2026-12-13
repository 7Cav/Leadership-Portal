<?php

use App\Commands\DataTransfer\DataTransferException;
use App\Commands\DataTransfer\DataTransferStorage;
use App\Commands\DataTransfer\DataTransferSwitch;
use App\Commands\DataTransfer\ExportPortalData;
use App\Commands\DataTransfer\ImportPortalData;
use App\Models\AuditLogEntry;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

// Settings > Data transfer (temporary): an Admin moves one portal's data into another.

const PASS = 'correct horse battery';

beforeEach(function () {
    $this->storageRoot = sys_get_temp_dir().'/dt-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->storageRoot.'/app/private');
    $this->app->useStoragePath($this->storageRoot);
    config()->set('filesystems.disks.local.root', $this->storageRoot.'/app/private');
    Storage::forgetDisk('local');

    $units = app(UnitRepository::class);
    $this->regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $this->regiment->id);
    $this->section = $units->create(UnitType::Section, '1st Squad', '1/1/A/1-7', $this->company->id);
    Trooper::factory()->count(3)->create(['primary_section_id' => $this->section->id]);
    File::ensureDirectoryExists($this->storageRoot.'/app/unit-patches');
    File::put($this->storageRoot.'/app/unit-patches/patch-a.png', 'PNG-BYTES');

    $this->admin = User::factory()->admin()->create();
});

afterEach(fn () => File::deleteDirectory($this->storageRoot));

/** Export this portal to the upload slot, as if the file came from another one. */
function exportToUpload(): void
{
    $storage = app(DataTransferStorage::class);
    File::ensureDirectoryExists(dirname($storage->path(DataTransferStorage::UPLOAD)));
    $out = fopen($storage->path(DataTransferStorage::UPLOAD), 'wb');
    app(ExportPortalData::class)->write($out, PASS);
    fclose($out);
}

it('shows an Admin the switch, off, and nothing else', function () {
    $this->actingAs($this->admin)->get('/settings/data-transfer')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Settings/DataTransfer')
            ->where('enabled', false)
            ->where('upload', null)
            ->where('backups', []));
});

it('keeps the page from everyone but Admins and S6 HQ', function () {
    $this->actingAs(User::factory()->serving()->create())->get('/settings/data-transfer')->assertForbidden();
    $this->actingAs(User::factory()->serving()->create())->post('/settings/data-transfer/switch', ['on' => true])->assertForbidden();
});

it('answers 404 for every option while the switch is off', function () {
    $this->actingAs($this->admin);
    $this->post('/settings/data-transfer/export', ['passphrase' => PASS])->assertNotFound();
    $this->post('/settings/data-transfer/check', ['passphrase' => PASS])->assertNotFound();
    $this->post('/settings/data-transfer/import', ['passphrase' => PASS, 'confirm' => 'localhost'])->assertNotFound();
});

it('turns on and off, each an audit entry', function () {
    $this->actingAs($this->admin)->post('/settings/data-transfer/switch', ['on' => true])->assertRedirect('/settings/data-transfer');
    expect(app(DataTransferSwitch::class)->isOn())->toBeTrue();
    $this->post('/settings/data-transfer/switch', ['on' => false]);

    expect(app(DataTransferSwitch::class)->isOn())->toBeFalse()
        ->and(AuditLogEntry::query()->whereIn('action', ['data-transfer.on', 'data-transfer.off'])->count())->toBe(2);
});

it('streams an encrypted export, refusing a short passphrase', function () {
    Cache::forever(DataTransferSwitch::KEY, now()->toIso8601String());
    $this->actingAs($this->admin);

    $this->post('/settings/data-transfer/export', ['passphrase' => 'short'])
        ->assertRedirect('/settings/data-transfer')->assertSessionHas('data_transfer_error');

    $response = $this->post('/settings/data-transfer/export', ['passphrase' => PASS]);
    $response->assertOk();
    $body = $response->streamedContent();

    expect(substr($body, 0, 5))->toBe('LPDT1')
        ->and($body)->not->toContain('Alpha Company')
        ->and(AuditLogEntry::query()->where('action', 'data-transfer.exported')->count())->toBe(1);
});

it('uploads in chunks', function () {
    Cache::forever(DataTransferSwitch::KEY, now()->toIso8601String());
    $this->actingAs($this->admin);

    foreach (['first-', 'second'] as $index => $part) {
        $this->post('/settings/data-transfer/upload', [
            'chunk' => UploadedFile::fake()->createWithContent('chunk', $part),
            'index' => $index,
            'total' => 2,
        ])->assertOk()->assertJson(['complete' => $index === 1]);
    }

    expect(File::get(app(DataTransferStorage::class)->path(DataTransferStorage::UPLOAD)))->toBe('first-second');
});

it('checks a file without changing anything', function () {
    exportToUpload();
    Cache::forever(DataTransferSwitch::KEY, now()->toIso8601String());

    $this->actingAs($this->admin)->post('/settings/data-transfer/check', ['passphrase' => PASS])
        ->assertRedirect('/settings/data-transfer')
        ->assertSessionHas('data_transfer_check', fn (array $check) => $check['files'] === 1
            && collect($check['highlights'])->firstWhere('table', 'units')['incoming'] === 3
            && collect($check['highlights'])->firstWhere('table', 'troopers')['incoming'] === 3);

    expect(Unit::query()->count())->toBe(3);
});

it('refuses a wrong passphrase, an altered file and a cut one', function () {
    exportToUpload();
    $import = app(ImportPortalData::class);
    $path = app(DataTransferStorage::class)->path(DataTransferStorage::UPLOAD);

    expect(fn () => $import->check(DataTransferStorage::UPLOAD, 'wrong passphrase!!'))->toThrow(DataTransferException::class, 'The passphrase does not open this file.');

    $bytes = File::get($path);
    File::put($path, substr($bytes, 0, -10));
    expect(fn () => $import->check(DataTransferStorage::UPLOAD, PASS))->toThrow(DataTransferException::class);

    $bytes[strlen($bytes) - 20] = chr(ord($bytes[strlen($bytes) - 20]) ^ 1);
    File::put($path, $bytes);
    expect(fn () => $import->check(DataTransferStorage::UPLOAD, PASS))->toThrow(DataTransferException::class);
});

it('refuses an export from a portal on another release', function () {
    exportToUpload();
    DB::table('migrations')->insert(['migration' => '2099_01_01_000000_from_the_future', 'batch' => 99]);

    expect(fn () => app(ImportPortalData::class)->check(DataTransferStorage::UPLOAD, PASS))
        ->toThrow(DataTransferException::class, 'older release');
});

it('takes an export from a portal that still holds the reverted developer console', function () {
    // laui.dev ran the console (#867) before #899 reverted it: its migration rows, tables and column stayed there.
    DB::table('migrations')->insert([
        ['migration' => '2026_12_11_100000_add_console_access_to_users_table', 'batch' => 90],
        ['migration' => '2026_12_11_100100_create_console_sessions_tables', 'batch' => 90],
    ]);
    Schema::table('users', fn (Blueprint $table) => $table->boolean('has_console_access')->default(false));
    Schema::create('console_sessions', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->constrained('users');
    });
    DB::table('users')->update(['has_console_access' => true]);
    DB::table('console_sessions')->insert(['user_id' => $this->admin->id]);
    exportToUpload();
    DB::table('migrations')->where('migration', 'like', '2026_12_11_100%_console%')->delete();
    Schema::drop('console_sessions');
    Schema::table('users', fn (Blueprint $table) => $table->dropColumn('has_console_access'));
    Unit::query()->whereKey($this->section->id)->update(['name' => 'Renamed here']);

    $import = app(ImportPortalData::class);
    expect($import->check(DataTransferStorage::UPLOAD, PASS)['tables'])->toBeGreaterThan(0);

    $import->apply(DataTransferStorage::UPLOAD, PASS, $this->admin->forum_user_id);

    expect(Unit::query()->whereKey($this->section->id)->value('name'))->toBe('1st Squad')
        ->and(User::query()->where('forum_user_id', $this->admin->forum_user_id)->exists())->toBeTrue()
        ->and(Schema::hasTable('console_sessions'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'has_console_access'))->toBeFalse();
});

it('still refuses a newer release when the console leftovers are not all it has', function () {
    DB::table('migrations')->insert([
        ['migration' => '2026_12_11_100000_add_console_access_to_users_table', 'batch' => 90],
        ['migration' => '2099_01_01_000000_from_the_future', 'batch' => 90],
    ]);
    exportToUpload();
    DB::table('migrations')->where('batch', 90)->delete();

    expect(fn () => app(ImportPortalData::class)->check(DataTransferStorage::UPLOAD, PASS))
        ->toThrow(DataTransferException::class, 'newer release than this one (1 database changes');
});

it('replaces the data and uploads, keeps a backup, leaves out demo weeks and signs everyone out', function () {
    $demo = SectionPractice::factory()->create(['section_id' => $this->section->id, 'is_demo' => true]);
    exportToUpload();

    // What this portal holds before the import, all of it replaced.
    Unit::query()->whereKey($this->section->id)->update(['name' => 'Renamed here']);
    app(UnitRepository::class)->create(UnitType::Section, 'Only here', '9/1/A/1-7', $this->company->id);
    File::put($this->storageRoot.'/app/unit-patches/patch-a.png', 'CHANGED');
    File::put($this->storageRoot.'/app/unit-patches/only-here.png', 'X');
    Cache::forever(DataTransferSwitch::KEY, now()->toIso8601String());

    $this->actingAs($this->admin)->post('/settings/data-transfer/import', ['passphrase' => PASS, 'confirm' => 'wrong.host'])
        ->assertSessionHas('data_transfer_error', 'Type localhost to confirm.');

    $this->post('/settings/data-transfer/import', ['passphrase' => PASS, 'confirm' => 'localhost', 'leave_out_demo' => true])
        ->assertRedirect('/settings/data-transfer');

    $storage = app(DataTransferStorage::class);
    expect($storage->status())->toMatchArray(['state' => 'done', 'label' => 'Import'])
        ->and(Unit::query()->pluck('name')->sort()->values()->all())->toBe(['1st Squad', '7th Cavalry Regiment', 'Alpha Company'])
        ->and(Trooper::query()->count())->toBe(3)
        ->and(SectionPractice::query()->whereKey($demo->id)->exists())->toBeFalse()
        ->and(File::get($this->storageRoot.'/app/unit-patches/patch-a.png'))->toBe('PNG-BYTES')
        ->and(File::exists($this->storageRoot.'/app/unit-patches/only-here.png'))->toBeFalse()
        ->and($storage->backups())->toHaveCount(1)
        ->and($storage->upload())->toBeNull()
        ->and(app(DataTransferSwitch::class)->isOn())->toBeFalse()
        ->and(AuditLogEntry::query()->where('action', 'data-transfer.imported')->count())->toBe(1);

    // The backup puts the replaced data back.
    Cache::forever(DataTransferSwitch::KEY, now()->toIso8601String());
    $this->actingAs(User::query()->where('forum_user_id', $this->admin->forum_user_id)->firstOrFail())
        ->post('/settings/data-transfer/restore', ['backup' => $storage->backups()[0]['name'], 'passphrase' => PASS, 'confirm' => 'localhost']);

    expect($storage->status()['state'])->toBe('done')
        ->and(Unit::query()->where('name', 'Only here')->exists())->toBeTrue()
        ->and(File::get($this->storageRoot.'/app/unit-patches/patch-a.png'))->toBe('CHANGED');
});

it('lets S6 HQ turn it on and off, but not export or import', function () {
    $trooper = Trooper::factory()->create(['billet' => 'S6 1IC', 'primary_section_id' => $this->section->id]);
    $s6 = User::factory()->serving()->create(['cav_id' => $trooper->cav_id]);

    $this->actingAs($s6)->get('/settings/data-transfer')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canMove', false)->where('upload', null));
    $this->actingAs($s6)->post('/settings/data-transfer/switch', ['on' => true])->assertRedirect('/settings/data-transfer');

    expect(app(DataTransferSwitch::class)->isOn())->toBeTrue()
        ->and(AuditLogEntry::query()->where('action', 'data-transfer.on')->where('actor_id', $s6->id)->exists())->toBeTrue();

    $this->actingAs($s6)->post('/settings/data-transfer/export', ['passphrase' => PASS])->assertForbidden();
    $this->actingAs($s6)->get('/settings/data-transfer/status')->assertForbidden();
    $this->actingAs($s6)->post('/settings/data-transfer/switch', ['on' => false]);

    expect(app(DataTransferSwitch::class)->isOn())->toBeFalse();
});

it('turns itself off two hours after it is turned on', function () {
    $this->actingAs($this->admin)->post('/settings/data-transfer/switch', ['on' => true]);
    $this->get('/settings/data-transfer')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('enabled', true)->where('canMove', true)->where('until', fn ($until) => $until !== null));

    $this->travel(DataTransferSwitch::HOURS * 60 - 1)->minutes();
    expect(app(DataTransferSwitch::class)->isOn())->toBeTrue();

    $this->travel(2)->minutes();
    expect(app(DataTransferSwitch::class)->isOn())->toBeFalse();
    $this->post('/settings/data-transfer/export', ['passphrase' => PASS])->assertNotFound();
});

it('takes only plain upload paths, and leaves the tutorial folder where it is', function () {
    $storage = app(DataTransferStorage::class);
    File::ensureDirectoryExists($this->storageRoot.'/app/tutorial');
    File::put($this->storageRoot.'/app/tutorial/7.sqlite', 'PRACTICE');

    expect($storage->uploads())->toBe(['unit-patches/patch-a.png']);

    foreach (['../x', 'a/../../x', '/etc/x', 'a//b', './a', 'a/./b', 'private//data-transfer/upload.lpdt', './private/data-transfer/status.json', 'private/data-transfer/x', 'tutorial/7.sqlite', 'a\\..\\b', ''] as $path) {
        expect(fn () => $storage->uploadPath($path))->toThrow(DataTransferException::class);
    }

    expect($storage->uploadPath('unit-patches/patch-a.png'))->toBe($this->storageRoot.'/app/unit-patches/patch-a.png');

    $storage->clearUploads();

    expect(File::exists($this->storageRoot.'/app/tutorial/7.sqlite'))->toBeTrue()
        ->and(File::exists($this->storageRoot.'/app/unit-patches/patch-a.png'))->toBeFalse();
});
