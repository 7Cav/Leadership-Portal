<?php

use App\Models\AttendanceSource;
use App\Models\AttendanceStatus;
use App\Models\Loa;
use App\Models\RollcallSignature;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\ResultImage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

// The live roll call result images (#641): one trooper's mark each, which the forum fetches with no portal login, by a
// token in the URL. The running week is 03OCT26 (Thursday 08OCT26 now).

function imageUrl(Unit $section, string $kind = 'rc', string $week = '2026-10-03', ?string $token = null, ?int $trooper = null): string
{
    $trooper ??= test()->trooper->id;

    return '/rollcall-images/'.($token ?? $section->fresh()->rollcall_image_token)."/{$week}/{$kind}/{$trooper}.png";
}

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', null, null);
    $battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $regiment->id);
    $company = $units->create(UnitType::Company, 'Alpha', 'A/1-7', $battalion->id);
    $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $company->id);
    $this->section = $units->create(UnitType::Section, 'Section A', '1/1/A/1-7', $platoon->id);
    $this->platoon = $platoon;

    $trooper = Trooper::factory()->create(['tis' => '2015-03-01']);
    $trooper->forceFill(['primary_section_id' => $this->section->id])->save();
    $this->trooper = $trooper;
});

function markTrooper(Unit $section, Trooper $trooper, AttendanceStatus $status, RollcallSignature $signature): void
{
    $practice = app(SectionPracticeRepository::class)->findOrCreate($section->id, CarbonImmutable::parse('2026-10-03 00:00:00', 'UTC'));
    app(AttendanceRepository::class)->markPractice($practice, $trooper->id, $status, AttendanceSource::Manual);
    app(AttendanceRepository::class)->signRollcall($practice, $trooper->id, $signature);
}

it('serves each result as a PNG with no login', function () {
    foreach (['rc', 'sp'] as $kind) {
        $response = $this->get(imageUrl($this->section, $kind));

        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        expect(str_starts_with($response->getContent(), "\x89PNG"))->toBeTrue();
    }
});

it('may be embedded by another site and is neither session-bound nor indexed', function () {
    $response = $this->get(imageUrl($this->section));

    $response->assertHeader('Cross-Origin-Resource-Policy', 'cross-origin')
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertCookieMissing(config('session.cookie'));
    expect($response->headers->get('Cache-Control'))->toContain('public')->and($response->headers->get('ETag'))->not->toBeEmpty();
});

it('changes the image when a mark changes, and answers 304 while it has not', function () {
    $before = $this->get(imageUrl($this->section));
    $etag = $before->headers->get('ETag');

    $this->get(imageUrl($this->section), ['If-None-Match' => $etag])->assertStatus(304);

    markTrooper($this->section, $this->trooper, AttendanceStatus::Present, RollcallSignature::WillAttend);

    $after = $this->get(imageUrl($this->section), ['If-None-Match' => $etag]);
    $after->assertOk();
    expect($after->headers->get('ETag'))->not->toBe($etag)->and($after->getContent())->not->toBe($before->getContent());
});

it('draws each kind with the mark the roll call holds for the trooper', function () {
    markTrooper($this->section, $this->trooper, AttendanceStatus::Missed, RollcallSignature::MakeupRequested);

    expect($this->get(imageUrl($this->section, 'rc'))->getContent())->toBe(ResultImage::render('rc', 'MU-REQ'))
        ->and($this->get(imageUrl($this->section, 'sp'))->getContent())->toBe(ResultImage::render('sp', 'No'));
});

it('draws only the asked trooper\'s mark, not their section mates\'', function () {
    $mate = Trooper::factory()->create(['tis' => '2015-03-01']);
    $mate->forceFill(['primary_section_id' => $this->section->id])->save();
    markTrooper($this->section, $this->trooper, AttendanceStatus::Present, RollcallSignature::WillAttend);
    markTrooper($this->section, $mate, AttendanceStatus::Missed, RollcallSignature::CannotAttend);

    expect($this->get(imageUrl($this->section, 'rc'))->getContent())->toBe(ResultImage::render('rc', 'Yes'))
        ->and($this->get(imageUrl($this->section, 'rc', trooper: $mate->id))->getContent())->toBe(ResultImage::render('rc', 'No'));
});

it('draws a trooper whose approved leave covers the week as LOA for practice', function () {
    Loa::factory()->create(['trooper_id' => $this->trooper->id, 'starts_at' => '2026-10-01', 'ends_at' => '2026-10-20']);

    expect($this->get(imageUrl($this->section, 'sp'))->getContent())->toBe(ResultImage::render('sp', 'LOA'));
});

it('draws a trooper who joined this Cav week as excused on both, until a leader records a mark', function () {
    $this->trooper->forceFill(['tis' => '2026-10-05'])->save();

    foreach (['rc', 'sp'] as $kind) {
        expect($this->get(imageUrl($this->section, $kind))->getContent())->toBe(ResultImage::render($kind, 'EX'));
    }

    markTrooper($this->section, $this->trooper, AttendanceStatus::Present, RollcallSignature::WillAttend);

    expect($this->get(imageUrl($this->section, 'rc'))->getContent())->toBe(ResultImage::render('rc', 'Yes'));
});

it('serves the same image for any date inside the Cav week, and 404s a date that does not exist', function () {
    $saturday = $this->get(imageUrl($this->section, 'rc', '2026-10-03'))->getContent();

    expect($this->get(imageUrl($this->section, 'rc', '2026-10-07'))->getContent())->toBe($saturday);
    $this->get(imageUrl($this->section, 'rc', '2026-02-30'))->assertNotFound();
});

it('answers 404 for a wrong token, an unknown column, a bad week or a future week', function () {
    $this->get(imageUrl($this->section, token: str_repeat('a', 40)))->assertNotFound();
    $this->get(imageUrl($this->section, 'xx'))->assertNotFound();
    $this->get(imageUrl($this->section, week: '2026-13-45'))->assertNotFound();
    $this->get(imageUrl($this->section, week: '2026-10-10'))->assertNotFound();
});

it('answers 404 for a trooper who is not on the section\'s roll call that week', function () {
    $elsewhere = Trooper::factory()->create(['tis' => '2015-03-01']);

    $this->get(imageUrl($this->section, trooper: $elsewhere->id))->assertNotFound();
    $this->get(imageUrl($this->section, trooper: 999999))->assertNotFound();
});

it('answers 404 for a token that belongs to a unit that is not a section', function () {
    $this->get(imageUrl($this->platoon))->assertNotFound();
});

it('sends the roll call page where each trooper\'s two images for the week live', function () {
    $leader = User::factory()->commanding($this->section)->create();
    $token = $this->section->fresh()->rollcall_image_token;

    $this->actingAs($leader)->get("/rollcall/{$this->section->id}?week=2026-10-03")
        ->assertInertia(fn ($page) => $page
            ->where('resultImages.rc', url("/rollcall-images/{$token}/2026-10-03/rc").'/')
            ->where('resultImages.sp', url("/rollcall-images/{$token}/2026-10-03/sp").'/'));
});

it('is rate limited', function () {
    foreach (range(1, 120) as $i) {
        $this->get(imageUrl($this->section));
    }

    $this->get(imageUrl($this->section))->assertStatus(429);
});
