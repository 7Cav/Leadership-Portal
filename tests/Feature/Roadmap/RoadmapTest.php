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

// The roadmap board: the roadmap editors keep it, S6 HQ adds topics, Admins read along (while `roadmap_open_to_admins`
// is on), and nobody else opens it. Every write is audited.

beforeEach(function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    config(['portal.roadmap_editors' => [8873, 6366], 'portal.roadmap_contributor_billets' => ['S6 1IC', 'S6 2IC']]);

    $regiment = app(UnitRepository::class)->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->section = app(UnitRepository::class)->create(UnitType::Section, '1st Section', '1/1/A/1-7', $regiment->id);

    $serving = function (int $cavId, string $username, string $billet = 'Squad Leader', ?int $forumUserId = null) {
        $trooper = Trooper::factory()->create(['cav_id' => $cavId, 'status' => TrooperStatus::Combat, 'billet' => $billet, ...($forumUserId === null ? [] : ['forum_user_id' => $forumUserId])]);

        return User::factory()->create(['cav_id' => $cavId, 'username' => $username, 'forum_user_id' => $trooper->forum_user_id]);
    };
    // An editor is matched by forum user id.
    $this->editor = $serving(801, 'Grayson.J', forumUserId: 8873);
    $this->s6 = $serving(802, 'Rook.T', 's6 2ic');
    $this->leader = $serving(803, 'Pike.S');
    $this->admin = User::factory()->admin()->create(['username' => 'Hale.S']);

    // The migrations seed a starting board; each test starts from an empty one.
    RoadmapItem::query()->delete();
    RoadmapEpic::query()->delete();
});

afterEach(fn () => Carbon::setTestNow());

function addRoadmapTopic(User $by, array $data = []): RoadmapItem
{
    test()->actingAs($by)->post('/roadmap/topics', ['title' => 'S2 reports', ...$data])->assertRedirect('/roadmap')->assertSessionHasNoErrors();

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
        ->and(RoadmapItem::query()->where('month', '2026-12')->where('status', RoadmapStatus::Finished->value)->count())->toBeGreaterThan(0)
        ->and(RoadmapItem::query()->whereNull('month')->orderBy('position')->pluck('position')->all())->toBe(range(0, RoadmapItem::query()->whereNull('month')->count() - 1));

    $count = RoadmapItem::query()->count();
    $seed->up();
    expect(RoadmapItem::query()->count())->toBe($count);
});

it('opens the board to Admins, the editors and S6 HQ only, each with what they may do', function () {
    $this->actingAs($this->leader)->get('/roadmap')->assertForbidden();

    $this->actingAs($this->admin)->get('/roadmap')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Roadmap')->where('canAdd', false)->where('canManage', false));

    $this->actingAs($this->s6)->get('/roadmap')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canAdd', true)->where('canManage', false));
    $this->actingAs($this->editor)->get('/roadmap')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canAdd', true)->where('canManage', true));
});

it('knows an editor by forum user id, so another account named Grayson.J is not one', function () {
    // A serving trooper on another forum account, under the editor's name.
    Trooper::factory()->create(['cav_id' => 804, 'status' => TrooperStatus::Combat, 'billet' => 'Squad Leader', 'forum_user_id' => 4242]);
    $lookalike = User::factory()->create(['cav_id' => 804, 'username' => 'Grayson.J', 'forum_user_id' => 4242]);

    $this->actingAs($lookalike)->get('/roadmap')->assertForbidden();
    $this->actingAs($lookalike)->post('/roadmap/epics', ['title' => 'S2 addition'])->assertForbidden();

    expect(RoadmapEpic::query()->count())->toBe(0);
});

