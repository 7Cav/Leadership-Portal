<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every press of "Did this answer your question?" on a guide or tutorial step: who pressed, Yes or No, and when.
     * `guide` is the guide's id, `{section}/{slug}`. A log: a second press by the same person is a new row, and only
     * their latest one counts in the share an Admin sees.
     */
    public function up(): void
    {
        Schema::create('guide_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('guide', 160);
            $table->boolean('helpful');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['guide', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_feedback');
    }
};
