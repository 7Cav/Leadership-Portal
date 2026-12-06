<?php

use App\Models\AuditLogEntry;
use App\Models\RoadmapEpic;
use App\Models\RoadmapItem;
use App\Models\RoadmapStatus;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

// The roadmap board: everyone reads it and suggests topics; Admins schedule topics in months and write the epics. Every
// write is audited.

beforeEach(function () {
    Carbon::setTestNow('2026-12-06 12:00:00');

    $regiment = app(UnitRepository::class)->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->section = app(UnitRepository::class)->create(UnitType::Section, '1st Section', '1/1/A/1-7', $regiment->id);

    $serving = function (int $cavId, string $username) {
        Trooper::factory()->create(['cav_id' => $cavId, 'status' => TrooperStatus::Combat]);

        return User::factory()->create(['cav_id' => $cavId, 'username' => $username]);
    };
    $this->member = $serving(801, 'Pike.S');
    $this->other = $serving(802, 'Rook.T');
    $this->admin = User::factory()->admin()->create(['username' => 'Hale.S']);

    // The migrations seed a starting board; each test starts from an empty one.
    RoadmapItem::query()->delete();
    RoadmapEpic::query()->delete();
});

afterEach(fn () => Carbon::setTestNow());

function suggestTopic(User $by, array $data = []): RoadmapItem
{
    test()->actingAs($by)->post('/roadmap/topics', ['title' => 'Faster roll call', ...$data])->assertRedirect('/roadmap')->assertSessionHasNoErrors();

    return RoadmapItem::query()->latest('id')->firstOrFail();
}

/** @return list<string> titles in `$month`'s column, top to bottom */
function roadmapColumn(?string $month): array
{
    return RoadmapItem::query()->when($month === null, fn ($q) => $q->whereNull('month'), fn ($q) => $q->where('month', $month))
        ->orderBy('position')->pluck('title')->all();
}

it('seeds a starting board once, as big features: planned work, the test feedback and last month', function () {
    $seed = require database_path('migrations/2026_12_06_100100_seed_roadmap.php');
    $seed->up();

    expect(RoadmapEpic::query()->where('title', 'Leader feedback from the C/ACD test')->value('starts_month'))->toBe('2026-12')
        ->and(RoadmapItem::query()->where('issue_number', 178)->first())->month->toBeNull()->status->toBe(RoadmapStatus::Planned)
        ->and(RoadmapItem::query()->where('month', '2026-12')->where('status', RoadmapStatus::InProgress->value)->count())->toBeGreaterThan(0)
        ->and(RoadmapItem::query()->whereNull('month')->orderBy('position')->pluck('position')->all())->toBe(range(0, RoadmapItem::query()->whereNull('month')->count() - 1));

    $count = RoadmapItem::query()->count();
    $seed->up();
    expect(RoadmapItem::query()->count())->toBe($count);
});

it('shows the board to everyone, with the Topics column first and the months from now to five ahead', function () {
    $epic = RoadmapEpic::query()->create(['title' => 'Discord', 'starts_month' => '2027-08']);
    suggestTopic($this->member, ['title' => 'An idea']);
    $this->actingAs($this->admin)->post('/roadmap/topics', ['title' => 'Last month', 'month' => '2026-11', 'status' => 'done'])->assertRedirect();

    $this->actingAs($this->member)->get('/roadmap')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Roadmap')
        ->where('canAdd', true)
        ->where('canManage', false)
        ->where('currentMonth', '2026-12')
        // From the earliest month used to the epic's start, which is past five months ahead.
        ->where('months', ['2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06', '2027-07', '2027-08'])
        ->where('items.0.title', 'An idea')
        ->where('items.0.month', null)
        ->where('items.0.status', 'idea')
        ->where('items.0.author', 'Pike.S')
        ->where('items.0.canChange', true)
        ->where('items.1.title', 'Last month')
        ->where('items.1.canChange', false)
        ->where('epics.0.id', $epic->id));

    $this->actingAs($this->admin)->get('/roadmap')->assertInertia(fn (Assert $page) => $page
        ->where('canManage', true)
        ->where('items.1.canChange', true));
});