it('writes one audit entry for each change to the board, naming the topic or epic', function () {
    $this->actingAs($this->editor)->post('/roadmap/epics', ['title' => 'S2 addition'])->assertRedirect('/roadmap');
    $epic = RoadmapEpic::query()->sole();
    $item = addRoadmapTopic($this->s6, ['epic_id' => $epic->id]);

    $this->actingAs($this->editor)->patch("/roadmap/topics/{$item->id}", ['title' => 'S2 weekly reports', 'status' => 'planned', 'epic_id' => $epic->id]);
    $this->actingAs($this->editor)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0]);
    $this->actingAs($this->editor)->patch("/roadmap/epics/{$epic->id}", ['title' => 'S2', 'starts_month' => '2027-01']);
    $this->actingAs($this->editor)->delete("/roadmap/topics/{$item->id}", ['reason' => 'Done elsewhere']);
    $this->actingAs($this->editor)->delete("/roadmap/epics/{$epic->id}");

    $entries = AuditLogEntry::query()->where('action', 'like', 'roadmap.%')->orderBy('id')->get();

    expect($entries->pluck('action')->all())->toBe([
        'roadmap.epic_created',
        'roadmap.topic_created',
        'roadmap.topic_updated',
        'roadmap.topic_moved',
        'roadmap.epic_updated',
        'roadmap.topic_deleted',
        'roadmap.epic_deleted',
    ])
        ->and($entries->pluck('actor_id')->unique()->sort()->values()->all())->toBe(collect([$this->editor->id, $this->s6->id])->sort()->values()->all())
        ->and($entries->firstWhere('action', 'roadmap.topic_deleted')->reason)->toBe('Done elsewhere');
});

it('closes the board to Admins who are not editors or S6 HQ while roadmap_open_to_admins is off', function () {
    config(['portal.roadmap_open_to_admins' => false]);

    $this->actingAs($this->admin)->get('/roadmap')->assertForbidden();
    $this->actingAs($this->admin)->get('/home')->assertInertia(fn (Assert $page) => $page->where('canSeeRoadmap', false));
    $this->actingAs($this->s6)->get('/roadmap')->assertOk();
});

it('refuses the page and every write to anyone who may not see the board, before anything is read or written', function () {
    $item = addRoadmapTopic($this->editor, ['title' => 'Kept']);
    $this->actingAs($this->editor)->post('/roadmap/epics', ['title' => 'Kept epic'])->assertRedirect('/roadmap');
    $epic = RoadmapEpic::query()->sole();
    $as = $this->actingAs($this->leader);

    $as->get('/roadmap')->assertForbidden();
    $as->post('/roadmap/topics', ['title' => 'Mine'])->assertForbidden();
    $as->patch("/roadmap/topics/{$item->id}", ['title' => 'Mine'])->assertForbidden();
    $as->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0])->assertForbidden();
    $as->delete("/roadmap/topics/{$item->id}")->assertForbidden();
    $as->post('/roadmap/epics', ['title' => 'Mine'])->assertForbidden();
    $as->patch("/roadmap/epics/{$epic->id}", ['title' => 'Mine'])->assertForbidden();
    $as->delete("/roadmap/epics/{$epic->id}")->assertForbidden();
    // A topic or epic that does not exist is refused the same way, so the answer gives nothing away.
    $as->patch('/roadmap/topics/999999', ['title' => 'Mine'])->assertForbidden();

    expect(RoadmapItem::query()->pluck('title')->all())->toBe(['Kept'])
        ->and(RoadmapEpic::query()->pluck('title')->all())->toBe(['Kept epic'])
        ->and(AuditLogEntry::query()->where('actor_id', $this->leader->id)->where('action', 'like', 'roadmap.%')->count())->toBe(0);
});

