<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

// Counseling is gone (#1091). The migration drops `counseling_records` and the signed documents kept on the private
// `counseling` disk (`storage/app/counseling`).

function removeCounselingMigration(): object
{
    return require database_path('migrations/2026_12_15_100000_remove_counseling.php');
}

afterEach(function () {
    File::deleteDirectory(storage_path('app/counseling'));
    File::delete(storage_path('app/private/keep-1091.txt'));
});

it('leaves no counseling table after the migrations have run', function () {
    expect(Schema::hasTable('counseling_records'))->toBeFalse();
});

it('drops the table and deletes the documents folder, and nothing beside it', function () {
    Schema::create('counseling_records', function (Blueprint $table) {
        $table->id();
    });
    File::ensureDirectoryExists(storage_path('app/counseling/demo'));
    File::put(storage_path('app/counseling/00000000-0000-4000-8000-000000000000.pdf'), '%PDF-1.7');
    File::ensureDirectoryExists(storage_path('app/private'));
    File::put(storage_path('app/private/keep-1091.txt'), 'kept');

    removeCounselingMigration()->up();

    expect(Schema::hasTable('counseling_records'))->toBeFalse()
        ->and(File::exists(storage_path('app/counseling')))->toBeFalse()
        ->and(File::get(storage_path('app/private/keep-1091.txt')))->toBe('kept');
});

it('runs on a server that never had either', function () {
    removeCounselingMigration()->up();

    expect(Schema::hasTable('counseling_records'))->toBeFalse()
        ->and(File::exists(storage_path('app/counseling')))->toBeFalse();
});
