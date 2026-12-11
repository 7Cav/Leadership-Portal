<?php

use App\Commands\Users\ConsoleAccessRefused;
use App\Commands\Users\SetConsoleAccess;
use App\Models\AuditLogEntry;
use App\Models\User;

// #834 — `php artisan portal:console {username} [--revoke]` (or `--forum-id=`) grants developer console access from the
// host shell, through the audited `SetConsoleAccess` Command (AD-16). Nothing in the portal can grant it.

it('grants console access to an Admin once the match is confirmed, audited', function () {
    $user = User::factory()->serving()->admin()->create(['username' => 'Jarvis.A']);

    $this->artisan('portal:console', ['username' => 'Jarvis.A'])
        ->expectsOutputToContain("Matched Jarvis.A, forum id {$user->forum_user_id}, an Admin.")
        ->expectsConfirmation('Give Jarvis.A developer console access?', 'yes')
        ->expectsOutput('Jarvis.A now has developer console access.')
        ->assertSuccessful();

    $entry = AuditLogEntry::query()->sole();
    expect($user->fresh()->has_console_access)->toBeTrue()
        ->and($entry->action)->toBe('user.console_granted')
        ->and($entry->actor_id)->toBe($user->id)
        ->and($entry->target_type)->toBe('User')
        ->and($entry->target_id)->toBe((string) $user->id)
        ->and($entry->reason)->toBe('Set from the host shell: php artisan portal:console');
});

it('changes nothing when the match is not confirmed', function () {
    $user = User::factory()->serving()->admin()->create(['username' => 'Jarvis.A']);

    $this->artisan('portal:console', ['username' => 'Jarvis.A'])
        ->expectsConfirmation('Give Jarvis.A developer console access?', 'no')
        ->expectsOutputToContain('Nothing changed.')
        ->assertFailed();

    expect($user->fresh()->has_console_access)->toBeFalse()
        ->and(AuditLogEntry::count())->toBe(0);
});

it('grants by forum user id without a prompt, for scripts', function () {
    $user = User::factory()->serving()->admin()->create(['username' => 'Jarvis.A', 'forum_user_id' => 4321]);

    $this->artisan('portal:console', ['--forum-id' => '4321'])
        ->expectsOutput('Jarvis.A now has developer console access.')
        ->assertSuccessful();

    expect($user->fresh()->has_console_access)->toBeTrue();
});

it('refuses to grant console access to someone who is not an Admin', function () {
    $user = User::factory()->serving()->create(['username' => 'Doyle.K', 'forum_user_id' => 77]);

    $this->artisan('portal:console', ['--forum-id' => '77'])
        ->expectsOutputToContain('Doyle.K is not an Admin. Only an Admin can hold console access: run php artisan portal:admin first. Nothing changed.')
        ->assertFailed();

    expect($user->fresh()->has_console_access)->toBeFalse()
        ->and(AuditLogEntry::count())->toBe(0);
});

it('revokes console access, audited', function () {
    $user = User::factory()->serving()->admin()->create(['username' => 'Jarvis.A', 'forum_user_id' => 4321]);
    $user->forceFill(['has_console_access' => true])->save();

    $this->artisan('portal:console', ['--forum-id' => '4321', '--revoke' => true])
        ->expectsOutput('Jarvis.A no longer has developer console access.')
        ->assertSuccessful();

    $entry = AuditLogEntry::query()->sole();
    expect($user->fresh()->has_console_access)->toBeFalse()
        ->and($entry->action)->toBe('user.console_revoked')
        ->and($entry->reason)->toBe('Set from the host shell: php artisan portal:console --revoke');
});

it('writes nothing when the user already holds the requested state', function () {
    $user = User::factory()->serving()->admin()->create(['username' => 'Jarvis.A', 'forum_user_id' => 4321]);
    $user->forceFill(['has_console_access' => true])->save();

    $this->artisan('portal:console', ['--forum-id' => '4321'])
        ->expectsOutput('Jarvis.A already has developer console access; nothing changed.')
        ->assertSuccessful();

    $this->artisan('portal:console', ['--forum-id' => '4321', '--revoke' => true])->assertSuccessful();
    $this->artisan('portal:console', ['--forum-id' => '4321', '--revoke' => true])
        ->expectsOutput('Jarvis.A does not have developer console access; nothing changed.')
        ->assertSuccessful();

    expect(AuditLogEntry::query()->pluck('action')->all())->toBe(['user.console_revoked']);
});

it('refuses an unknown, ambiguous or missing user', function () {
    User::factory()->admin()->create(['username' => 'Twin.A', 'forum_user_id' => 1]);
    User::factory()->admin()->create(['username' => 'Twin.A', 'forum_user_id' => 2]);

    $this->artisan('portal:console')->expectsOutputToContain('Name the user by forum username or by --forum-id')->assertFailed();
    $this->artisan('portal:console', ['username' => 'Nobody.Z'])->expectsOutputToContain("No portal user is named 'Nobody.Z'.")->assertFailed();
    $this->artisan('portal:console', ['username' => 'Twin.A'])->expectsOutputToContain('2 portal users are named')->assertFailed();
    $this->artisan('portal:console', ['--forum-id' => '999'])->expectsOutputToContain("No portal user has forum id '999'.")->assertFailed();

    expect(AuditLogEntry::count())->toBe(0);
});

it('takes console access away when Admin is revoked, audited as its own entry', function () {
    $user = User::factory()->serving()->admin()->create(['username' => 'Jarvis.A', 'forum_user_id' => 4321]);
    $user->forceFill(['has_console_access' => true])->save();

    $this->artisan('portal:admin', ['--forum-id' => '4321', '--revoke' => true])->assertSuccessful();

    $user->refresh();
    expect($user->is_admin)->toBeFalse()
        ->and($user->has_console_access)->toBeFalse()
        ->and(AuditLogEntry::query()->orderBy('id')->pluck('action')->all())->toBe(['user.console_revoked', 'user.admin_revoked'])
        ->and(AuditLogEntry::query()->where('action', 'user.console_revoked')->value('reason'))->toBe('Admin was revoked: only an Admin can hold console access');
});

it('cannot be mass-assigned', function () {
    $user = User::factory()->admin()->create();

    $user->fill(['has_console_access' => true])->save();

    expect($user->fresh()->has_console_access)->toBeFalse();
});

it('refuses console access for a non-Admin in the Command itself, whoever calls it', function () {
    $user = User::factory()->serving()->create();

    expect(fn () => app(SetConsoleAccess::class)->handle($user, $user, true, 'test'))
        ->toThrow(ConsoleAccessRefused::class);

    expect($user->fresh()->has_console_access)->toBeFalse()
        ->and(AuditLogEntry::count())->toBe(0);
});

it('refuses to grant Admin or console access from inside a developer console tab', function () {
    $user = User::factory()->serving()->admin()->create(['username' => 'Jarvis.A']);
    putenv('PORTAL_CONSOLE_SESSION=12');

    try {
        $this->artisan('portal:console', ['--forum-id' => $user->forum_user_id])
            ->expectsOutput('Run this from the host shell, not from the developer console.')
            ->assertFailed();
        $this->artisan('portal:admin', ['--forum-id' => $user->forum_user_id, '--revoke' => true])
            ->expectsOutput('Run this from the host shell, not from the developer console.')
            ->assertFailed();
    } finally {
        putenv('PORTAL_CONSOLE_SESSION');
    }

    expect($user->fresh()->has_console_access)->toBeFalse()
        ->and($user->fresh()->is_admin)->toBeTrue()
        ->and(AuditLogEntry::count())->toBe(0);
});