it('refuses every write to an Admin who only reads along', function () {
    $item = addRoadmapTopic($this->editor, ['title' => 'Kept']);
    $this->actingAs($this->editor)->post('/roadmap/epics', ['title' => 'Kept epic'])->assertRedirect('/roadmap');
    $epic = RoadmapEpic::query()->sole();
    $as = $this->actingAs($this->admin);

    $as->post('/roadmap/topics', ['title' => 'Mine'])->assertForbidden();
    $as->patch("/roadmap/topics/{$item->id}", ['title' => 'Mine'])->assertForbidden();
    $as->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0])->assertForbidden();
    $as->delete("/roadmap/topics/{$item->id}")->assertForbidden();
    $as->post('/roadmap/epics', ['title' => 'Mine'])->assertForbidden();
    $as->patch("/roadmap/epics/{$epic->id}", ['title' => 'Mine'])->assertForbidden();
    $as->delete("/roadmap/epics/{$epic->id}")->assertForbidden();

    expect(RoadmapItem::query()->pluck('title')->all())->toBe(['Kept'])
        ->and(RoadmapEpic::query()->pluck('title')->all())->toBe(['Kept epic']);
});

it('hides the board while an Admin acts as someone, and during a view-as preview', function () {
    // An Admin who is also an editor: acting as someone, or previewing, the board is not theirs to see.
    config(['portal.roadmap_editors' => [8873, 6366, (int) $this->admin->forum_user_id]]);
    $this->actingAs($this->admin)->get('/roadmap')->assertOk();

    $this->actingAs($this->admin)->post('/act-as', ['kind' => 'user', 'id' => $this->editor->id])->assertRedirect('/home');
    $this->actingAs($this->admin)->get('/roadmap')->assertForbidden();
    $this->actingAs($this->admin)->get('/home')->assertInertia(fn (Assert $page) => $page->where('canSeeRoadmap', false));
    $this->actingAs($this->admin)->delete('/act-as')->assertRedirect();

    $this->actingAs($this->admin)->post('/view-as', ['kind' => 'unit', 'id' => $this->section->id])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get('/roadmap')->assertForbidden();
    $this->actingAs($this->admin)->get('/home')->assertInertia(fn (Assert $page) => $page->where('canSeeRoadmap', false));
});

it('shows Help > Roadmap in the sidebar to Admins, the editors and S6 HQ, and not to a section leader', function () {
    foreach (['editor' => true, 's6' => true, 'admin' => true, 'leader' => false] as $who => $sees) {
        $this->actingAs($this->{$who})->get('/home')->assertInertia(fn (Assert $page) => $page->where('canSeeRoadmap', $sees));
    }
});

it('lays the board out with Topics first and the months from now to five ahead', function () {
    $epic = RoadmapEpic::query()->create(['title' => 'Discord', 'starts_month' => '2027-08']);
    addRoadmapTopic($this->s6, ['title' => 'An idea']);
    addRoadmapTopic($this->editor, ['title' => 'Last month', 'month' => '2026-11', 'status' => 'live']);

    $this->actingAs($this->editor)->get('/roadmap')->assertInertia(fn (Assert $page) => $page
        ->where('currentMonth', '2026-12')
        // From the earliest month used to the epic's start, which is past five months ahead.
        ->where('months', ['2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06', '2027-07', '2027-08'])
        ->where('items.0.title', 'An idea')
        ->where('items.0.status', 'idea')
        ->where('items.0.author', 'Rook.T')
        ->where('items.0.canChange', true)
        ->where('items.1.title', 'Last month')
        ->where('items.1.status', 'live')
        ->where('epics.0.id', $epic->id));

    $this->actingAs($this->s6)->get('/roadmap')->assertInertia(fn (Assert $page) => $page->where('items.0.canChange', false));
});

it('puts S6 HQ\'s topic in Topics as an idea, whatever month or status they send, and audits it', function () {
    $item = addRoadmapTopic($this->s6, ['title' => '  Show   leave on Home ', 'details' => ' Why ', 'month' => '2027-01', 'status' => 'live', 'issue_number' => 12]);

    expect($item)->title->toBe('Show leave on Home')->details->toBe('Why')->month->toBeNull()
        ->status->toBe(RoadmapStatus::Idea)->issue_number->toBe(12)->created_by->toBe($this->s6->id)
        ->and(AuditLogEntry::query()->where('action', 'roadmap.topic_created')->count())->toBe(1);
});

