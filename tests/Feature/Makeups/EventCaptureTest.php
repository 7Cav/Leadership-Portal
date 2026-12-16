<?php

use App\Commands\Attendance\AttendanceMark;
use App\Commands\Attendance\MakeupBasis;
use App\Commands\Attendance\MarkAttendance;
use App\Commands\Attendance\MarkAttendanceHandler;
use App\Commands\Capture\CaptureEvent;
use App\Commands\Capture\CaptureEventHandler;
use App\Commands\Capture\CaptureEventsDue;
use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSource;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\CaptureSourceUnavailable;
use App\Commands\Capture\EventCaptureResult;
use App\Integration\Crcon\Data\CrconPlayer;
use App\Integration\Crcon\Data\CrconPresence;
use App\Jobs\CaptureEventJob;
use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\CalendarEvent;
use App\Models\EventCapture;
use App\Models\EventSighting;
use App\Models\Game;
use App\Models\MakeupKind;
use App\Models\SyncRun;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitAccountabilitySettingRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\MakeupEvidence;
use App\Rollcall\RollcallRoster;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

// #891: operations, FTXs and S7 classes read from the game servers over the event's own length on the calendar.
// An operation (or FTX) seen for an hour gives an automatic make-up; a class only a hint the leader confirms with S7.

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-18 12:00:00', 'UTC'));
    $this->week = CarbonImmutable::parse('2026-11-14 00:00:00', 'UTC');

    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $regiment->id);
    $company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $this->battalion->id);
    $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $platoon->id);

    $this->squad = Game::factory()->create(['name' => 'Squad', 'abbreviation' => 'SQ', 'interface' => 'crcon', 'event_calendars' => ['operation' => [15], 'class' => [20], 'ftx' => [25]]]);
    $units->setGame($this->battalion, $this->squad->id);

    $this->leader = User::factory()->commanding($this->section)->create();
    $this->long = Trooper::factory()->create(['primary_section_id' => $this->section->id]);
    $this->short = Trooper::factory()->create(['primary_section_id' => $this->section->id]);
    $this->away = Trooper::factory()->create(['primary_section_id' => $this->section->id]);
    foreach (['long' => 'AAA', 'short' => 'BBB', 'away' => 'CCC'] as $who => $id) {
        TrooperGameIdentity::factory()->create(['trooper_id' => $this->{$who}->id, 'game_id' => $this->squad->id, 'platform_id' => $id]);
    }

    $this->operation = CalendarEvent::query()->create(['uid' => '1', 'calendar_id' => 15, 'title' => 'Operation Paper Trail', 'starts_at' => '2026-11-15 20:00:00', 'ends_at' => '2026-11-15 23:00:00', 'url' => 'https://7cav.us/events/1/']);
    $this->class = CalendarEvent::query()->create(['uid' => '2', 'calendar_id' => 20, 'title' => 'Basic Rifleman', 'starts_at' => '2026-11-16 01:00:00', 'ends_at' => '2026-11-16 02:30:00']);
    $this->open = CalendarEvent::query()->create(['uid' => '3', 'calendar_id' => 15, 'title' => 'Operation No End', 'starts_at' => '2026-11-16 20:00:00']);
    $this->titled = CalendarEvent::query()->create(['uid' => '4', 'title' => 'Squad game night', 'starts_at' => '2026-11-16 20:00:00', 'ends_at' => '2026-11-16 22:00:00']);
    $this->squad->forceFill(['event_tags' => ['Squad']])->save();

    $this->reads = [];
    $this->players = [new CrconPlayer('Long', 'AAA', minutes: 150), new CrconPlayer('Short', 'BBB', minutes: 40), new CrconPlayer('Stranger', 'ZZZ', minutes: 180)];
    $this->publicPlayers = [new CrconPlayer('Short', 'BBB', minutes: 30)];
    $this->failTraining = false;
    $server = fn (int $id, string $label, Closure $players, Closure $fails) => new CaptureServer($id, $label, [new CaptureSource('crcon', "crcon:{$id}", function (DateTimeImmutable $start, DateTimeImmutable $end) use ($label, $players, $fails) {
        $this->reads[] = [$label, $start->format('Y-m-d H:i'), $end->format('Y-m-d H:i')];
        if ($fails()) {
            throw new CaptureSourceUnavailable('crcon: unreachable');
        }

        return new CrconPresence($players(), $start, $end, $end);
    })]);
    app()->instance(CaptureSources::class, new CaptureSources(
        [],
        fn (Game $game) => $game->id === $this->squad->id ? [$server(1, 'Training', fn () => $this->players, fn () => $this->failTraining)] : [],
        null,
        fn (Game $game) => $game->id === $this->squad->id ? [$server(2, 'Public', fn () => $this->publicPlayers, fn () => false)] : [],
    ));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function ecCapture(object $test, CalendarEvent $event): EventCaptureResult
{
    return app(CaptureEventHandler::class)->handle(new CaptureEvent($event->id, $test->squad->id));
}

