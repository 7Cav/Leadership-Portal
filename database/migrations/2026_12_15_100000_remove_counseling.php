<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Counseling is gone (#1091): the portal no longer holds DCSs and LORs. Drop their table and the signed documents the
 * private `counseling` disk kept in `storage/app/counseling`. This removes them for good: take a database and
 * `data/storage` backup before deploying. Nothing is put back on a rollback, since the records went with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('counseling_records');
        File::deleteDirectory(storage_path('app/counseling'));
    }

    public function down(): void {}
};