it('refuses a topic from a section leader or an Admin who is not an editor or S6 HQ', function (string $who) {
    $this->actingAs($this->{$who})->post('/roadmap/topics', ['title' => 'Mine'])->assertForbidden();

    expect(RoadmapItem::query()->count())->toBe(0);
})->with(['leader', 'admin']);

it('lets only the editors edit or remove a topic, even the one who added it', function () {
    $item = addRoadmapTopic($this->s6);

    $this->actingAs($this->s6)->patch("/roadmap/topics/{$item->id}", ['title' => 'Mine now'])->assertForbidden();
    $this->actingAs($this->s6)->delete("/roadmap/topics/{$item->id}")->assertForbidden();
    $this->actingAs($this->admin)->patch("/roadmap/topics/{$item->id}", ['title' => 'Mine now'])->assertForbidden();

    $this->actingAs($this->editor)->patch("/roadmap/topics/{$item->id}", ['title' => 'S2 weekly reports', 'status' => 'pre_development'])->assertRedirect('/roadmap');
    expect($item->fresh())->title->toBe('S2 weekly reports')->status->toBe(RoadmapStatus::PreDevelopment);

    $this->actingAs($this->editor)->delete("/roadmap/topics/{$item->id}", ['reason' => 'Folded into the S2 epic'])->assertRedirect('/roadmap');
    expect(RoadmapItem::query()->count())->toBe(0)
        ->and(AuditLogEntry::query()->where('action', 'roadmap.topic_deleted')->value('reason'))->toBe('Folded into the S2 epic');
});

it('lets an editor drag a topic into a month, planning an idea, and reorder a column, renumbering both columns', function () {
    $a = addRoadmapTopic($this->s6, ['title' => 'A']);
    $b = addRoadmapTopic($this->s6, ['title' => 'B']);
    $c = addRoadmapTopic($this->s6, ['title' => 'C']);

    $this->actingAs($this->editor)->post("/roadmap/topics/{$b->id}/move", ['month' => '2027-01', 'index' => 0])->assertRedirect('/roadmap');
    expect($b->fresh())->month->toBe('2027-01')->status->toBe(RoadmapStatus::Planned)
        ->and(roadmapColumn(null))->toBe(['A', 'C'])
        ->and(RoadmapItem::query()->whereNull('month')->orderBy('position')->pluck('position')->all())->toBe([0, 1]);

    $this->actingAs($this->editor)->post("/roadmap/topics/{$c->id}/move", ['month' => '2027-01', 'index' => 0]);
    $this->actingAs($this->editor)->post("/roadmap/topics/{$a->id}/move", ['month' => '2027-01', 'index' => 99]);
    expect(roadmapColumn('2027-01'))->toBe(['C', 'B', 'A'])->and(roadmapColumn(null))->toBe([]);

    $this->actingAs($this->editor)->post("/roadmap/topics/{$a->id}/move", ['month' => '2027-01', 'index' => 1]);
    expect(roadmapColumn('2027-01'))->toBe(['C', 'A', 'B'])
        ->and(AuditLogEntry::query()->where('action', 'roadmap.topic_moved')->count())->toBe(4);

    // Back to Topics keeps it planned: it was taken up.
    $this->actingAs($this->editor)->post("/roadmap/topics/{$a->id}/move", ['month' => null, 'index' => 0]);
    expect($a->fresh())->month->toBeNull()->status->toBe(RoadmapStatus::Planned);
});

it('writes nothing for a move to where the topic already is', function () {
    $item = addRoadmapTopic($this->s6);

    $this->actingAs($this->editor)->post("/roadmap/topics/{$item->id}/move", ['month' => null, 'index' => 0])->assertRedirect('/roadmap');

    expect(AuditLogEntry::query()->where('action', 'roadmap.topic_moved')->count())->toBe(0);
});

