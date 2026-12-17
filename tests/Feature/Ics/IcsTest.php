<?php

use App\Models\ArtifactType;
use App\Models\AuditLogEntry;
use App\Models\IcsRecord;
use App\Models\PlacementSource;
use App\Models\SectionPracticeSlot;
use App\Models\Template;
use App\Models\Trooper;
use App\Models\TrooperPlacement;
use App\Models\TrooperStatus;
use App\Models\UnitTemplateChoice;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\TemplateVersionRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Rollcall\IcsMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

// B/2-7 feedback (CPT Swanson, 29OCT26): a standard ICS message a section sends a trooper who has just joined, and
// tracking of who was sent it. The portal never sends it: the leader sends it on the forum and marks the trooper sent.
// 06DEC26: the messages are templates like the roll call's, in three kinds (new trooper, re-enlistment, incoming
// transfer), and each trooper gets the kind that matches how they arrived. Every change is audited.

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
            ->where('messages', fn ($messages) => collect($messages)->pluck('type')->all() === ['ics_new_trooper', 'ics_reenlistment', 'ics_transfer'])
            ->where('messages.0.name', 'Regiment default')
            ->where('messages.0.source', 'default')
            ->where('messages.0.body', IcsMessage::STARTER)
            ->where('messages.1.body', IcsMessage::REENLISTMENT_STARTER)
            ->where('messages.2.body', IcsMessage::TRANSFER_STARTER)
            ->where('messages.0.count', 2)
            ->where('canPick', true)
            ->where('counts', ['total' => 2, 'sent' => 0, 'newWaiting' => 1])
            ->where('troopers.0.id', $this->newbie->id)
            ->where('troopers.0.isNew', true)
            ->where('troopers.0.joinedAt', '2026-12-01T06:00:00+00:00')
            ->where('troopers.0.type', 'ics_new_trooper')
            ->where('troopers.0.signal', 'placed')
            ->where('troopers.0.message', fn (string $text) => str_starts_with($text, "Hello PVT Reyes.M,\n\nWelcome to 1st Section (1/1/B/2-7)!") && str_ends_with($text, 'SGT Vasquez.R'))
            ->where('troopers.1.id', $this->veteran->id)
            ->where('troopers.1.isNew', false)
            ->where('troopers.1.joinedAt', null));
    });

    it("uses the company default, then the section's pick, and the pick's template opens in Templates", function () {
        $templates = app(TemplateVersionRepository::class);
        $company = $templates->createTemplate($this->company->id, ArtifactType::IcsNewTrooper, 'Bravo ICS', 'Company says hi {{name}} of {{nickname}}', $this->co->id);

        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.name', 'Bravo ICS')
            ->where('messages.0.source', 'company')
            ->where('messages.0.edit', route('settings.templates', ['type' => 'ics_new_trooper', 'company' => $this->company->id, 'template' => $company->id]))
            ->where('messages.1.source', 'default')
            ->where('troopers.0.message', 'Company says hi Reyes.M of Raiders'));

        $own = $templates->createTemplate($this->section->id, ArtifactType::IcsNewTrooper, 'Hammer ICS', 'Section says hi {{display_name}}', $this->sl->id);
        $this->actingAs($this->sl)->from('/ics')->post("/ics/{$this->section->id}/templates", ['type' => 'ics_new_trooper', 'template_id' => $own->id])->assertRedirect('/ics');

        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.source', 'picked')
            ->where('messages.0.picker.picked', $own->id)
            ->where('troopers.0.message', 'Section says hi PVT Reyes.M'));
        expect(AuditLogEntry::query()->where('action', 'template.picked')->count())->toBe(1);

        // Back to the company's.
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/templates", ['type' => 'ics_new_trooper', 'template_id' => null])->assertRedirect();
        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page->where('messages.0.source', 'company'));
    });

    it("refuses a pick by another section's leader, of a template the section may not use, or of a kind that is no ICS", function () {
        $other = app(TemplateVersionRepository::class)->createTemplate($this->other->id, ArtifactType::IcsNewTrooper, 'Theirs', 'Hi', $this->otherSl->id);
        $rollcall = app(TemplateVersionRepository::class)->regimentDefault(ArtifactType::RollcallBbcode);

        $this->actingAs($this->otherSl)->post("/ics/{$this->section->id}/templates", ['type' => 'ics_new_trooper', 'template_id' => null])->assertForbidden();
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/templates", ['type' => 'ics_new_trooper', 'template_id' => $other->id])->assertSessionHasErrors('template');
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/templates", ['type' => 'ics_new_trooper', 'template_id' => $rollcall->id])->assertSessionHasErrors('template');
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/templates", ['type' => 'rollcall_bbcode', 'template_id' => $rollcall->id])->assertSessionHasErrors('type');

        expect(UnitTemplateChoice::query()->where('unit_id', $this->section->id)->count())->toBe(0);
    });

    it('answers 404 for a section outside the viewer\'s scope', function () {
        icsPage($this, $this->otherSl, $this->section->id)->assertNotFound();
    });

    it('leaves empty sections out of the picker, groups the rest by company and opens on one with troopers', function () {
        app(UnitRepository::class)->create(UnitType::Section, '3rd Section', '3/1/B/2-7', $this->platoon->id);

        icsPage($this, $this->co)->assertInertia(fn (Assert $page) => $page
            ->where('sections', fn ($sections) => ! collect($sections)->contains('designation', '3/1/B/2-7')
                && collect($sections)->firstWhere('designation', '1/1/B/2-7')['company'] === 'Bravo Company B/2-7')
            ->where('section.designation', '1/1/B/2-7'));
    });

    it('fills the practice slot, the chain of command and the patch codes for the section', function () {
        SectionPracticeSlot::query()->create(['section_id' => $this->section->id, 'weekday' => 4, 'start_minute' => 120]);
        app(TemplateVersionRepository::class)->createTemplate($this->company->id, ArtifactType::IcsNewTrooper, 'Bravo ICS', "{{patch}}Practice {{sptime}}\n{{coc}}", $this->co->id);

        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page
            ->where('troopers.0.message', fn (string $text) => str_starts_with($text, "Practice Thursdays 0200Z\nAssistant Section Leader: ")
                && str_contains($text, 'Section Leader: ')
                && ! str_contains($text, '{{')));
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

describe('two leaders at once (07DEC26)', function () {
    it("shows the other leaders who started on a trooper's message, by roster name, and that it was you to the one who did", function () {
        $this->actingAs($this->sl)->from('/ics')->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/started")->assertRedirect('/ics');

        icsPage($this, $this->co, $this->section->id)->assertInertia(fn (Assert $page) => $page
            ->where('troopers.0.id', $this->newbie->id)
            ->where('troopers.0.started.at', '2026-12-06T12:00:00+00:00')
            ->where('troopers.0.started.byName', 'SGT Vasquez.R')
            ->where('troopers.0.started.byYou', false)
            ->where('troopers.1.started', null)
            ->where('startedMinutes', 30));
        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page->where('troopers.0.started.byYou', true));

        // Not audited: it is the page's own note.
        expect(AuditLogEntry::query()->where('action', 'like', 'ics.%')->count())->toBe(0);
    });

    it('moves the note to the newest leader, drops it after 30 minutes, and stops noting once the trooper is marked', function () {
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/started");
        CarbonImmutable::setTestNow('2026-12-06 12:10:00');
        $this->actingAs($this->co)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/started");
        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page->where('troopers.0.started.byYou', false)->where('troopers.0.started.at', '2026-12-06T12:10:00+00:00'));

        CarbonImmutable::setTestNow('2026-12-06 12:41:00');
        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page->where('troopers.0.started', null));

        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}", ['sent' => true]);
        $this->actingAs($this->co)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/started")->assertRedirect();
        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page->where('troopers.1.id', $this->newbie->id)->where('troopers.1.started', null));
    });

    it("refuses a note from another section's leader, and for a trooper who is not in the section", function () {
        $this->actingAs($this->otherSl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/started")->assertForbidden();
        $stranger = Trooper::factory()->create(['primary_section_id' => $this->other->id]);
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$stranger->id}/started")->assertSessionHasErrors('ics');

        expect(DB::table('ics_starts')->count())->toBe(0);
    });

    it('refuses a second leader marking a trooper sent after the first, saying who did and when', function () {
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}", ['sent' => true]);

        $this->actingAs($this->co)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}", ['sent' => true])
            ->assertSessionHasErrors(['ics' => "SGT Vasquez.R already marked this trooper sent on 06DEC26 12\u{200A}00Z. The list now shows it."]);

        expect(IcsRecord::query()->sole()->sent_by)->toBe($this->sl->id)
            ->and(AuditLogEntry::query()->where('action', 'ics.marked_sent')->count())->toBe(1);
        icsPage($this, $this->co, $this->section->id)->assertInertia(fn (Assert $page) => $page->where('troopers.1.sent.byName', 'SGT Vasquez.R'));
    });
});

