<?php

use App\Models\Attendance;
use App\Models\RollcallReply;
use App\Models\RollcallSignature;
use App\Models\RollcallSource;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Rollcall\LateSignature;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

// 0.9.0 "Late signatures": a signature a reply gave after the section's Cav week ended reads Late for leadership, on the
// roll call page and the section's report draft. The rule lives in `LateSignature` alone; the RC rate never reads it.

beforeEach(function () {
    // Monday 12OCT26: the Cav week of 03OCT26 ended at 10OCT26 0000Z.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-12 12:00:00', 'UTC'));
    $this->week = CarbonImmutable::parse('2026-10-03 00:00:00', 'UTC');

    $this->platoon = Unit::factory()->create(['type' => UnitType::Platoon, 'callsign' => '1/A/1-7', 'path' => '820/']);
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'callsign' => '1/1/A/1-7', 'parent_id' => $this->platoon->id, 'path' => '820/821/']);
    $this->leader = User::factory()->commanding($this->section)->create();

    $this->practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]);
    $this->practice->forceFill(['rollcall_posted_at' => $this->week->addDay(), 'rollcall_thread_url' => 'https://7cav.us/threads/roll-call.500/'])->save();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** A trooper of the section signed on the week's roll call, with their latest reply posted at `$postedAt` (none with null). */
function lateSigned(string $username, RollcallSource $source, ?string $postedAt, RollcallSignature $signature = RollcallSignature::WillAttend): Trooper
{
    $trooper = Trooper::factory()->create(['username' => $username]);
    $trooper->forceFill(['primary_section_id' => test()->section->id])->save();

    $mark = Attendance::factory()->create(['trooper_id' => $trooper->id, 'section_practice_id' => test()->practice->id, 'status' => null, 'source' => null, 'rollcall' => $signature]);
    $mark->forceFill(['rollcall_source' => $source])->save();

    if ($postedAt !== null) {
        RollcallReply::query()->create([
            'section_practice_id' => test()->practice->id,
            'trooper_id' => $trooper->id,
            'forum_post_id' => 1000 + $trooper->id,
            'post_url' => "https://7cav.us/posts/{$trooper->id}/",
            'answer' => $signature === RollcallSignature::Excused ? null : $signature,
            'posted_at' => CarbonImmutable::parse($postedAt, 'UTC'),
        ]);
    }

    return $trooper;
}

/** @return array<int, ?string> trooper id => `lateSignedAt`, from the page's `troopers` prop */
function lateProps(string $url): array
{
    $rows = [];
    test()->actingAs(test()->leader)->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$rows) {
        $rows = $page->toArray()['props']['troopers'];
    });

    return collect($rows)->mapWithKeys(fn (array $row) => [$row['id'] => $row['lateSignedAt']])->all();
}

it('judges a reply signature by its post date against the end of the Cav week, the boundary itself late', function () {
    $reply = fn (string $postedAt) => new RollcallReply(['answer' => RollcallSignature::WillAttend, 'posted_at' => CarbonImmutable::parse($postedAt, 'UTC')]);
    $mark = (new Attendance(['rollcall' => RollcallSignature::WillAttend]))->forceFill(['rollcall_source' => RollcallSource::Reply]);

    expect(LateSignature::at($mark, $reply('2026-10-09 23:59:59'), $this->week))->toBeNull()
        ->and(LateSignature::at($mark, $reply('2026-10-10 00:00:00'), $this->week)?->toIso8601String())->toBe('2026-10-10T00:00:00+00:00')
        ->and(LateSignature::at($mark, $reply('2026-10-11 03:12:00'), $this->week)?->toIso8601String())->toBe('2026-10-11T03:12:00+00:00');
});

it('never judges a signature set by hand, an excused week, an unsigned trooper or a reply with no answer', function () {
    $late = CarbonImmutable::parse('2026-10-11 03:12:00', 'UTC');
    $reply = new RollcallReply(['answer' => RollcallSignature::WillAttend, 'posted_at' => $late]);
    $mark = fn (RollcallSignature $signature, ?RollcallSource $source) => (new Attendance(['rollcall' => $signature]))->forceFill(['rollcall_source' => $source]);

    expect(LateSignature::at($mark(RollcallSignature::WillAttend, RollcallSource::Manual), $reply, $this->week))->toBeNull()
        ->and(LateSignature::at($mark(RollcallSignature::Excused, RollcallSource::Reply), $reply, $this->week))->toBeNull()
        ->and(LateSignature::at($mark(RollcallSignature::Unsigned, null), $reply, $this->week))->toBeNull()
        ->and(LateSignature::at($mark(RollcallSignature::WillAttend, RollcallSource::Reply), new RollcallReply(['answer' => null, 'posted_at' => $late]), $this->week))->toBeNull()
        ->and(LateSignature::at($mark(RollcallSignature::WillAttend, RollcallSource::Reply), null, $this->week))->toBeNull()
        ->and(LateSignature::at(null, $reply, $this->week))->toBeNull();
});

it('marks a late reply signature on the roll call page with when it was given, and nothing else', function () {
    $before = lateSigned('Able.A', RollcallSource::Reply, '2026-10-09 23:59:00');
    $boundary = lateSigned('Baker.B', RollcallSource::Reply, '2026-10-10 00:00:00');
    $after = lateSigned('Charlie.C', RollcallSource::Reply, '2026-10-11 03:12:00', RollcallSignature::CannotAttend);
    $byHand = lateSigned('Delta.D', RollcallSource::Manual, '2026-10-11 03:12:00');

    expect(lateProps("/rollcall/{$this->section->id}?week=2026-10-03"))->toBe([
        $before->id => null,
        $boundary->id => '2026-10-10T00:00:00+00:00',
        $after->id => '2026-10-11T03:12:00+00:00',
        $byHand->id => null,
    ]);
});

it('marks a late reply signature on the section report draft, and keeps it signed for the RC rate', function () {
    $inTime = lateSigned('Able.A', RollcallSource::Reply, '2026-10-05 18:00:00');
    $late = lateSigned('Baker.B', RollcallSource::Reply, '2026-10-11 03:12:00');

    expect(lateProps("/reports/{$this->section->id}/2026-10-03"))->toBe([
        $inTime->id => null,
        $late->id => '2026-10-11T03:12:00+00:00',
    ]);

    $this->actingAs($this->leader)->get("/reports/{$this->section->id}/2026-10-03")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('troopers.1.rollcall', 'will_attend')
            // Both signatures count: late is a note for leadership, not a lesser signature.
            ->where('kpis.rc.numerator', 2));
});

it('reads nothing late on a roll call with no thread linked', function () {
    $this->practice->forceFill(['rollcall_thread_url' => null])->save();
    $trooper = lateSigned('Able.A', RollcallSource::Reply, '2026-10-11 03:12:00');

    expect(lateProps("/rollcall/{$this->section->id}?week=2026-10-03"))->toBe([$trooper->id => null])
        ->and(lateProps("/reports/{$this->section->id}/2026-10-03"))->toBe([$trooper->id => null]);
});
