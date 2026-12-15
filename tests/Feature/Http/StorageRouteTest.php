<?php

use Illuminate\Support\Facades\Route;

// No disk is served by the framework: files only leave through the portal's own routes.

it('registers no framework file route', function () {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();

    $this->get('/storage/anything.txt')->assertNotFound();
    $this->put('/storage/anything.txt')->assertNotFound();
});