it('reads an event over its own length on every training and public server', function () {
    $result = ecCapture($this, $this->operation);

    expect($result->captured)->toBeTrue()
        ->and($this->reads)->toBe([['Training', '2026-11-15 20:00', '2026-11-15 23:00'], ['Public', '2026-11-15 20:00', '2026-11-15 23:00']])
        // The stranger has no linked identity; Short's minutes on both servers add up.
        ->and(EventSighting::query()->orderBy('trooper_id')->pluck('minutes', 'trooper_id')->all())->toBe([$this->long->id => 150, $this->short->id => 70])
        ->and(EventCapture::query()->sole()->status)->toBe(EventCapture::CAPTURED)
        ->and(SyncRun::query()->where('source', CaptureEventHandler::SOURCE)->sole()->status->value)->toBe('success');
});

it('gives an operation seen for an hour an automatic make-up that names the event', function () {
    $result = ecCapture($this, $this->operation);
    $marks = Attendance::query()->get()->keyBy('trooper_id');

    expect($result->madeUp)->toBe(2)
        ->and($marks->get($this->long->id)->status)->toBe(AttendanceStatus::Makeup)
        ->and($marks->get($this->long->id)->source)->toBe(AttendanceSource::Auto)
        ->and($marks->get($this->long->id)->makeup_kind)->toBe(MakeupKind::Operation)
        ->and($marks->get($this->long->id)->makeup_event_id)->toBe($this->operation->id)
        ->and($marks->get($this->short->id)->makeup_event_id)->toBe($this->operation->id)
        ->and($marks->has($this->away->id))->toBeFalse();

    $source = app(MakeupEvidence::class)->forMark($marks->get($this->long->id), $this->week);
    expect($source['label'])->toBe('Operation: Operation Paper Trail')
        ->and($source['evidence'])->toBe(MakeupEvidence::SEEN)
        ->and($source['auto'])->toBeTrue();
});

it('leaves a leader\'s mark alone and skips a section whose options do not count operations', function () {
    app(MarkAttendanceHandler::class)->handle($this->leader, new MarkAttendance($this->section->id, $this->week->toDateTimeImmutable(), new AttendanceMark($this->long->id, AttendanceStatus::Missed)));
    app(UnitAccountabilitySettingRepository::class)->set($this->section->id, ['sp_own_unit', 'class']);

    expect(ecCapture($this, $this->operation)->madeUp)->toBe(0)
        ->and(Attendance::query()->where('trooper_id', $this->long->id)->sole()->status)->toBe(AttendanceStatus::Missed)
        ->and(Attendance::query()->where('trooper_id', $this->short->id)->exists())->toBeFalse();
});

