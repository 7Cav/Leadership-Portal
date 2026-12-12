<?php

use App\Models\Attendance;
use App\Models\AuditLogEntry;
use App\Models\SectionPractice;
use App\Models\StaffReport;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Demo mode's delete buttons: one record made during the demo goes as if it never happened; older ones stay.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-12 14:00:00', 'UTC'));
    config(['portal.demo_tools' => true]);
    Cache::forever('portal:demo-mode', CarbonImmutable::parse('2026-12-12 13:00:00', 'UTC')->toIso8601String());
    $this->week = CarbonImmutable::parse('2026-12-12 00:00:00', 'UTC');
    $this->section = Unit::factory()->create(['type' => UnitType::Section]);
    $this->admin = User::factory()->admin()->create();
    $this->trooper = Trooper::factory()->create();
});

function ddBefore(Closure $make): mixed
{
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-12 10:00:00', 'UTC'));
    $made = $make();
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-12 14:00:00', 'UTC'));

    return $made;
}

it('deletes a roll call made during the demo with its marks and its report', function () {
    $practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]);
    Attendance::factory()->create(['section_practice_id' => $practice->id, 'trooper_id' => $this->trooper->id]);
    WeeklyReport::factory()->sent()->create(['unit_id' => $this->section->id, 'week_start' => $this->week]);

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-delete/rollcall", ['week' => '2026-12-12'])
        ->assertOk()
        ->assertJson(['summary' => '1 mark deleted, report deleted.']);

    expect(SectionPractice::query()->count())->toBe(0)
        ->and(Attendance::query()->count())->toBe(0)
        ->and(WeeklyReport::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'demo-mode.rollcall-deleted')->count())->toBe(1);
});

it('deletes a roll call on a practice opened earlier when nothing on it is older', function () {
    ddBefore(fn () => SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]));

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-delete/rollcall", ['week' => '2026-12-12'])->assertOk();

    expect(SectionPractice::query()->count())->toBe(0);
});

it('keeps a roll call holding marks from before demo mode went on', function () {
    $practice = ddBefore(fn () => SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]));
    ddBefore(fn () => Attendance::factory()->create(['section_practice_id' => $practice->id, 'trooper_id' => $this->trooper->id]));

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-delete/rollcall", ['week' => '2026-12-12'])
        ->assertUnprocessable()
        ->assertJson(['message' => 'This roll call holds data from before demo mode went on, so it stays.']);

    expect(SectionPractice::query()->count())->toBe(1)->and(Attendance::query()->count())->toBe(1);
});

it('deletes a report made during the demo, and keeps an older one', function () {
    $practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]);
    $practice->forceFill(['confirmed_at' => now(), 'confirmed_by' => $this->admin->id])->save();
    WeeklyReport::factory()->sent()->create(['unit_id' => $this->section->id, 'week_start' => $this->week]);

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-delete/report", ['week' => '2026-12-12'])
        ->assertOk()
        ->assertJson(['summary' => 'Report deleted.']);

    expect(WeeklyReport::query()->count())->toBe(0)
        ->and($practice->refresh()->confirmed_at)->toBeNull()
        ->and(SectionPractice::query()->count())->toBe(1);

    $older = Unit::factory()->create(['type' => UnitType::Section]);
    ddBefore(fn () => WeeklyReport::factory()->sent()->create(['unit_id' => $older->id, 'week_start' => $this->week]));

    $this->actingAs($this->admin)->postJson("/rollcall/{$older->id}/demo-delete/report", ['week' => '2026-12-12'])->assertUnprocessable();

    expect(WeeklyReport::query()->count())->toBe(1);
});

it('deletes a staff report sent during the demo, and keeps an older one', function () {
    $staff = Trooper::factory()->create();
    $sent = fn (Trooper $who) => StaffReport::query()->create(['trooper_id' => $who->id, 'week_start' => $this->week, 'attended' => true, 'practices' => [], 'sent_at' => now()]);
    $sent($staff);
    ddBefore(fn () => $sent($this->trooper));

    $this->actingAs($this->admin)->postJson("/staff-report/{$staff->id}/2026-12-12/demo-delete")
        ->assertOk()
        ->assertJson(['summary' => 'Staff report deleted.']);
    $this->actingAs($this->admin)->postJson("/staff-report/{$this->trooper->id}/2026-12-12/demo-delete")->assertUnprocessable();

    expect(StaffReport::query()->pluck('trooper_id')->all())->toBe([$this->trooper->id])
        ->and(AuditLogEntry::query()->where('action', 'demo-mode.staff-report-deleted')->count())->toBe(1);
});

it('is for Admins only, and only while demo mode is on', function () {
    SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => $this->week]);
    $leader = User::factory()->commanding($this->section)->create();

    $this->actingAs($leader)->postJson("/rollcall/{$this->section->id}/demo-delete/rollcall", ['week' => '2026-12-12'])->assertForbidden();

    Cache::forget('portal:demo-mode');
    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-delete/rollcall", ['week' => '2026-12-12'])->assertUnprocessable();

    expect(SectionPractice::query()->count())->toBe(1);
});