describe('how a trooper arrived', function () {
    it('sends a re-enlisted trooper the re-enlistment message and a transfer the transfer message, saying where from', function () {
        $returner = Trooper::factory()->create(['username' => 'Back.A', 'rank_short' => 'SPC', 'primary_section_id' => $this->section->id, 'returned_at' => '2026-12-03 08:00:00']);
        TrooperPlacement::query()->create(['trooper_id' => $returner->id, 'unit_id' => $this->other->id, 'placed_from' => '2026-01-01 00:00:00', 'placed_until' => '2026-05-01 00:00:00', 'source' => PlacementSource::Sync->value]);
        TrooperPlacement::query()->create(['trooper_id' => $returner->id, 'unit_id' => $this->section->id, 'placed_from' => '2026-12-03 09:00:00', 'source' => PlacementSource::Sync->value]);
        $mover = Trooper::factory()->create(['username' => 'Moved.B', 'rank_short' => 'PFC', 'primary_section_id' => $this->section->id]);
        TrooperPlacement::query()->create(['trooper_id' => $mover->id, 'unit_id' => $this->other->id, 'placed_from' => '2026-10-01 00:00:00', 'placed_until' => '2026-12-02 10:00:00', 'source' => PlacementSource::Sync->value]);
        TrooperPlacement::query()->create(['trooper_id' => $mover->id, 'unit_id' => $this->section->id, 'placed_from' => '2026-12-02 10:00:00', 'source' => PlacementSource::Sync->value]);

        $rows = fn ($page) => collect($page->toArray()['props']['troopers'])->keyBy('id');

        icsPage($this, $this->sl)->assertInertia(function (Assert $page) use ($rows, $returner, $mover) {
            $byId = $rows($page);
            expect($byId[$returner->id])->toMatchArray(['type' => 'ics_reenlistment', 'signal' => 'returned', 'joinedAt' => '2026-12-03T08:00:00+00:00', 'from' => null, 'isNew' => true])
                ->and($byId[$returner->id]['message'])->toStartWith('Welcome back, SPC Back.A!')
                ->and($byId[$mover->id])->toMatchArray(['type' => 'ics_transfer', 'signal' => 'moved', 'joinedAt' => '2026-12-02T10:00:00+00:00', 'from' => '2/1/B/2-7'])
                ->and($byId[$mover->id]['message'])->toContain('Welcome to 1st Section (1/1/B/2-7) from 2/1/B/2-7!')
                ->and($byId[$this->newbie->id]['type'])->toBe('ics_new_trooper');

            return $page->where('messages.1.count', 1)->where('messages.2.count', 1);
        });
    });

    it('reads a return long before the move here as a transfer, and out and straight back as no transfer', function () {
        $this->newbie->forceFill(['returned_at' => '2026-03-01 00:00:00'])->save();
        TrooperPlacement::query()->where('trooper_id', $this->newbie->id)->delete();
        TrooperPlacement::query()->create(['trooper_id' => $this->newbie->id, 'unit_id' => $this->other->id, 'placed_from' => '2026-03-01 00:00:00', 'placed_until' => '2026-12-01 06:00:00', 'source' => PlacementSource::Sync->value]);
        TrooperPlacement::query()->create(['trooper_id' => $this->newbie->id, 'unit_id' => $this->section->id, 'placed_from' => '2026-12-01 06:00:00', 'source' => PlacementSource::Sync->value]);
        $bounced = Trooper::factory()->create(['primary_section_id' => $this->section->id]);
        TrooperPlacement::query()->create(['trooper_id' => $bounced->id, 'unit_id' => $this->section->id, 'placed_from' => '2026-11-01 00:00:00', 'placed_until' => '2026-11-20 00:00:00', 'source' => PlacementSource::Sync->value]);
        TrooperPlacement::query()->create(['trooper_id' => $bounced->id, 'unit_id' => $this->section->id, 'placed_from' => '2026-11-21 00:00:00', 'source' => PlacementSource::Sync->value]);

        icsPage($this, $this->sl)->assertInertia(function (Assert $page) use ($bounced) {
            $byId = collect($page->toArray()['props']['troopers'])->keyBy('id');
            expect($byId[$this->newbie->id]['type'])->toBe('ics_transfer')
                ->and($byId[$bounced->id]['type'])->toBe('ics_new_trooper');

            return $page;
        });
    });

    it('stamps a return when the roster sync sees a departed trooper serving again, and not for a move between serving standings', function () {
        $troopers = app(TrooperRepository::class);
        $row = fn (Trooper $trooper, TrooperStatus $status) => ['cav_id' => $trooper->cav_id, 'rank' => null, 'mos' => null, 'tis' => null, 'tig' => null, 'status' => $status->value];
        // Gone for two days: back within a day would be a roster blip, not a return (#1020).
        CarbonImmutable::setTestNow('2026-12-04 12:00:00');
        $troopers->markDepartedExcept([$this->veteran->cav_id]);

        CarbonImmutable::setTestNow('2026-12-06 13:00:00');
        $troopers->upsertActive([$row($this->newbie, TrooperStatus::Combat), $row($this->veteran, TrooperStatus::Eloa)]);

        expect($this->newbie->refresh()->returned_at?->toIso8601String())->toBe('2026-12-06T13:00:00+00:00')
            ->and($this->newbie->departed_at)->toBeNull()
            ->and($this->veteran->refresh()->returned_at)->toBeNull();
    });
});

