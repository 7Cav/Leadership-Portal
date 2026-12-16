<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

// The portal's own error page (13DEC26): a page opened directly that ends in an error shows the code, one plain line
// and a way back, not the framework's bare page. Inertia visits, JSON fetches and writes keep their own handling.

beforeEach(fn () => config(['app.debug' => false]));

it('shows a guest the portal error page for an address that does not exist', function () {
    $this->get('/nope')->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404)->missing('reference'));
});

it('shows a signed-in leader the error page for a page they may not open', function () {
    Route::middleware('web')->get('/__test/forbidden', fn () => abort(403));

    $this->actingAs(User::factory()->serving()->create())->get('/__test/forbidden')
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403));
});

it('gives a server error a reference, the same one its log line carries', function () {
    Route::middleware('web')->get('/__test/boom', fn () => throw new RuntimeException('boom'));
    $logged = null;
    $this->app['log']->listen(function ($message) use (&$logged) {
        $logged = $message->context['ref'] ?? $logged;
    });

    $response = $this->get('/__test/boom')->assertStatus(500)
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 500)->has('reference'));

    expect($response->inertiaProps('reference'))->toMatch('/^[A-Z0-9]{8}$/')->toBe($logged);
});

it('shows the error page while the portal is down for maintenance', function () {
    $this->app->maintenanceMode()->activate([]);

    try {
        $this->get('/login')->assertStatus(503)->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 503));
    } finally {
        $this->app->maintenanceMode()->deactivate();
    }
});

it('leaves a server error to the debug page while debug mode is on', function () {
    config(['app.debug' => true]);
    Route::middleware('web')->get('/__test/boom', fn () => throw new RuntimeException('boom'));

    expect($this->get('/__test/boom')->assertStatus(500)->getContent())->toContain('RuntimeException');
});

it('leaves Inertia visits, JSON fetches and writes as they were', function () {
    $user = User::factory()->serving()->create();
    Route::middleware('web')->get('/__test/forbidden', fn () => abort(403));
    Route::middleware('web')->post('/__test/forbidden', fn () => abort(403));

    // The asset version the app reports, so the visit is not answered 409 when the front end has been built.
    $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
    expect($this->actingAs($user)->get('/__test/forbidden', $inertia)->assertForbidden()->getContent())->not->toContain('"component":"Error"');
    $this->actingAs($user)->getJson('/__test/forbidden')->assertForbidden()->assertJsonStructure(['message']);
    expect($this->actingAs($user)->post('/__test/forbidden')->assertForbidden()->getContent())->not->toContain('"component":"Error"');
});

it('leaves the public images answering with their status alone', function () {
    expect($this->get('/patches/999999.png')->getContent())->not->toContain('"component":"Error"');
});
