<?php

use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\CavbotUnavailable;
use App\Integration\Cavbot\Data\CavbotRecipient;
use App\Integration\Cavbot\Requests\SendDirectMessagesRequest;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

function cavbot(): CavbotApi
{
    return new CavbotApi(['base_url' => 'https://bot.example.test/', 'api_key' => 'secret']);
}

it('is configured only with a base url and a key', function () {
    expect(cavbot()->isConfigured())->toBeTrue()
        ->and((new CavbotApi(['base_url' => 'https://bot.example.test', 'api_key' => '']))->isConfigured())->toBeFalse()
        ->and((new CavbotApi(null))->isConfigured())->toBeFalse();
});

it('refuses to send when not configured', function () {
    (new CavbotApi([]))->sendDirectMessages([new CavbotRecipient(1, 'Doe.J')], 'Sign', 'https://portal.test', 'rollcall-unsigned');
})->throws(CavbotUnavailable::class, 'not configured');

it('sends one request naming each recipient by forum account and reads who was reached', function () {
    $mock = MockClient::global([
        SendDirectMessagesRequest::class => MockResponse::make(['sent' => [12], 'unknown' => ['New.T']]),
    ]);

    $delivery = cavbot()->sendDirectMessages(
        [new CavbotRecipient(12, 'Doe.J'), new CavbotRecipient(null, 'New.T')],
        'Sign this week\'s roll call.',
        'https://portal.test/rollcall/5',
        'rollcall-unsigned',
    );

    expect($delivery->sent)->toBe(['12'])->and($delivery->unknown)->toBe(['New.T']);

    $mock->assertSent(function ($request, $response) {
        $pending = $response->getPendingRequest();

        return $pending instanceof PendingRequest
            && $pending->getUrl() === 'https://bot.example.test/portal/direct-messages'
            && $pending->headers()->get('Authorization') === 'Bearer secret'
            && $pending->body()->all() === [
                'recipients' => [['forum_user_id' => 12, 'username' => 'Doe.J'], ['forum_user_id' => null, 'username' => 'New.T']],
                'message' => 'Sign this week\'s roll call.',
                'url' => 'https://portal.test/rollcall/5',
                'reason' => 'rollcall-unsigned',
            ];
    });
});

it('turns an error answer into unavailable', function () {
    MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['message' => 'down'], 503)]);

    cavbot()->sendDirectMessages([new CavbotRecipient(1, 'Doe.J')], 'x', 'https://portal.test', 'r');
})->throws(CavbotUnavailable::class, 'HTTP 503');

it('turns an answer without a sent list into unavailable', function () {
    MockClient::global([SendDirectMessagesRequest::class => MockResponse::make(['ok' => true])]);

    cavbot()->sendDirectMessages([new CavbotRecipient(1, 'Doe.J')], 'x', 'https://portal.test', 'r');
})->throws(CavbotUnavailable::class, 'unusable');

it('sends nothing for no recipients', function () {
    $mock = MockClient::global([]);

    expect(cavbot()->sendDirectMessages([], 'x', 'https://portal.test', 'r')->sent)->toBe([]);
    $mock->assertNothingSent();
});
