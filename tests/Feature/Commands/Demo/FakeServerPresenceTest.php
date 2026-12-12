<?php

use App\Commands\Demo\FakeServerPresenceHandler;
use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\AuditLogEntry;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Demo mode's made-up server read: the capture runs on the list an Admin typed, as if the game server had sent it.

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 20:00:00', 'UTC'));
    config(['portal.demo_tools' => true]);
    Cache::forever('portal:demo-mode', now()->subHour()->toIso8601String());
    $this->section = Unit::factory()->create(['type' => UnitType::Section]);
    $this->section->forceFill(['path' => "{$this->section->id}/", 'game_id' => game('hll')->id])->save();
    $this->admin = User::factory()->admin()->create();
    $this->alpha = Trooper::factory()->create(['username' => 'Alpha.A']);
    $this->alpha->forceFill(['primary_section_id' => $this->section->id])->save();
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->alpha->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000001']);
});

it('runs the capture on the made-up list and marks who was seen', function () {
    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-server", ['week' => '2026-10-03', 'list' => 'alpha.a 60'])
        ->assertOk()
        ->assertJson(['summary' => '1 of this section seen.']);

    $practice = SectionPractice::query()->where('section_id', $this->section->id)->sole();

    expect(Attendance::query()->where(['section_practice_id' => $practice->id, 'trooper_id' => $this->alpha->id])->sole()->status)->toBe(AttendanceStatus::Present)
        ->and($practice->capture_source)->toBe('demo')
        ->and(AuditLogEntry::query()->where('action', 'demo-mode.server-faked')->count())->toBe(1);
});

it('names who cannot be read, and reads nothing', function () {
    Trooper::factory()->create(['username' => 'Nolink.N']);

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-server", ['week' => '2026-10-03', 'list' => "Alpha.A 60\nNolink.N 40\nGhost.G 30"])
        ->assertUnprocessable()
        ->assertJson(['message' => 'Nolink.N has no Hell Let Loose (WW2) identity; Ghost.G is not on the roster.']);

    expect(Attendance::query()->count())->toBe(0);
});

it('is for Admins only, and only while demo mode is on', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $this->actingAs($leader)->postJson("/rollcall/{$this->section->id}/demo-server", ['week' => '2026-10-03', 'list' => 'Alpha.A 60'])->assertForbidden();

    Cache::forget('portal:demo-mode');
    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-server", ['week' => '2026-10-03', 'list' => 'Alpha.A 60'])->assertUnprocessable();
});

it('reads a list of usernames and minutes, and refuses anything else', function () {
    expect(FakeServerPresenceHandler::parse("Alpha.A 60, Bravo.B 45 min\n\nStaff.S 50"))->toBe(['Alpha.A' => 60, 'Bravo.B' => 45, 'Staff.S' => 50]);
    expect(fn () => FakeServerPresenceHandler::parse('Alpha.A'))->toThrow(InvalidArgumentException::class);
});

it('is taken back by deleting the made-up server read, which keeps a leader\'s own marks', function () {
    $practice = SectionPractice::factory()->create(['section_id' => $this->section->id, 'week_start' => CarbonImmutable::parse('2026-10-03', 'UTC')]);
    $practice->forceFill(['created_at' => now()->subDays(2)])->save();

    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-server", ['week' => '2026-10-03', 'list' => 'Alpha.A 60'])->assertOk();
    $other = Trooper::factory()->create();
    Attendance::factory()->create(['section_practice_id' => $practice->id, 'trooper_id' => $other->id, 'source' => AttendanceSource::Manual]);
    $this->actingAs($this->admin)->postJson("/rollcall/{$this->section->id}/demo-delete/server-read", ['week' => '2026-10-03'])
        ->assertOk()
        ->assertJson(['summary' => '1 mark deleted.']);

    expect(Attendance::query()->pluck('trooper_id')->all())->toBe([$other->id])
        ->and($practice->refresh()->capture_source)->toBeNull()
        ->and($practice->captured_at)->toBeNull();
});
