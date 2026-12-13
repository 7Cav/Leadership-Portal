<?php

use Illuminate\Console\Scheduling\Schedule;

// Failed queue jobs are kept a week, then pruned daily, so the table does not grow for ever.

it('prunes failed queue jobs older than a week every day', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'queue:prune-failed'));

    expect($event)->not->toBeNull()
        ->and((string) $event->command)->toContain('--hours=168')
        ->and($event->expression)->toBe('35 4 * * *');
});
