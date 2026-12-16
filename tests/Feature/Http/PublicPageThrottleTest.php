<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// The pages anyone may open without signing in share one limit per address (public-pages), and starting the tutorial has
// a small one of its own per person (tutorial-starts).

it('answers 429 after 60 public pages in a minute from one address, across all three', function () {
    foreach (range(1, 20) as $i) {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk();
        $this->get('/security/report')->assertRedirect();
    }

    $this->get('/login')->assertStatus(429);
    $this->get('/')->assertStatus(429);
    $this->get('/security/report')->assertStatus(429);

    // Another address is not slowed.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/login')->assertOk();
});

it('refuses a page over the limit before a session starts, so it writes no session', function () {
    config(['session.driver' => 'database']);

    foreach (range(1, 60) as $i) {
        $this->get('/login')->assertOk();
    }
    $sessions = DB::table('sessions')->count();

    $refused = $this->get('/')->assertStatus(429);
    $this->get('/login')->assertStatus(429);

    expect(DB::table('sessions')->count())->toBe($sessions)
        ->and($refused->headers->getCookies())->toBe([]);
});

it('answers the security report link without a session or a cookie', function () {
    $response = $this->get('/security/report')->assertRedirect();

    expect($response->headers->getCookies())->toBe([]);
});

it('starts the tutorial on a bucket of its own', function () {
    foreach (['tutorial.store', 'tutorial.restart'] as $name) {
        expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('throttle:tutorial-starts');
    }

    $user = User::factory()->create(['is_admin' => true]);
    foreach (range(1, 6) as $i) {
        $this->actingAs($user)->post('/tutorial/restart')->assertRedirect();
    }
    $this->actingAs($user)->post('/tutorial/restart')->assertStatus(429);
});