it('keeps a class as a sighting only, shown on the roll call for the leader to confirm', function () {
    ecCapture($this, $this->class);

    expect(Attendance::query()->count())->toBe(0);

    $rows = collect(app(RollcallRoster::class)->forWeek($this->section, $this->week)->troopers)->keyBy('id');
    expect($rows[$this->long->id]['classesSeen'])->toBe([['eventId' => $this->class->id, 'kind' => 'class', 'name' => 'Basic Rifleman', 'url' => null, 'minutes' => 90]])
        ->and($rows[$this->away->id]['classesSeen'])->toBe([]);

    // Once accepted with a source, the hint goes and the make-up reads as seen.
    app(MarkAttendanceHandler::class)->handle($this->leader, new MarkAttendance($this->section->id, $this->week->toDateTimeImmutable(), new AttendanceMark($this->long->id, AttendanceStatus::Makeup, makeup: new MakeupBasis(MakeupKind::ClassType, eventId: $this->class->id, confirmed: 's7'))));
    $rows = collect(app(RollcallRoster::class)->forWeek($this->section, $this->week)->troopers)->keyBy('id');

    expect($rows[$this->long->id]['classesSeen'])->toBe([])
        ->and($rows[$this->long->id]['makeupSource']['evidence'])->toBe(MakeupEvidence::SEEN);
});

it('says a hand-marked make-up was not seen once the event was read without them', function () {
    ecCapture($this, $this->class);
    app(MarkAttendanceHandler::class)->handle($this->leader, new MarkAttendance($this->section->id, $this->week->toDateTimeImmutable(), new AttendanceMark($this->away->id, AttendanceStatus::Makeup, makeup: new MakeupBasis(MakeupKind::ClassType, eventId: $this->class->id, confirmed: 's7'))));

    expect(app(MakeupEvidence::class)->evidence($this->away->id, $this->week, MakeupKind::ClassType, null, $this->class->id))->toBe(MakeupEvidence::NOT_SEEN)
        ->and(app(MakeupEvidence::class)->evidence($this->away->id, $this->week, MakeupKind::Operation, null, $this->operation->id))->toBe(MakeupEvidence::UNKNOWN);
});

it('keeps a failed read with its reason, gives no make-up, and reads it cleanly on a retry', function () {
    $this->failTraining = true;
    $result = ecCapture($this, $this->operation);

    expect($result->captured)->toBeFalse()
        ->and($result->reasons)->toBe(['Training: crcon: unreachable'])
        ->and(EventCapture::query()->sole()->status)->toBe(EventCapture::FAILED)
        ->and(EventCapture::query()->sole()->error)->toBe('Training: crcon: unreachable')
        ->and(Attendance::query()->count())->toBe(0);

    $this->failTraining = false;
    expect(ecCapture($this, $this->operation)->captured)->toBeTrue()
        ->and(EventCapture::query()->sole()->status)->toBe(EventCapture::CAPTURED);
});

it('lists the ended events due a read, and why the others are skipped', function () {
    ecCapture($this, $this->class);
    $answer = app(CaptureEventsDue::class)->at(CarbonImmutable::now());

    expect(collect($answer['due'])->map(fn ($row) => $row['capture']->eventId)->all())->toBe([$this->operation->id])
        // The games the install starts with have no server here: only Squad's events are read.
        ->and(collect($answer['skipped'])->filter(fn ($row) => str_starts_with($row['event'], 'SQ:'))->pluck('reason', 'event')->all())->toBe([
            'SQ: Basic Rifleman (Mon 16 Nov 0100Z)' => 'already read',
            'SQ: Squad game night (Mon 16 Nov 2000Z)' => 'only its title ties it to the game: file it in an operation, FTX or class calendar to read it',
        ]);
});

it('lets only an Admin retry a failed read, queued', function () {
    Queue::fake();
    $this->failTraining = true;
    ecCapture($this, $this->operation);
    $capture = EventCapture::query()->sole();

    $this->actingAs($this->leader)->post("/settings/servers/event-captures/{$capture->id}/retry")->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->post("/settings/servers/event-captures/{$capture->id}/retry")->assertRedirect(route('settings.games', ['tab' => 'servers']));
    Queue::assertPushed(CaptureEventJob::class, fn ($job) => $job->command->eventId === $this->operation->id && $job->command->triggeredBy === $admin->id);

    $this->actingAs($admin)->get('/settings/games')->assertInertia(fn ($page) => $page->where('telemetry.eventReads.0.event', 'Operation Paper Trail')->where('telemetry.eventReads.0.error', 'Training: crcon: unreachable')->etc());
});
