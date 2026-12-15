<?php

use App\Commands\Reminders\SendReminders;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Notifications\Reminder;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\SectionPracticeSlotRepository;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification;

require_once __DIR__.'/../StaffPractices/fixture.php';

// The bell reminders (`portal:send-reminders`): reports due on the deadline day, a roll call not posted before practice.

beforeEach(function () {
    everyPracticeHeld();
    $this->tree = staffPracticeTree();
});

function remindersAt(string $now): int
{
    Carbon::setTestNow(CarbonImmutable::parse($now, 'UTC'));

    return app(SendReminders::class)->handle(CarbonImmutable::now());
}

/** @return list<array<string, mixed>> */
function remindersOf(User $user): array
{
    return DatabaseNotification::query()
        ->where('notifiable_id', $user->id)
        ->orderBy('created_at')
        ->get()
        ->map(fn (DatabaseNotification $row) => $row->data)
        ->filter(fn (array $data) => ($data['kind'] ?? null) === Reminder::KIND)
        ->values()
        ->all();
}

it('reminds a leader of the reports still owed from 12 hours before the deadline, once', function () {
    $pl = $this->tree['users']['pl'];

    expect(remindersAt('2026-10-10 11:00:00'))->toBe(0);

    remindersAt('2026-10-10 12:05:00');
    remindersAt('2026-10-10 13:05:00');

    $reminders = remindersOf($pl);
    expect($reminders)->toHaveCount(1)
        ->and($reminders[0]['key'])->toBe('reports:2026-10-03')
        ->and($reminders[0]['message'])->toBe('Due 2359Z today: the 1/A/1-7 report and your staff report.')
        ->and($reminders[0]['url'])->toBe(route('reports.show', ['unit' => $this->tree['units']['platoon']->id, 'week' => '2026-10-03']));
});

it('leaves out a report already sent, and sends nothing after the deadline or to someone who owes none', function () {
    expect(remindersAt('2026-10-11 00:05:00'))->toBe(0);

    WeeklyReport::factory()->sent()->create(['unit_id' => $this->tree['units']['platoon']->id, 'week_start' => CarbonImmutable::parse('2026-10-03', 'UTC')]);

    remindersAt('2026-10-10 12:05:00');

    expect(remindersOf($this->tree['users']['pl'])[0]['message'])->toBe('Due 2359Z today: your staff report.')
        ->and(remindersOf($this->tree['users']['grant']))->toBe([]);
});

it('reminds the section leader the day before practice while the roll call is not posted', function () {
    $section = $this->tree['units']['host'];
    $sl = $this->tree['users']['sl'];
    // Thursdays 1900Z: the week of 03OCT26 practises on 08OCT26.
    app(SectionPracticeSlotRepository::class)->set($section->id, 4, 19 * 60);

    remindersAt('2026-10-07 18:00:00');
    expect(remindersOf($sl))->toBe([]);

    remindersAt('2026-10-07 20:00:00');
    remindersAt('2026-10-07 21:00:00');

    $reminders = remindersOf($sl);
    expect($reminders)->toHaveCount(1)
        ->and($reminders[0]['key'])->toBe("rollcall:2026-10-03:{$section->id}")
        ->and($reminders[0]['message'])->toBe('The 1/1/A/1-7 roll call is not posted yet. Practice starts 08OCT26 1900Z.')
        ->and($reminders[0]['url'])->toBe(route('rollcall.show', ['unit' => $section->id, 'week' => '2026-10-03']))
        ->and(remindersOf($this->tree['users']['pl']))->toBe([]);
});

it('sends no roll call reminder once it is marked posted or after practice started', function () {
    $section = $this->tree['units']['host'];
    $sl = $this->tree['users']['sl'];
    app(SectionPracticeSlotRepository::class)->set($section->id, 4, 19 * 60);
    $practices = app(SectionPracticeRepository::class);
    $practices->markRollcallPosted($practices->findOrCreate($section->id, CarbonImmutable::parse('2026-10-03', 'UTC')), $sl->id);

    remindersAt('2026-10-07 20:00:00');
    expect(remindersOf($sl))->toBe([]);

    $other = $this->tree['units']['other'];
    app(SectionPracticeSlotRepository::class)->set($other->id, 4, 19 * 60);
    remindersAt('2026-10-08 19:30:00');
    expect(DatabaseNotification::query()->where('data', 'like', "%rollcall:2026-10-03:{$other->id}%")->count())->toBe(0);
});

it('runs hourly and says how many it sent', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'portal:send-reminders'));

    expect($event?->expression)->toBe('5 * * * *');

    Carbon::setTestNow(CarbonImmutable::parse('2026-10-10 12:05:00', 'UTC'));
    $this->artisan('portal:send-reminders')->expectsOutputToContain('Sent ')->assertSuccessful();
});