it('refuses a move to anyone but an editor, and a month that is not YYYY-MM', function () {
    $item = addRoadmapTopic($this->s6);

    $this->actingAs($this->s6)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0])->assertForbidden();
    $this->actingAs($this->admin)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0])->assertForbidden();
    $this->actingAs($this->editor)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-13', 'index' => 0])->assertSessionHasErrors('month');

    expect($item->fresh()->month)->toBeNull();
});

it('lets the editors and S6 HQ add epics, only the editors change them, and removing one keeps its topics without an epic', function () {
    $this->actingAs($this->admin)->post('/roadmap/epics', ['title' => 'S2 addition'])->assertForbidden();
    $this->actingAs($this->leader)->post('/roadmap/epics', ['title' => 'S2 addition'])->assertForbidden();
    $this->actingAs($this->s6)->post('/roadmap/epics', ['title' => 'Signal tools'])->assertRedirect('/roadmap');
    $this->actingAs($this->s6)->patch('/roadmap/epics/'.RoadmapEpic::query()->sole()->id, ['title' => 'Signal'])->assertForbidden();
    RoadmapEpic::query()->delete();

    $this->actingAs($this->editor)->post('/roadmap/epics', ['title' => 'S2 addition', 'starts_month' => '2027-01', 'issue_number' => 777])->assertRedirect('/roadmap');
    $epic = RoadmapEpic::query()->firstOrFail();
    expect($epic)->starts_month->toBe('2027-01')->issue_number->toBe(777);

    $item = addRoadmapTopic($this->s6, ['epic_id' => $epic->id]);
    expect($item->epic_id)->toBe($epic->id);

    $this->actingAs($this->editor)->patch("/roadmap/epics/{$epic->id}", ['title' => 'S2', 'starts_month' => '2027-02'])->assertRedirect('/roadmap');
    expect($epic->fresh())->title->toBe('S2')->starts_month->toBe('2027-02');

    $this->actingAs($this->s6)->delete("/roadmap/epics/{$epic->id}")->assertForbidden();
    $this->actingAs($this->editor)->delete("/roadmap/epics/{$epic->id}")->assertRedirect('/roadmap');

    expect(RoadmapEpic::query()->count())->toBe(0)
        ->and($item->fresh()->epic_id)->toBeNull()
        ->and(AuditLogEntry::query()->where('action', 'like', 'roadmap.epic_%')->count())->toBe(4);
});

it('refuses a topic with no title, too long a title, or an epic that does not exist', function (array $data, string $field) {
    $this->actingAs($this->editor)->post('/roadmap/topics', $data)->assertSessionHasErrors($field);

    expect(RoadmapItem::query()->count())->toBe(0);
})->with([
    'no title' => [['title' => '   '], 'title'],
    'long title' => [['title' => str_repeat('a', 121)], 'title'],
    'no such epic' => [['title' => 'A', 'epic_id' => 999999], 'title'],
]);

it('refuses writes while an Admin acts as an editor, and during an editor\'s view-as preview', function () {
    $item = addRoadmapTopic($this->editor);

    $this->actingAs($this->admin)->post('/act-as', ['kind' => 'user', 'id' => $this->editor->id])->assertRedirect('/home');
    $this->actingAs($this->admin)->post('/roadmap/topics', ['title' => 'As Grayson'])->assertForbidden();
    $this->actingAs($this->admin)->patch("/roadmap/topics/{$item->id}", ['title' => 'As Grayson'])->assertForbidden();
    $this->actingAs($this->admin)->delete('/act-as')->assertRedirect();

    // An Admin who is also an editor, so the preview is theirs to start.
    config(['portal.roadmap_editors' => [8873, 6366, (int) $this->admin->forum_user_id]]);
    $this->actingAs($this->admin)->post('/view-as', ['kind' => 'unit', 'id' => $this->section->id])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post("/roadmap/topics/{$item->id}/move", ['month' => '2027-01', 'index' => 0])->assertForbidden();

    expect(RoadmapItem::query()->count())->toBe(1)->and($item->fresh()->title)->toBe('S2 reports');
});
