<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An Admin's word that a title which counts by name for sign-in (`portal.admin_billet_titles`,
     * `portal.sign_in_billet_titles`) is held by nobody on purpose, with why (18DEC26): Staff grants > Who can sign in then
     * shows the reason instead of the warning. One row per title, keyed in lower case as the title rule matches it. Shown
     * only while nobody holds the title. Portal-owned, written only through `SignInTitleConfirmationRepository` by the
     * audited `ConfirmUnheldTitle` and `UndoUnheldTitle` Commands, which also keep the reason in the audit log.
     */
    public function up(): void
    {
        Schema::create('sign_in_title_confirmations', function (Blueprint $table) {
            $table->id();
            $table->string('title_key')->unique();
            $table->string('title');
            $table->text('reason');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_title_confirmations');
    }
};
