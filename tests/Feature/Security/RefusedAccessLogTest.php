<?php

use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\UnitCommandMapping;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitRepository;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;

// #1081: a refused request (a 403, or a 404 on a signed-in named route) leaves one warning on the `security` channel,
// naming the real person behind it, so an account walking ids outside its scope is seen.

beforeEach(function () {
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $regiment->id);
    $other = $units->create(UnitType::Section, '2nd Section', '2/1/A/1-7', $regiment->id);

    UnitCommandMapping::factory()->create(['unit_id' => $section->id, 'cav_position_id' => 5900]);
    $leaderTrooper = Trooper::factory()->create(['cav_id' => 901, 'cav_position_id' => 5900, 'status' => TrooperStatus::Combat]);
    $this->leader = User::factory()->create(['cav_id' => 901, 'forum_user_id' => $leaderTrooper->forum_user_id]);

    $adminTrooper = Trooper::factory()->create(['cav_id' => 950, 'status' => TrooperStatus::Combat]);
    $this->admin = User::factory()->admin()->create(['cav_id' => 950, 'forum_user_id' => $adminTrooper->forum_user_id]);

    $this->outside = Trooper::factory()->create(['status' => TrooperStatus::Combat]);
    $this->outside->forceFill(['primary_section_id' => $other->id])->save();

    Log::spy();
    $this->security = Mockery::spy();
    Log::shouldReceive('channel')->with('security')->andReturn($this->security);
});

it('logs a leader opening a trooper outside their scope, and still answers 404', function () {
    $this->actingAs($this->leader)->get(route('troopers.show', $this->outside->id))->assertNotFound();

    $this->security->shouldHaveReceived('warning')->once()->with('Access refused', [
        'status' => 404,
        'user_id' => $this->leader->id,
        'route' => 'troopers.show',
        'path' => "troopers/{$this->outside->id}",
        'ip' => '127.0.0.1',
    ]);
});

it('logs a 403 on a named route with its status', function () {
    Route::middleware(['web', 'auth'])->get('/refused-test', fn () => abort(403))->name('refused-test');

    $this->actingAs($this->leader)->get('/refused-test')->assertForbidden();

    $this->security->shouldHaveReceived('warning')->once()
        ->with('Access refused', Mockery::on(fn (array $context) => $context['status'] === 403
            && $context['user_id'] === $this->leader->id && $context['route'] === 'refused-test'));
});

it('logs nothing for a guest, a 404 on an unnamed route, or a path no route matches', function () {
    Route::middleware('web')->get('/unnamed-test', fn () => abort(404));
    Route::middleware('web')->get('/guest-refused-test', fn () => abort(403))->name('guest-refused-test');

    $this->get(route('troopers.show', $this->outside->id))->assertRedirect();
    $this->get('/guest-refused-test')->assertForbidden();
    $this->get('/unnamed-test')->assertNotFound();
    $this->actingAs($this->leader)->get('/unnamed-test')->assertNotFound();
    $this->actingAs($this->leader)->get('/no-such-page.png')->assertNotFound();

    $this->security->shouldNotHaveReceived('warning');
});

it('names the real Admin, not the person they act as', function () {
    $this->actingAs($this->admin)->post('/act-as', ['kind' => 'user', 'id' => $this->leader->id])->assertRedirect('/home');

    $this->actingAs($this->admin)->get(route('troopers.show', $this->outside->id))->assertNotFound();

    $this->security->shouldHaveReceived('warning')->once()
        ->with('Access refused', Mockery::on(fn (array $context) => $context['user_id'] === $this->admin->id));
});

it('writes through the real security channel, and a failing write still answers 404', function () {
    // The real logger, not the spy: the channel in config/logging.php is what is exercised here.
    Log::swap(new LogManager(app()));
    $failing = new class extends AbstractProcessingHandler
    {
        protected function write(LogRecord $record): void
        {
            throw new RuntimeException('log target unwritable');
        }
    };
    config([
        'logging.channels.refused-capture' => ['driver' => 'monolog', 'handler' => TestHandler::class],
        'logging.channels.refused-failing' => ['driver' => 'monolog', 'handler' => $failing::class],
        'logging.channels.security.channels' => ['refused-capture'],
    ]);

    $this->actingAs($this->leader)->get(route('troopers.show', $this->outside->id))->assertNotFound();

    $records = Log::channel('refused-capture')->getHandlers()[0]->getRecords();
    expect($records)->toHaveCount(1)
        ->and($records[0]->message)->toBe('Access refused')
        ->and($records[0]->context['user_id'])->toBe($this->leader->id);

    // A log target that throws must not turn the refusal into a 500.
    Log::swap(new LogManager(app()));
    config(['logging.channels.security.channels' => ['refused-failing']]);

    $this->actingAs($this->leader)->get(route('troopers.show', $this->outside->id))->assertNotFound();
});
