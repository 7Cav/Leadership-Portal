<?php

namespace App\Http\Controllers;

use App\Commands\Units\InvalidPatchException;
use App\Commands\Units\PatchImage;
use App\Commands\Units\RemoveUnitPatchHandler;
use App\Commands\Units\SaveUnitPatch;
use App\Commands\Units\SaveUnitPatchHandler;
use App\Repositories\UnitPatchFiles;
use App\Repositories\UnitPatchRepository;
use App\Repositories\UnitRepository;
use App\Tutorial\TutorialSandbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * A unit's patch (#757): saved or removed on the roster's Admin tab, and served to anyone at `/patches/{unit}.png`.
 *
 * Saving takes one file of at most 2 MB; what it is, is decided from its bytes in {@see PatchImage}, never from its
 * name or the type the browser sent, and who may is checked in {@see SaveUnitPatchHandler} (a 403 otherwise). Nobody
 * saves or removes one in the tutorial: its practice copy does not hold files, like the roadmap and the changelog.
 *
 * The image is public by design, like the roll call result images (#641): the forum and the wiki show it with no
 * portal login. It is the unit's own patch, or the nearest one above it, and 404 when there is none. Only the portal's
 * own PNG is ever sent, as `image/png` with `nosniff` and a policy that lets it run nothing; the route skips the
 * session middleware, so the response sets no cookie and a cache may keep it.
 */
class UnitPatchController extends Controller
{
    /** How long a browser, the forum or the wiki may reuse a patch before asking again. */
    private const MAX_AGE_SECONDS = 3600;

    private const NOT_IN_TUTORIAL = 'Patches cannot be changed in the tutorial. Exit the tutorial first.';

    public function update(Request $request, int $unit, SaveUnitPatchHandler $handler, TutorialSandbox $sandbox): RedirectResponse
    {
        abort_if($sandbox->entered(), 403, self::NOT_IN_TUTORIAL);

        $request->validate(
            ['patch' => ['required', 'file', 'max:'.intdiv(PatchImage::MAX_BYTES, 1024)]],
            ['patch.required' => 'Choose an image first.', 'patch.file' => 'Choose an image first.', 'patch.uploaded' => 'The image could not be uploaded. Try again.', 'patch.max' => 'The image is larger than 2 MB. Save it smaller and try again.'],
        );

        $file = $request->file('patch');
        $bytes = $file->getSize() <= PatchImage::MAX_BYTES ? (string) file_get_contents($file->getRealPath()) : '';

        try {
            $handler->handle($request->user(), new SaveUnitPatch($unit, $bytes));
        } catch (InvalidPatchException $e) {
            throw ValidationException::withMessages(['patch' => $e->getMessage()]);
        }

        return back();
    }

    public function destroy(Request $request, int $unit, RemoveUnitPatchHandler $handler, TutorialSandbox $sandbox): RedirectResponse
    {
        abort_if($sandbox->entered(), 403, self::NOT_IN_TUTORIAL);

        $handler->handle($request->user(), $unit);

        return back();
    }

    public function show(Request $request, int $unit, UnitRepository $units, UnitPatchRepository $patches, UnitPatchFiles $files): Response
    {
        $found = $units->find($unit);
        abort_if($found === null, 404);

        $patch = $patches->nearest($units->chainOf($found));
        $png = $patch === null ? null : $files->contents($patch->path);
        abort_if($png === null || PatchImage::type($png) !== 'png', 404);

        $response = response()->make($png, 200, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            // The security headers default to same-origin; a patch is meant to be shown by the forum and the wiki.
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'X-Robots-Tag' => 'noindex',
            'Content-Disposition' => 'inline; filename="patch.png"',
        ]);
        $response->setPublic()->setMaxAge(self::MAX_AGE_SECONDS)->setEtag($patch->sha256);
        $response->isNotModified($request);

        return $response;
    }
}