it('puts anyone\'s suggestion in Topics as an idea, whatever month or status they send, and audits it', function () {
    $item = suggestTopic($this->member, ['title' => '  Show   leave on Home ', 'details' => ' Why ', 'month' => '2027-01', 'status' => 'done', 'issue_number' => 12]);

    expect($item)->title->toBe('Show leave on Home')->details->toBe('Why')->month->toBeNull()
        ->status->toBe(RoadmapStatus::Idea)->issue_number->toBe(12)->created_by->toBe($this->member->id)
        ->and(AuditLogEntry::query()->where('action', 'roadmap.topic_created')->count())->toBe(1);
});

it('lets the one who suggested an idea edit or remove it until an Admin takes it up, and nobody else but an Admin', function () {
    $item = suggestTopic($this->member);

    $this->actingAs($this->other)->patch("/roadmap/topics/{$item->id}", ['title' => 'Mine now'])->assertForbidden();
    $this->actingAs($this->other)->delete("/roadmap/topics/{$item->id}")->assertForbidden();

    $this->actingAs($this->member)->patch("/roadmap/topics/{$item->id}", ['title' => 'Faster roll call posts', 'status' => 'done'])->assertRedirect('/roadmap');
    expect($item->fresh())->title->toBe('Faster roll call posts')->status->toBe(RoadmapStatus::Idea);

    $this->actingAs($this->admin)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0])->assertRedirect('/roadmap');
    $this->actingAs($this->member)->patch("/roadmap/topics/{$item->id}", ['title' => 'Back to mine'])->assertForbidden();
    $this->actingAs($this->member)->delete("/roadmap/topics/{$item->id}")->assertForbidden();

    $this->actingAs($this->admin)->delete("/roadmap/topics/{$item->id}", ['reason' => 'Done elsewhere'])->assertRedirect('/roadmap');
    expect(RoadmapItem::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'roadmap.topic_deleted')->value('reason'))->toBe('Done elsewhere');
});

it('lets an Admin drag a topic into a month, planning an idea, and reorder a column, renumbering both columns', function () {
    $a = suggestTopic($this->member, ['title' => 'A']);
    $b = suggestTopic($this->member, ['title' => 'B']);
    $c = suggestTopic($this->member, ['title' => 'C']);

    $this->actingAs($this->admin)->post("/roadmap/topics/{$b->id}/move", ['month' => '2027-01', 'index' => 0])->assertRedirect('/roadmap');
    expect($b->fresh())->month->toBe('2027-01')->status->toBe(RoadmapStatus::Planned)
        ->and(roadmapColumn(null))->toBe(['A', 'C'])
        ->and(RoadmapItem::query()->whereNull('month')->orderBy('position')->pluck('position')->all())->toBe([0, 1]);

    $this->actingAs($this->admin)->post("/roadmap/topics/{$c->id}/move", ['month' => '2027-01', 'index' => 0]);
    $this->actingAs($this->admin)->post("/roadmap/topics/{$a->id}/move", ['month' => '2027-01', 'index' => 99]);
    expect(roadmapColumn('2027-01'))->toBe(['C', 'B', 'A'])->and(roadmapColumn(null))->toBe([]);

    $this->actingAs($this->admin)->post("/roadmap/topics/{$a->id}/move", ['month' => '2027-01', 'index' => 1]);
    expect(roadmapColumn('2027-01'))->toBe(['C', 'A', 'B'])
        ->and(AuditLogEntry::query()->where('action', 'roadmap.topic_moved')->count())->toBe(4);

    // Back to Topics keeps it planned: it was taken up.
    $this->actingAs($this->admin)->post("/roadmap/topics/{$a->id}/move", ['month' => null, 'index' => 0]);
    expect($a->fresh())->month->toBeNull()->status->toBe(RoadmapStatus::Planned);
});

