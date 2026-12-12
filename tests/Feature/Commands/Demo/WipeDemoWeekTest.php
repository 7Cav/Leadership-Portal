<?php

use App\Models\Attendance;
use App\Models\AuditLogEntry;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Demo mode's "Wipe demo changes for this week": what the demo made on one section's week goes, anything older stays.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-12 14:00:00', 'UTC'));
    config(['portal.demo_tools' => true]);
    $this->week = CarbonImmutable::parse('2026-12-12 00:00:00', 'UTC');
    $this->section = Unit::factory()->create(['type' => UnitType::Section]);
    $this->admin = User::factory()->admin()->create();
    $this->old = Trooper::factory()->create();
    $this->new = Trooper::factory()->create();
});

function wdOn(string $since = '2026-12-12 13:00:00'): void
{
    Cache::forever('portal:demo-mode', CarbonImmutable::parse($since, 'UTC')->toIso8601String());
}

function wdAt(string $at, Closure $make): mixed
{
    Carbon::setTestNow(CarbonImmutable::parse($at, 'UTC'));
    $made = $make();
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-12 14:00:00', 'UTC'));

    return $made;
}

it('removes what the demo made on a week that existed before, and keeps the rest', function () {
    wdOn();
    $practice = wdAt('2026-12-12 10:00:00', fn () => SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]));
    $kept = wdAt('2026-12-12 10:05:00', fn () => Attendance::factory()->create(['section_practice_id' => $practice->id, 'trooper_id' => $this->old->id]));
    Attendance::factory()->create(['section_practice_id' => $practice->id, 'trooper_id' => $this->new->id]);
    $practice->forceFill(['rollcall_posted_at' => now(), 'rollcall_thread_url' => 'https://7cav.us/threads/x.5/'])->save();
    WeeklyReport::factory()->sent()->create(['unit_id' => $this->section->id, 'week_start' => $this->week]);

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-wipe", ['week' => '2026-12-12'])
        ->assertOk()
        ->assertJson(['summary' => '1 mark removed, report removed.']);

    expect(Attendance::query()->pluck('id')->all())->toBe([$kept->id])
        ->and($practice->refresh()->rollcall_posted_at)->toBeNull()
        ->and($practice->rollcall_thread_url)->toBeNull()
        ->and(WeeklyReport::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'demo-mode.week-wiped')->count())->toBe(1);
});

it('removes a roll call made during the demo with its marks, and unsends an older report sent during it', function () {
    wdOn();
    $report = wdAt('2026-12-12 09:00:00', fn () => WeeklyReport::factory()->create(['unit_id' => $this->section->id, 'week_start' => $this->week]));
    $report->forceFill(['status' => WeeklyReportStatus::Sent, 'sent_at' => now(), 'sent_by' => $this->admin->id])->save();
    $practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]);
    Attendance::factory()->create(['section_practice_id' => $practice->id, 'trooper_id' => $this->new->id]);

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-wipe", ['week' => '2026-12-12'])->assertOk();

    expect(SectionPractice::query()->count())->toBe(0)
        ->and(Attendance::query()->count())->toBe(0)
        ->and($report->refresh()->status)->toBe(WeeklyReportStatus::Draft)
        ->and($report->sent_at)->toBeNull();
});

it('is for Admins only, and only while demo mode is on', function () {
    $leader = User::factory()->commanding($this->section)->create();
    wdOn();

    $this->actingAs($leader)->postJson("/rollcall/{$this->section->id}/demo-wipe", ['week' => '2026-12-12'])->assertForbidden();

    Cache::forget('portal:demo-mode');
    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-wipe", ['week' => '2026-12-12'])->assertUnprocessable();
});
