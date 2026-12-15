<?php

use App\Models\Trooper;
use App\Models\User;

/**
 * Counseling is gone (#1091). A bookmark, a saved link or an old form pointing at one of its addresses gets the portal's
 * ordinary 404, never a 500, and its guide is gone from the docs.
 */
it('answers every old counseling address with a plain 404', function (string $method, string $path) {
    $trooper = Trooper::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->call($method, str_replace('{trooper}', (string) $trooper->id, $path))
        ->assertNotFound();
})->with([
    'file a record' => ['POST', '/troopers/{trooper}/counseling'],
    'preview a form' => ['POST', '/troopers/{trooper}/counseling/preview'],
    'correct a record' => ['PATCH', '/counseling/1'],
    'delete a record' => ['DELETE', '/counseling/1'],
    'overturn a record' => ['POST', '/counseling/1/overturn'],
    'appeal a record' => ['POST', '/counseling/1/appeal'],
    'download a document' => ['GET', '/counseling/1/document'],
]);

it('no longer has a counseling guide', function () {
    config(['portal.docs' => true]);

    $this->actingAs(User::factory()->admin()->create())->get('/docs/your-troopers/counseling')->assertNotFound();
});

it('sends no counseling panel with the trooper page', function () {
    $trooper = Trooper::factory()->create();

    $this->actingAs(User::factory()->admin()->create())->get("/troopers/{$trooper->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->missing('counseling'));
});
