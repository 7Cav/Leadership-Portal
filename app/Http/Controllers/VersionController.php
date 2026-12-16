<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * `/version`: the release this copy of the portal runs, as `{"version": "0.9.1"}`, or `null` outside an image built
 * from a release (`portal.version`). The release script reads it after a deploy to check the live site took the new
 * release. Public, like the release itself, and never cached, so a check after a deploy sees the new value.
 */
class VersionController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $version = config('portal.version');

        return response()
            ->json(['version' => is_string($version) && $version !== '' ? $version : null])
            ->header('Cache-Control', 'no-store');
    }
}
