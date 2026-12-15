<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/**
 * #1031 — `withoutOverlapping()` with no argument holds its mutex for 24 hours in the database cache, so it outlives a
 * restart: a deploy that killed the scheduler mid-run would skip that command silently for a day. Every entry that
 * guards against overlap names an expiry just past what a run could take.
 */
function scheduledEvents()
{
    test()->artisan('list');

    return collect(app(Schedule::class)->events());
}

it('leaves no overlap guard on the 24-hour default', function () {
    $guarded = scheduledEvents()->filter(fn (Event $event) => $event->withoutOverlapping);

    expect($guarded)->not->toBeEmpty();

    $guarded->each(fn (Event $event) => expect($event->expiresAt)
        ->toBeLessThan(1440, "{$event->command} keeps its overlap lock for a day"));
});

it('expires each overlap guard shortly after the run could have finished', function (string $command, int $minutes) {
    $event = scheduledEvents()->first(fn (Event $event) => str_contains((string) $event->command, $command));

    expect($event)->not->toBeNull()
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe($minutes);
})->with([
    'practice capture' => ['portal:capture-practices', 10],
    'guest make-ups' => ['portal:guest-makeups', 10],
    'staff grant expiry' => ['portal:expire-staff-grants', 5],
]);
