<?php

use App\Http\Controllers\Auth\ForumAuthController;
use App\Integration\Forum\Requests\ExchangeCodeRequest;
use App\Integration\Forum\Requests\FetchProfileRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

// #834 — opening a developer console session needs a 7cav.us sign-in from the last 15 minutes. Every sign-in stamps its
// time in the portal session; someone already signed in goes through the forum again from `auth.reconfirm`, and must
// come back as themselves.

function forumAnswersAs(int $forumUserId, string $username): void
{
    MockClient::destroyGlobal();
    MockClient::global([
        ExchangeCodeRequest::class => MockResponse::make(['access_token' => 'tok', 'token_type' => 'Bearer', 'expires_in' => 3600]),
        FetchProfileRequest::class => MockResponse::make(['me' => ['user_id' => $forumUserId, 'username' => $username, 'email' => null]]),
        'api.7cav.us/*' => MockResponse::make(['profiles' => []]),
    ]);
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-11 19:42:00');
    config()->set('services.sevencav', [
        'client_id' => 'test-client',
        'client_secret' => 'test-secret',
        'redirect_uri' => 'http://localhost/auth/callback',
        'base_url' => 'https://7cav.us',
        'authorize_url' => 'https://7cav.us/oauth2/authorize',
        'scopes' => ['user:read'],
    ]);
    $this->developer = User::factory()->serving()->admin()->create(['username' => 'Hale.R']);
});
afterEach(function () {
    MockClient::destroyGlobal();
    CarbonImmutable::setTestNow();
});

it('stamps the time of every 7cav.us sign-in in the portal session', function () {
    forumAnswersAs($this->developer->forum_user_id, 'Hale.R');

    $this->withSession(['forum_oauth_state' => 'valid-state'])->get('/auth/callback?code=c&state=valid-state')->assertRedirect(route('home'));

    expect(session(ForumAuthController::SSO_CONFIRMED_KEY))->toBe('2026-12-11T19:42:00+00:00')
        ->and(session(ForumAuthController::CONSOLE_KEY))->toBeString()->toHaveLength(40);
});

it('keeps the console key through a re-confirmation, so tabs opened before it still close at sign-out', function () {
    $this->actingAs($this->developer)->withSession([ForumAuthController::CONSOLE_KEY => 'key-from-the-first-sign-in'])->get('/auth/reconfirm');
    forumAnswersAs($this->developer->forum_user_id, 'Hale.R');

    $this->get('/auth/callback?code=c&state='.session('forum_oauth_state'))->assertRedirect(route('settings.console'));

    expect(session(ForumAuthController::CONSOLE_KEY))->toBe('key-from-the-first-sign-in');
});

it('sends someone signed in to the forum again, and back to the developer console', function () {
    $response = $this->actingAs($this->developer)->get('/auth/reconfirm');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://7cav.us/oauth2/authorize?')
        ->and(session('url.intended'))->toBe(route('settings.console'));

    forumAnswersAs($this->developer->forum_user_id, 'Hale.R');
    $this->get('/auth/callback?code=c&state='.session('forum_oauth_state'))->assertRedirect(route('settings.console'));

    $this->assertAuthenticatedAs($this->developer);
    expect(session(ForumAuthController::SSO_CONFIRMED_KEY))->toBe('2026-12-11T19:42:00+00:00');
});

it('refuses a different forum account coming back, and changes nobody’s session', function () {
    $other = User::factory()->serving()->create(['username' => 'Other.X']);
    $this->actingAs($this->developer)->withSession([ForumAuthController::SSO_CONFIRMED_KEY => '2026-12-11T17:00:00+00:00'])->get('/auth/reconfirm');

    forumAnswersAs($other->forum_user_id, 'Other.X');
    $this->get('/auth/callback?code=c&state='.session('forum_oauth_state'))
        ->assertRedirect(route('settings.console'))
        ->assertSessionHas('error');

    $this->assertAuthenticatedAs($this->developer);
    expect(session(ForumAuthController::SSO_CONFIRMED_KEY))->toBe('2026-12-11T17:00:00+00:00');
});

it('is for someone signed in only', function () {
    $this->get('/auth/reconfirm')->assertRedirect(route('login'));
});