describe('a leader picking the kind (07DEC26)', function () {
    it('lets a leader pick which message a trooper gets, with where a transfer came from, audited, and go back to what the portal read', function () {
        $kind = fn (array $data) => $this->actingAs($this->sl)->from('/ics')->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/kind", $data);
        $row = function () {
            $found = null;
            icsPage($this, $this->sl)->assertInertia(function (Assert $page) use (&$found) {
                $found = collect($page->toArray()['props']['troopers'])->firstWhere('id', $this->newbie->id);

                return $page;
            });

            return $found;
        };

        $kind(['type' => 'ics_transfer', 'from_unit' => ' 1/1/A/1-7 '])->assertRedirect('/ics')->assertSessionHasNoErrors();

        expect($row())->toMatchArray(['type' => 'ics_transfer', 'signal' => 'picked', 'detected' => 'ics_new_trooper', 'from' => '1/1/A/1-7', 'joinedAt' => '2026-12-01T06:00:00+00:00'])
            ->and($row()['message'])->toContain('from 1/1/A/1-7!');
        $entry = AuditLogEntry::query()->where('action', 'ics.kind_set')->sole();
        expect($entry->details['subject'])->toBe('ICS kind for PVT Reyes.M, 1/1/B/2-7');

        // The same pick again logs nothing; another kind drops where from, and logs again.
        $kind(['type' => 'ics_transfer', 'from_unit' => '1/1/A/1-7']);
        expect(AuditLogEntry::query()->where('action', 'ics.kind_set')->count())->toBe(1);
        $kind(['type' => 'ics_reenlistment', 'from_unit' => '1/1/A/1-7']);
        expect($row())->toMatchArray(['type' => 'ics_reenlistment', 'from' => null])
            ->and(AuditLogEntry::query()->where('action', 'ics.kind_set')->count())->toBe(2);

        $kind(['type' => null])->assertSessionHasNoErrors();
        expect($row())->toMatchArray(['type' => 'ics_new_trooper', 'signal' => 'placed'])
            ->and(AuditLogEntry::query()->where('action', 'ics.kind_cleared')->count())->toBe(1);
        $kind(['type' => null]);
        expect(AuditLogEntry::query()->where('action', 'ics.kind_cleared')->count())->toBe(1);
    });

    it("refuses another section's leader, a trooper who is not in the section, and a kind that is no ICS", function () {
        $this->actingAs($this->otherSl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/kind", ['type' => 'ics_transfer'])->assertForbidden();

        $stranger = Trooper::factory()->create(['primary_section_id' => $this->other->id]);
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$stranger->id}/kind", ['type' => 'ics_transfer'])->assertSessionHasErrors('ics');
        $this->actingAs($this->sl)->post("/ics/{$this->section->id}/troopers/{$this->newbie->id}/kind", ['type' => 'rollcall_bbcode'])->assertSessionHasErrors('type');

        expect(AuditLogEntry::query()->where('action', 'like', 'ics.kind%')->count())->toBe(0);
    });
});

