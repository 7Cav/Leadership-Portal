<?php

// `/version` reports the release this copy runs, for the release script's check after a deploy.

it('reports the release the image was built from', function () {
    config(['portal.version' => '0.9.1']);

    $response = $this->get('/version')
        ->assertOk()
        ->assertExactJson(['version' => '0.9.1']);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('reports no version outside a release build', function (?string $version) {
    config(['portal.version' => $version]);

    $this->get('/version')->assertOk()->assertExactJson(['version' => null]);
})->with([null, '']);

it('answers without a session or a cookie, before sign-in', function () {
    config(['portal.version' => '0.9.1']);

    $response = $this->get('/version')->assertOk();

    expect($response->headers->getCookies())->toBe([]);
});
