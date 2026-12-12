<?php

use App\Jobs\SyncQualificationsJob;
use App\Models\SyncRun;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

// "Read skill badges now" on the Roster sync page: the daily qualification sync, queued at once by an Admin.

it('queues the skill badge read for an Admin, under their id', function () {
    Queue::fake();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post('/settings/qualification-sync')->assertRedirect();

    Queue::assertPushed(SyncQualificationsJob::class, fn (SyncQualificationsJob $job) => $job->triggeredBy === $admin->id);
});

it('is refused to anyone but an Admin', function () {
    Queue::fake();

    $this->actingAs(User::factory()->serving()->create())->post('/settings/qualification-sync')->assertForbidden();

    Queue::assertNothingPushed();
});

it('shows the last skill badge read on the roster tab', function () {
    $admin = User::factory()->admin()->create();
    (new SyncRun)->forceFill(['source' => SyncRun::SOURCE_QUALIFICATIONS, 'triggered_by' => 'system', 'status' => 'success', 'started_at' => now()->subHour(), 'finished_at' => now()->subHour()->addMinutes(3)])->save();

    $this->actingAs($admin)->get('/settings/roster-sync')
        ->assertInertia(fn ($page) => $page->where('qualificationRun.status', 'success')->has('qualificationRun.finishedAt'));
});
