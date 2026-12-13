<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Data transfer is gone (it moved the test portal's data into the live one, 13DEC26). Its folder on the private disk
 * still holds the last uploaded export and the encrypted backups it took before each import: remove them with it.
 * Nothing in the database belonged to it, so there is nothing to put back on a rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Storage::disk('local')->deleteDirectory('data-transfer');
    }

    public function down(): void {}
};