it('writes nothing for a move to where the topic already is', function () {
    $item = suggestTopic($this->member);

    $this->actingAs($this->admin)->post("/roadmap/topics/{$item->id}/move", ['month' => null, 'index' => 0])->assertRedirect('/roadmap');

    expect(AuditLogEntry::query()->where('action', 'roadmap.topic_moved')->count())->toBe(0);
});

it('refuses a move to anyone but an Admin, and a month that is not YYYY-MM', function () {
    $item = suggestTopic($this->member);

    $this->actingAs($this->member)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0])->assertForbidden();
    $this->actingAs($this->admin)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-13', 'index' => 0])->assertSessionHasErrors('month');

    expect($item->fresh()->month)->toBeNull();
});

it('lets only an Admin write epics, and removing one keeps its topics without an epic', function () {
    $this->actingAs($this->member)->post('/roadmap/epics', ['title' => 'Discord'])->assertForbidden();

    $this->actingAs($this->admin)->post('/roadmap/epics', ['title' => 'Discord', 'starts_month' => '2027-01', 'issue_number' => 777])->assertRedirect('/roadmap');
    $epic = RoadmapEpic::query()->firstOrFail();
    expect($epic)->starts_month->toBe('2027-01')->issue_number->toBe(777);

    $item = suggestTopic($this->member, ['epic_id' => $epic->id]);
    expect($item->epic_id)->toBe($epic->id);

    $this->actingAs($this->admin)->patch("/roadmap/epics/{$epic->id}", ['title' => 'Discord bot', 'starts_month' => '2027-02'])->assertRedirect('/roadmap');
    expect($epic->fresh())->title->toBe('Discord bot')->starts_month->toBe('2027-02');

    $this->actingAs($this->member)->delete("/roadmap/epics/{$epic->id}")->assertForbidden();
    $this->actingAs($this->admin)->delete("/roadmap/epics/{$epic->id}")->assertRedirect('/roadmap');

    expect(RoadmapEpic::query()->count())->toBe(0)
        ->and($item->fresh()->epic_id)->toBeNull()
        ->and(AuditLogEntry::query()->where('action', 'like', 'roadmap.epic_%')->count())->toBe(3);
});

it('refuses a topic with no title, too long a title, or an epic that does not exist', function (array $data, string $field) {
    $this->actingAs($this->member)->post('/roadmap/topics', $data)->assertSessionHasErrors($field);

    expect(RoadmapItem::query()->count())->toBe(0);
})->with([
    'no title' => [['title' => '   '], 'title'],
    'long title' => [['title' => str_repeat('a', 121)], 'title'],
    'no such epic' => [['title' => 'A', 'epic_id' => 999999], 'title'],
]);

it('refuses writes while an Admin acts as someone, and during a view-as preview', function () {
    $item = suggestTopic($this->member);

    $this->actingAs($this->admin)->post('/act-as', ['kind' => 'user', 'id' => $this->member->id])->assertRedirect('/home');
    $this->actingAs($this->admin)->post('/roadmap/topics', ['title' => 'As Pike'])->assertForbidden();
    $this->actingAs($this->admin)->patch("/roadmap/topics/{$item->id}", ['title' => 'As Pike'])->assertForbidden();
    $this->actingAs($this->admin)->get('/roadmap')->assertInertia(fn (Assert $page) => $page->where('canAdd', false)->where('canManage', false));
    $this->actingAs($this->admin)->delete('/act-as')->assertRedirect();

    $this->actingAs($this->admin)->post('/view-as', ['kind' => 'unit', 'id' => $this->section->id])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0])->assertForbidden();

    expect(RoadmapItem::query()->count())->toBe(1)->and($item->fresh()->title)->toBe('Faster roll call');
});
