<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The roadmap board. Portal-owned (AD-22), written only by the audited `app/Commands/Roadmap` Commands through
     * `RoadmapRepository`.
     *
     * - `roadmap_epics`: a larger piece of work that groups topics, with the month it starts (`YYYY-MM`) when known.
     * - `roadmap_items`: one topic (a card). `month` (`YYYY-MM`) is the month column it is scheduled in, or null while it
     *   waits in Topics; `position` its order in that column, from 0, renumbered by every move. `status` is a
     *   `RoadmapStatus`. `epic_id` the epic it belongs to, and `issue_number` the GitHub issue it tracks, when there is one.
     */
    public function up(): void
    {
        Schema::create('roadmap_epics', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('details')->nullable();
            $table->string('starts_month', 7)->nullable();
            $table->unsignedInteger('issue_number')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('roadmap_items', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('details')->nullable();
            $table->string('month', 7)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('status', 20);
            $table->foreignId('epic_id')->nullable()->constrained('roadmap_epics')->nullOnDelete();
            $table->unsignedInteger('issue_number')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['month', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roadmap_items');
        Schema::dropIfExists('roadmap_epics');
    }
};
