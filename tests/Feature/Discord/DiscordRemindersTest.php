<?php

use App\Commands\Reminders\SendDiscordReminders;
use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\Requests\SendDirectMessagesRequest;
use App\Models\Attendance;
use App\Models\AuditLogEntry;
use App\Models\DiscordMessage;
use App\Models\DiscordSubscription;
use App\Models\Loa;
use App\Models\RollcallSignature;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\WeeklyReport;
use App\Repositories\SectionPracticeSlotRepository;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

require_once __DIR__.'/../StaffPractices/fixture.php';

// Epic 9.3: reminders on Discord, for those who turned them on: sign the roll call before signatures close, the weekly
// report before it is due and once it is overdue, and the roll call not posted before practice.

beforeEach(function () {
    everyPracticeHeld();
    $this->tree = staffPracticeTree();
    $this->sent = [];
    $this->down = false;
    $this->mock = MockClient::global([SendDirectMessagesRequest::class => function ($pending) {
        if ($this->down) {
            return MockResponse::make(['error' => 'down'], 503);
        }

        $this->sent[] = $pending->body()->all();

        return MockResponse::make(['sent' => [], 'unknown' => []]);
    }]);
});

function remindersCavbot(): void
{
    config(['services.cavbot' => ['base_url' => 'https://bot.example.test', 'api_key' => 'secret']]);
    app()->forgetInstance(CavbotApi::class);
}

function wantsReminders(int $forumUserId): void
{
    DiscordSubscription::query()->create(['forum_user_id' => $forumUserId, 'topic' => DiscordSubscription::REMINDERS, 'via' => 'portal']);
}

function discordRemindersAt(string $now): int
{
    Carbon::setTestNow(CarbonImmutable::parse($now, 'UTC'));

    return app(SendDiscordReminders::class)->handle(CarbonImmutable::now());
}

it('sends nothing without cavbot2, or to anyone who did not turn reminders on', function () {
    wantsReminders($this->tree['users']['pl']->forum_user_id);

    expect(discordRemindersAt('2026-10-10 01:05:00'))->toBe(0);

    remindersCavbot();
    DiscordSubscription::query()->delete();

    expect(discordRemindersAt('2026-10-10 01:05:00'))->toBe(0)
        ->and($this->sent)->toBe([]);
});

it('reminds a leader of the reports still owed from 24 hours before the deadline, and once more when overdue', function () {
    remindersCavbot();
    $pl = $this->tree['users']['pl'];
    wantsReminders($pl->forum_user_id);

    discordRemindersAt('2026-10-10 00:05:00');
    discordRemindersAt('2026-10-10 12:05:00');

    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['recipients'])->toBe([['forum_user_id' => $pl->forum_user_id, 'username' => 'Mercer.J']])
        ->and($this->sent[0]['reason'])->toBe('reminder-report-due')
        ->and($this->sent[0]['message'])->toBe('Due 10OCT26 2359Z: the 1/A/1-7 report and your staff report for the week ending 09OCT26.')
        ->and($this->sent[0]['url'])->toBe(route('reports.show', ['unit' => $this->tree['units']['platoon']->id, 'week' => '2026-10-03']));

    WeeklyReport::factory()->sent()->create(['unit_id' => $this->tree['units']['platoon']->id, 'week_start' => CarbonImmutable::parse('2026-10-03', 'UTC')]);
    discordRemindersAt('2026-10-11 00:05:00');
    discordRemindersAt('2026-10-11 01:05:00');

    expect($this->sent)->toHaveCount(2)
        ->and($this->sent[1]['reason'])->toBe('reminder-report-overdue')
        ->and($this->sent[1]['message'])->toBe('Overdue since 10OCT26 2359Z: your staff report for the week ending 09OCT26.')
        ->and(DiscordMessage::query()->where('user_id', $pl->id)->count())->toBe(2)
        ->and(AuditLogEntry::query()->where('action', 'discord.message.reminder-report-due')->count())->toBe(1);
});

it('reminds an unsigned trooper to sign from 24 hours before signatures close, linking the thread, but not one on leave or signed', function () {
    remindersCavbot();
    $host = $this->tree['units']['host'];
    $practice = SectionPractice::factory()->create([
        'section_id' => $host->id,
        'week_start' => '2026-10-03',
        'rollcall_posted_at' => '2026-10-05 12:00:00',
        'rollcall_thread_url' => 'https://7cav.us/threads/roll-call.9/',
    ]);
    $rifleman = $this->tree['troopers']['rifleman'];
    $signed = Trooper::factory()->create(['primary_section_id' => $host->id]);
    $onLeave = Trooper::factory()->create(['primary_section_id' => $host->id]);
    $notOptedIn = Trooper::factory()->create(['primary_section_id' => $host->id]);
    Attendance::factory()->create(['trooper_id' => $signed->id, 'section_practice_id' => $practice->id, 'rollcall' => RollcallSignature::WillAttend]);
    Loa::factory()->create(['trooper_id' => $onLeave->id, 'starts_at' => '2026-10-01', 'ends_at' => '2026-10-20']);
    foreach ([$rifleman, $signed, $onLeave] as $trooper) {
        wantsReminders((int) $trooper->forum_user_id);
    }

    discordRemindersAt('2026-10-08 23:05:00');
    expect($this->sent)->toBe([]);

    discordRemindersAt('2026-10-09 00:05:00');
    discordRemindersAt('2026-10-09 01:05:00');

    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['recipients'])->toBe([['forum_user_id' => (int) $rifleman->forum_user_id, 'username' => 'Okafor.B']])
        ->and($this->sent[0]['reason'])->toBe('reminder-sign')
        ->and($this->sent[0]['url'])->toBe('https://7cav.us/threads/roll-call.9/')
        ->and($this->sent[0]['message'])->toBe("Sign 1/1/A/1-7's roll call for the week ending 09OCT26. Signatures close 09OCT26 2359Z. Reply on its forum thread.")
        ->and(DiscordMessage::query()->sole()->trooper_id)->toBe($rifleman->id);
});

it('reminds a section leader who turned it on that the roll call is not posted the day before practice', function () {
    remindersCavbot();
    $section = $this->tree['units']['host'];
    $sl = $this->tree['users']['sl'];
    wantsReminders($sl->forum_user_id);
    app(SectionPracticeSlotRepository::class)->set($section->id, 4, 19 * 60);

    discordRemindersAt('2026-10-07 18:05:00');
    discordRemindersAt('2026-10-07 20:05:00');
    discordRemindersAt('2026-10-07 21:05:00');

    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['reason'])->toBe('reminder-post')
        ->and($this->sent[0]['message'])->toBe('The 1/1/A/1-7 roll call is not posted yet. Practice starts 08OCT26 1900Z.');
});

it('sends what is still due on the next run when cavbot2 was down', function () {
    remindersCavbot();
    wantsReminders($this->tree['users']['pl']->forum_user_id);
    $this->down = true;

    expect(discordRemindersAt('2026-10-10 00:05:00'))->toBe(0)
        ->and(DiscordMessage::query()->count())->toBe(0);

    $this->down = false;

    expect(discordRemindersAt('2026-10-10 01:05:00'))->toBe(1);
});
