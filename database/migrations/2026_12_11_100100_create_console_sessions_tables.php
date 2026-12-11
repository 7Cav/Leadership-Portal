<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The developer console (#834). A session is one terminal tab: who opened it, why, from where, when their 7cav.us
     * sign-in was confirmed, the single-use token its WebSocket claims, and how it ended. A command is one line entered
     * in it, written in the same transaction as its `console.command` audit entry and never with what it printed.
     * Neither is ever deleted: Console history reads them, and the audit log points at them.
     */
    public function up(): void
    {
        Schema::create('console_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 200);
            // The tab's number on the page it was opened from: 1 for the first, 2 for the next.
            $table->unsignedSmallInteger('tab')->default(1);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('sso_confirmed_at');
            // SHA-256 of the portal session it was opened in, so signing out ends it.
            $table->string('web_session_hash', 64)->nullable()->index();
            // SHA-256 of the single-use token; cleared when claimed.
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('closed_at')->nullable();
            $table->string('ended', 16)->nullable();
            $table->unsignedInteger('lines')->default(0);
            $table->timestamps();

            $table->index(['closed_at', 'user_id']);
            $table->index('created_at');
        });

        Schema::create('console_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('console_session_id')->constrained('console_sessions')->restrictOnDelete();
            $table->text('line');
            // The keys typed for it, where they differ from what the screen showed (an edited or recalled line, or one
            // typed with echo off); control keys in caret form.
            $table->text('keys')->nullable();
            $table->timestamp('entered_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('console_commands');
        Schema::dropIfExists('console_sessions');
    }
};