describe('the ICS templates', function () {
    it('opens on its own tab with the codes, the starter of the kind and only templates of that kind', function () {
        $this->actingAs($this->co)->get('/settings/templates?type=ics_transfer')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Settings/Templates')
            ->where('artifactType.value', 'ics_transfer')
            ->where('artifactType.kind', 'ics')
            ->where('codes', IcsMessage::CODES)
            ->where('starter', IcsMessage::TRANSFER_STARTER)
            ->where('maxBodyLength', IcsMessage::MAX_LENGTH)
            ->where('previewSections', [])
            ->has('templates', 1)
            ->where('templates.0.isRegimentDefault', true)
            ->where('active.body', IcsMessage::TRANSFER_STARTER));

        $this->actingAs($this->co)->get('/settings/templates?type=nope')->assertNotFound();
        $this->actingAs($this->co)->get('/settings/templates')->assertInertia(fn (Assert $page) => $page
            ->where('artifactType.kind', 'rollcall')
            ->where('templates', fn ($templates) => collect($templates)->every(fn ($template) => ! str_contains((string) $template['name'], 'ICS'))));
    });

    it('lets the CO add the company its own ICS of a kind, audited, and back on that tab', function () {
        $this->actingAs($this->co)->post('/settings/templates/new', [
            'company_id' => $this->company->id, 'type' => 'ics_reenlistment', 'name' => 'Bravo welcome back', 'body' => 'Welcome back {{display_name}}', 'reason' => 'Our own',
        ])->assertRedirect()->assertRedirectContains('type=ics_reenlistment');

        $template = Template::query()->where('name', 'Bravo welcome back')->sole();
        expect($template->artifact_type)->toBe(ArtifactType::IcsReenlistment)
            ->and(AuditLogEntry::query()->where('action', 'template.created')->sole()->details['subject'])->toBe('Template "Bravo welcome back" of B/2-7 (ICS for a re-enlistment)');

        // It is the company default of its kind only: the roll call and the other ICS kinds are as they were.
        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.source', 'default')
            ->where('messages.1.name', 'Bravo welcome back')
            ->where('messages.1.source', 'company'));
    });

    it("refuses a code the ICS has not, in the words the editor uses, and a section leader writing the company's", function () {
        $this->actingAs($this->co)->post('/settings/templates/new', [
            'company_id' => $this->company->id, 'type' => 'ics_new_trooper', 'name' => 'Bad', 'body' => 'Hi {{week}}', 'reason' => 'x',
        ])->assertSessionHasErrors(['body' => 'There is no code {{week}}. Use one of: {{display_name}}, {{name}}, {{rank}}, {{rank_short}}, {{unit}}, {{unit_name}}, {{nickname}}, {{sender}}, {{from_unit}}, {{sptime}}, {{coc}}, {{coc_levels}}, {{patch}}, {{airframe}}, {{vehicle}}.']);

        $this->actingAs($this->sl)->post('/settings/templates/new', [
            'company_id' => $this->company->id, 'type' => 'ics_new_trooper', 'name' => 'Mine', 'body' => 'Hi', 'reason' => 'x',
        ])->assertForbidden();

        // The section's own is the section leader's to write.
        $this->actingAs($this->sl)->post('/settings/templates/new', [
            'section_id' => $this->section->id, 'type' => 'ics_new_trooper', 'name' => 'Hammer', 'body' => 'Hi {{display_name}}', 'reason' => 'x',
        ])->assertRedirectContains('section='.$this->section->id);

        expect(Template::query()->whereIn('name', ['Bad', 'Mine'])->count())->toBe(0)
            ->and(Template::query()->where('name', 'Hammer')->sole()->artifact_type)->toBe(ArtifactType::IcsNewTrooper);
    });

    it('moves a message saved on the old ICS page into the templates, and drops the old table', function () {
        Schema::create('ics_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id');
            $table->text('body');
            $table->foreignId('updated_by')->nullable();
            $table->timestamps();
        });
        DB::table('ics_templates')->insert([
            ['unit_id' => $this->section->id, 'body' => 'Section {{name}}', 'updated_by' => $this->sl->id, 'created_at' => now(), 'updated_at' => now()],
            ['unit_id' => $this->platoon->id, 'body' => 'Platoon {{name}}', 'updated_by' => $this->co->id, 'created_at' => now(), 'updated_at' => now()],
            ['unit_id' => $this->battalion->id, 'body' => 'Battalion {{name}}', 'updated_by' => $this->co->id, 'created_at' => now(), 'updated_at' => now()],
            ['unit_id' => $this->regiment->id, 'body' => 'Regiment {{name}}', 'updated_by' => $this->co->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        (require database_path('migrations/2026_12_07_100100_move_ics_messages_into_templates.php'))->up();

        $templates = app(TemplateVersionRepository::class);
        expect(Schema::hasTable('ics_templates'))->toBeFalse()
            ->and($templates->regimentDefault(ArtifactType::IcsNewTrooper)->activeVersion->body)->toBe('Regiment {{name}}')
            ->and($templates->templatesOf($this->company->id, ArtifactType::IcsNewTrooper)->sole()->activeVersion->body)->toBe('Battalion {{name}}')
            ->and($templates->choiceFor($this->section->id, ArtifactType::IcsNewTrooper)->template->activeVersion->body)->toBe('Section {{name}}')
            // The platoon's went to its other section, which had none nearer; the section with its own kept that.
            ->and($templates->choiceFor($this->other->id, ArtifactType::IcsNewTrooper)->template->activeVersion->body)->toBe('Platoon {{name}}');

        icsPage($this, $this->sl)->assertInertia(fn (Assert $page) => $page->where('troopers.0.message', 'Section Reyes.M'));
        icsPage($this, $this->otherSl)->assertInertia(fn (Assert $page) => $page->where('messages.0.source', 'picked')->where('messages.0.name', 'Platoon ICS'));
    });
});
