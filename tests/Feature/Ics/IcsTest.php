<?php

use App\Models\AuditLogEntry;
use App\Models\IcsRecord;
use App\Models\IcsTemplate;
use App\Models\PlacementSource;
use App\Models\Trooper;
use App\Models\TrooperPlacement;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use App\Rollcall\IcsMessage;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

// B/2-7 feedback (CPT Swanson, 29OCT26): a standard ICS message a section sends a trooper who has just joined, and
// tracking of who was sent it. The portal never sends it: the leader sends it on the forum and marks the trooper sent.
// Who may change it: the section's leaders and those above it (write scope); every change is audited.

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-06 12:00:00');
    $units = app(UnitRepository::class);
    $this->regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->battalion = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $this->regiment->id);
    $this->company = $units->create(UnitType::Company, 'Bravo Company', 'B/2-7', $this->battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/B/2-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/B/2-7', $this->platoon->id);
    $this->other = $units->create(UnitType::Section, '2nd Section', '2/1/B/2-7', $this->platoon->id);
    $units->setLabel($this->platoon, 'Raiders');

    $this->sl = User::factory()->commanding($this->section, ['rank_short' => 'SGT', 'username' => 'Vasquez.R'])->create();
    $this->co = User::factory()->commanding($this->company)->create();
    $this->otherSl = User::factory()->commanding($this->other)->create();

    $this->newbie = Trooper::factory()->create(['username' => 'Reyes.M', 'rank' => 'Private', 'rank_short' => 'PVT', 'primary_section_id' => $this->section->id]);
    $this->veteran = Trooper::factory()->create(['username' => 'Adams.P', 'rank_short' => 'CPL', 'primary_section_id' => $this->section->id]);
    TrooperPlacement::query()->create(['trooper_id' => $this->newbie->id, 'unit_id' => $this->section->id, 'placed_from' => '2026-12-01 06:00:00', 'source' => PlacementSource::Sync->value]);
    TrooperPlacement::query()->create(['trooper_id' => $this->veteran->id, 'unit_id' => $this->section->id, 'placed_from' => null, 'source' => PlacementSource::Sync->value]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function icsPage(object $test, User $user, ?int $section = null)
{
    return $test->actingAs($user)->get('/ics'.($section === null ? '' : "?section={$section}"));
}

describe('the page', function () {
    it("opens on the leader's own section, new troopers who still need it first, with the starting message filled in", function () {
        icsPage($this, $this->sl)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Ics')
            ->where('section.id', $this->section->id)
            ->where('canMark', true)
            ->where('title', 'ICS: 1/1/B/2-7')
            ->where('message.from', null)
            ->where('message.body', IcsMessage::STARTER)
            ->where('counts', ['total' => 2, 'sent' => 0, 'newWaiting' => 1])
            ->where('troopers.0.id', $this->newbie->id)
            ->where('troopers.0.isNew', true)
            ->where('troopers.0.joinedAt', '2026-12-01T06:00:00+00:00')
            ->where('troopers.0.message', fn (string $text) => str_starts_with($text, "Hello PVT Reyes.M,\n\nWelcome to 1st Section (1/1/B/2-7)!") && str_ends_with($text, 'SGT Vasquez.R'))
            ->where('troopers.1.id', $this->veteran->id)
            ->where('troopers.1.isNew', false)
            ->where('troopers.1.joinedAt', null));
    });

    it('uses the nearest message above the section, and the section\'s own once it has one', function () {
        IcsTemplate::query()->create(['unit_id' => $this->company->id, 'body' => 'Company says hi {{name}} of {{nickname}}']);

        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page
            ->where('message.from.designation', 'B/2-7')
            ->where('message.from.own', false)
            ->where('troopers.0.message', 'Company says hi Reyes.M of Raiders'));

        IcsTemplate::query()->create(['unit_id' => $this->section->id, 'body' => 'Section says hi {{display_name}}']);

        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page
            ->where('message.from.own', true)
            ->where('troopers.0.message', 'Section says hi PVT Reyes.M'));
    });

    it('offers each unit on the chain the viewer may write: the section leader their section, the CO the company too', function () {
        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page->where('editable', fn ($units) => collect($units)->pluck('unitId')->all() === [$this->section->id]));

        icsPage($this, $this->co, $this->section->id)->assertInertia(fn (Assert $page) => $page
            ->where('editable', fn ($units) => collect($units)->pluck('unitId')->all() === [$this->section->id, $this->platoon->id, $this->company->id]));
    });

    it('answers 404 for a section outside the viewer\'s scope', function () {
        icsPage($this, $this->otherSl, $this->section->id)->assertNotFound();
    });

    it('keeps a name from opening a BBCode tag in the message', function () {
        $this->newbie->forceFill(['username' => 'Bad[b]Name'])->save();

        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page
            ->where('troopers.0.message', fn (string $text) => ! str_contains($text, '[b]') && str_contains($text, "Bad[\u{200B}b\u{FF3D}Name")));
    });
});

