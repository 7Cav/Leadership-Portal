<?php

use App\Docs\Guide;
use App\Docs\GuideLibrary;
use Illuminate\Support\Facades\Route;

// #419: before the docs open to the regiment, every guide's `page` must lead back to it from the "?" help. The page
// names a real screen, and the "?" on that screen opens this guide for the readers it is written for. A renamed route,
// a typo in `page` or a second guide claiming the same page fails here, naming the guide. These read the real guides in
// resources/docs, like GuidesOnDiskTest.

/** @return list<Guide> the guides on disk that name a page, outside the tutorial (the "?" help never opens a step) */
function guidesNamingAPage(): array
{
    return array_values(array_filter(
        app(GuideLibrary::class)->guides(),
        fn (Guide $guide) => $guide->page !== null && $guide->section !== GuideLibrary::TUTORIAL,
    ));
}

/** A page or route pattern with every `{name}` as `{}` and every optional `{name?}` as `{?}`, without its query. */
function pageShape(string $pattern): string
{
    $path = preg_split('/\?(?![^{]*})/', $pattern, 2)[0];

    return '/'.trim((string) preg_replace(['/\{[^}]+\?\}/', '/\{[^}?]+\}/'], ['{?}', '{}'], $path), '/');
}

/** A path a reader could be on for a page pattern: each `{name}` filled in, an optional one left out, the query kept. */
function samplePathFor(string $page): string
{
    [$path, $query] = array_pad(preg_split('/\?(?![^{]*})/', $page, 2), 2, '');
    $path = (string) preg_replace(['#/\{[^}]+\?\}#', '/\{[^}]+\}/'], ['', 'x1'], $path);

    return $query === '' ? $path : "{$path}?{$query}";
}

it('names a screen the portal serves in every guide page', function () {
    $screens = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array('GET', $route->methods(), true))
        // A route ending in optional segments (`/roster/{unit?}`) serves the screen without them too.
        ->flatMap(fn ($route) => [pageShape($route->uri()), (string) preg_replace('#(/\{\?\})+$#', '', pageShape($route->uri())) ?: '/'])
        ->unique()
        ->all();

    $unknown = [];
    foreach (guidesNamingAPage() as $guide) {
        if (! in_array(pageShape($guide->page), $screens, true)) {
            $unknown[] = "{$guide->url()} names {$guide->page}, which is not a screen";
        }
    }

    expect(guidesNamingAPage())->not->toBeEmpty()
        ->and($unknown)->toBe([]);
});

it('opens each guide from the "?" on the page it names, for the readers it is written for', function () {
    $library = app(GuideLibrary::class);

    $wrong = [];
    foreach (guidesNamingAPage() as $guide) {
        $from = samplePathFor($guide->page);
        $opens = $library->guideFor($guide->audience, $from);
        if ($opens !== $guide->url()) {
            $wrong[] = "\"?\" on {$from} as {$guide->audience->value} opens ".($opens ?? 'docs home')." instead of {$guide->url()}";
        }
    }

    expect($wrong)->toBe([]);
});