describe('marking a trooper sent', function () {
    it('marks and unmarks, each audited, and shows who marked it when', function () {
        $this->actingAs($this->sl)->from('/ics')->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}", ['sent' => true])->assertRedirect('/ics');

        $record = IcsRecord::query()->sole();
        expect($record->trooper_id)->toBe($this->newbie->id)
            ->and($record->unit_id)->toBe($this->section->id)
            ->and($record->sent_at->toIso8601String())->toBe('2026-12-06T12:00:00+00:00')
            ->and(AuditLogEntry::query()->where('action', 'ics.marked_sent')->sole()->details['subject'])->toBe('ICS for PVT Reyes.M, 1/1/B/2-7');

        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page
            ->where('counts.sent', 1)
            ->where('troopers.1.id', $this->newbie->id)
            ->where('troopers.1.sent.at', '2026-12-06T12:00:00+00:00')
            ->where('troopers.1.sent.by', $this->sl->username));

        // Marking again keeps the first mark and logs nothing.
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}", ['sent' => true])->assertRedirect();
        expect(AuditLogEntry::query()->where('action', 'ics.marked_sent')->count())->toBe(1);

        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}", ['sent' => false])->assertRedirect();
        expect(IcsRecord::query()->count())->toBe(0)
            ->and(AuditLogEntry::query()->where('action', 'ics.unmarked')->count())->toBe(1);
    });

    it('refuses another section\'s leader, and a trooper who is not in the section', function () {
        $this->actingAs($this->otherSl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}", ['sent' => true])->assertForbidden();

        $stranger = Trooper::factory()->create(['primary_section_id' => $this->other->id]);
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$stranger->id}", ['sent' => true])->assertSessionHasErrors('ics');

        expect(IcsRecord::query()->count())->toBe(0)->and(AuditLogEntry::query()->where('action', 'like', 'ics.%')->count())->toBe(0);
    });

    it('marks on a section only', function () {
        $this->actingAs($this->co)->post("/ics/{$this->platoon->id}/troopers/{$this->newbie->id}", ['sent' => true])->assertSessionHasErrors('ics');
    });

    it('asks a trooper who moves to another section for that section\'s ICS', function () {
        IcsRecord::query()->create(['trooper_id' => $this->newbie->id, 'unit_id' => $this->section->id, 'sent_at' => '2026-12-02 10:00:00']);
        $this->newbie->forceFill(['primary_section_id' => $this->other->id])->save();

        icsPage($this, $this->otherSl)->assertInertia(fn (Assert $page) => $page->where('troopers.0.id', $this->newbie->id)->where('troopers.0.sent', null));
    });
});

describe('saving the message', function () {
    it('saves the section\'s own message, audited, and an unchanged save logs nothing', function () {
        $this->actingAs($this->sl)->from('/ics')->put("/ics/templates/{$this->section->id}", ['body' => "Hi {{display_name}}\r\n\n"])->assertRedirect('/ics');
        $this->actingAs($this->sl)->put("/ics/templates/{$this->section->id}", ['body' => 'Hi {{display_name}}'])->assertRedirect();

        expect(IcsTemplate::query()->sole()->body)->toBe('Hi {{display_name}}')
            ->and(AuditLogEntry::query()->where('action', 'ics.template_saved')->sole()->details['subject'])->toBe('ICS message of 1/1/B/2-7');
    });

    it('lets the CO write one for the whole company, and the section leader not', function () {
        $this->actingAs($this->co)->put("/ics/templates/{$this->company->id}", ['body' => 'Welcome to Bravo'])->assertRedirect();
        $this->actingAs($this->sl)->put("/ics/templates/{$this->company->id}", ['body' => 'Mine now'])->assertForbidden();

        expect(IcsTemplate::query()->sole()->body)->toBe('Welcome to Bravo');
    });

    it('refuses an empty message and an unknown code, naming the codes it knows', function () {
        $this->actingAs($this->sl)->put("/ics/templates/{$this->section->id}", ['body' => '   '])->assertSessionHasErrors('body');
        $this->actingAs($this->sl)->put("/ics/templates/{$this->section->id}", ['body' => 'Hi {{nmae}}'])
            ->assertSessionHasErrors(['body' => 'There is no code {{nmae}}. Use one of: {{display_name}}, {{name}}, {{rank}}, {{rank_short}}, {{unit}}, {{unit_name}}, {{nickname}}, {{sender}}.']);

        expect(IcsTemplate::query()->count())->toBe(0);
    });

    it('removes the section\'s own message so it uses the one above it again, audited', function () {
        IcsTemplate::query()->create(['unit_id' => $this->section->id, 'body' => 'Own']);

        $this->actingAs($this->sl)->put("/ics/templates/{$this->section->id}", ['remove' => true])->assertRedirect();

        expect(IcsTemplate::query()->count())->toBe(0)
            ->and(AuditLogEntry::query()->where('action', 'ics.template_removed')->count())->toBe(1);
    });
});
