<?php

use App\Commands\Units\ImportWikiPatchesHandler;
use App\Commands\Units\PatchImage;
use App\Models\AuditLogEntry;
use App\Models\UnitPatch;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\UnitPatchFiles;
use App\Repositories\UnitRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\PatchFixtures;

// #757: a unit's patch. Uploaded on Unit settings by whoever commands the unit, checked and redrawn as the
// portal's own PNG, kept on a private disk under a made-up name, served to anyone at /patches/{unit}.png (the unit's own
// or the nearest above it), printed by {{patch}}, and imported once from the wiki. Every change is audited.

beforeEach(function () {
    Storage::fake(UnitPatchFiles::DISK);
    $units = app(UnitRepository::class);
    $this->regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $this->battalion = $units->create(UnitType::Battalion, '2nd Battalion', '2-7', $this->regiment->id);
    $this->company = $units->create(UnitType::Company, 'Charlie Company', 'C/2-7', $this->battalion->id);
    $this->platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/C/2-7', $this->company->id);
    $this->section = $units->create(UnitType::Section, '1st Section', '1/1/C/2-7', $this->platoon->id);
    $this->other = $units->create(UnitType::Section, '2nd Section', '2/1/C/2-7', $this->platoon->id);
    $this->other = $units->setLabel($this->other, 'Dark Horse');

    $this->sl = User::factory()->commanding($this->section)->create();
    $this->otherSl = User::factory()->commanding($this->other)->create();
    $this->co = User::factory()->commanding($this->company)->create();
});

/** Store a patch as the portal would have, without GD: the row and a PNG file under a made-up name. */
function storedPatch(int $unitId, string $png): UnitPatch
{
    $path = app(UnitPatchFiles::class)->store($png);

    return UnitPatch::query()->create(['unit_id' => $unitId, 'path' => $path, 'width' => 16, 'height' => 16, 'sha256' => hash('sha256', $png), 'source' => 'upload']);
}

// A person may upload one patch a minute (07DEC26); a test that uploads more than once starts each from a fresh minute.
function uploadPatch(object $test, User $user, int $unitId, string $bytes, string $name = 'patch.png')
{
    RateLimiter::clear(md5('patch-uploads'.$user->getAuthIdentifier()));

    return $test->actingAs($user)->post("/units/{$unitId}/patch", ['patch' => UploadedFile::fake()->createWithContent($name, $bytes)]);
}

describe('serving a patch', function () {
    it('serves the unit\'s own patch to anyone, as a PNG that runs nothing and sets no cookie', function () {
        $png = PatchFixtures::png(16, 16);
        storedPatch($this->section->id, $png);

        $response = $this->get("/patches/{$this->section->id}.png")->assertOk();

        expect($response->getContent())->toBe($png);
        expect($response->headers->get('Content-Type'))->toBe('image/png');
        expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
        expect($response->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; sandbox");
        expect($response->headers->get('Cross-Origin-Resource-Policy'))->toBe('cross-origin');
        expect($response->headers->get('Cache-Control'))->toContain('public');
        expect($response->headers->getCookies())->toBe([]);
    });

    it('serves the nearest patch above a unit with none, and 404 when no unit up the chain has one', function () {
        $this->get("/patches/{$this->section->id}.png")->assertNotFound();

        $png = PatchFixtures::png(20, 20);
        storedPatch($this->company->id, $png);

        expect($this->get("/patches/{$this->section->id}.png")->assertOk()->getContent())->toBe($png);
        $this->get('/patches/999999.png')->assertNotFound();
    });

    it('answers 304 to a cache that already has it', function () {
        $patch = storedPatch($this->section->id, PatchFixtures::png(16, 16));

        $this->get("/patches/{$this->section->id}.png", ['If-None-Match' => '"'.$patch->sha256.'"'])->assertStatus(304);
    });

    it('never serves a file the row does not name in the portal\'s own shape', function () {
        UnitPatch::query()->create(['unit_id' => $this->section->id, 'path' => '../escape.png', 'width' => 1, 'height' => 1, 'sha256' => str_repeat('a', 64), 'source' => 'upload']);

        $this->get("/patches/{$this->section->id}.png")->assertNotFound();
    });
});

describe('who may change a patch', function () {
    it('refuses another section\'s leader, a trooper with no command, and a unit that does not exist', function () {
        uploadPatch($this, $this->otherSl, $this->section->id, PatchFixtures::png(16, 16))->assertForbidden();
        uploadPatch($this, User::factory()->serving()->create(), $this->section->id, PatchFixtures::png(16, 16))->assertForbidden();
        uploadPatch($this, $this->co, 999999, PatchFixtures::png(16, 16))->assertForbidden();
        $this->actingAs($this->otherSl)->delete("/units/{$this->section->id}/patch")->assertForbidden();

        expect(UnitPatch::query()->count())->toBe(0);
        expect(Storage::disk(UnitPatchFiles::DISK)->allFiles())->toBe([]);
    });

    it('refuses an upload during view as, even for an Admin previewing the unit', function () {
        $admin = User::factory()->admin()->serving()->create();
        $this->actingAs($admin)->post('/view-as', ['kind' => 'unit', 'id' => $this->company->id])->assertSessionHasNoErrors();

        uploadPatch($this, $admin, $this->company->id, PatchFixtures::png(16, 16))->assertForbidden();

        expect(UnitPatch::query()->count())->toBe(0);
    });

    it('needs a sign-in to upload', function () {
        $this->post("/units/{$this->section->id}/patch", ['patch' => UploadedFile::fake()->createWithContent('p.png', PatchFixtures::png(16, 16))])->assertRedirect('/login');
    });

    it('shows the patch card on Unit settings only to whoever may change it, with what the unit shows now', function () {
        storedPatch($this->company->id, PatchFixtures::png(16, 16));

        $this->actingAs($this->sl)->get("/unit-settings/{$this->section->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('UnitSettings')
            ->where('can.editPatch', true)
            ->where('settings.patch.address', route('unit.patch', ['unit' => $this->section->id]))
            ->where('settings.patch.current.own', false)
            ->where('settings.patch.current.from', 'C/2-7'));

        // A view-as preview changes nothing, so it gets neither the card nor its data.
        $admin = User::factory()->admin()->serving()->create();
        $this->actingAs($admin)->post('/view-as', ['kind' => 'unit', 'id' => $this->section->id])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get("/unit-settings/{$this->section->id}")->assertInertia(fn (Assert $page) => $page
            ->where('can.editPatch', false)
            ->where('settings.patch', null));
    });
});

describe('uploading', function () {
    it('refuses what is not a still PNG, JPEG or WebP, whatever the file is called, and writes nothing', function (string $bytes, string $name, string $message) {
        uploadPatch($this, $this->sl, $this->section->id, $bytes, $name)->assertSessionHasErrors('patch');
        expect(session('errors')->first('patch'))->toContain($message);

        expect(UnitPatch::query()->count())->toBe(0);
        expect(Storage::disk(UnitPatchFiles::DISK)->allFiles())->toBe([]);
        expect(AuditLogEntry::query()->count())->toBe(0);
    })->with([
        'an SVG called .png' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'patch.png', 'Use a PNG, JPEG or WebP image'],
        'a PHP script called .jpg' => ['<?php system($_GET["c"]); ?>', 'patch.jpg', 'Use a PNG, JPEG or WebP image'],
        'an HTML page called .webp' => ['<html><script>alert(1)</script></html>', 'x.webp', 'Use a PNG, JPEG or WebP image'],
        'an animated PNG' => [PatchFixtures::apng(), 'patch.png', 'Animated images'],
        'a decompression bomb' => [PatchFixtures::pngClaiming(50_000, 50_000), 'patch.png', 'at most 2000 pixels'],
    ]);

    it('refuses a file over 2 MB before reading it', function () {
        $this->actingAs($this->sl)->post("/units/{$this->section->id}/patch", ['patch' => UploadedFile::fake()->create('big.png', 2049, 'image/png')])
            ->assertSessionHasErrors(['patch' => 'The image is larger than 2 MB. Save it smaller and try again.']);
    });

    it('takes one upload a minute per person', function () {
        $post = fn () => $this->actingAs($this->sl)->post("/units/{$this->section->id}/patch", ['patch' => UploadedFile::fake()->createWithContent('patch.svg', '<svg/>')]);

        $post()->assertSessionHasErrors('patch');
        $post()->assertStatus(429);
        $this->actingAs($this->co)->post("/units/{$this->section->id}/patch", [])->assertSessionHasErrors('patch');
    });

    it('refuses a request with no file', function () {
        $this->actingAs($this->sl)->post("/units/{$this->section->id}/patch", ['patch' => 'not a file'])->assertSessionHasErrors('patch');
    });
});

describe('saving with GD', function () {
    beforeEach(fn () => extension_loaded('gd') || $this->markTestSkipped('needs GD, as production and CI have'));

    it('saves only the portal\'s PNG redrawing under a made-up name, audited, and replaces it cleanly', function () {
        $hostile = PatchFixtures::png(40, 80, ['tEXt' => "Comment\0<?php echo 1; ?>"], trailer: '<script>alert(1)</script>');

        uploadPatch($this, $this->sl, $this->section->id, $hostile, '../../evil.php.png')->assertSessionHasNoErrors()->assertRedirect();

        $patch = UnitPatch::query()->sole();
        $files = Storage::disk(UnitPatchFiles::DISK)->allFiles();
        expect($files)->toBe([$patch->path])
            ->and($patch->path)->toMatch('/^[A-Za-z0-9]{40}\.png$/')
            ->and([$patch->width, $patch->height])->toBe([100, 200])
            ->and($patch->updated_by)->toBe($this->sl->id);
        $stored = Storage::disk(UnitPatchFiles::DISK)->get($patch->path);
        expect($stored)->not->toContain('<?php')->and($stored)->not->toContain('script')->and(PatchImage::type($stored))->toBe('png');
        expect(AuditLogEntry::query()->where('action', 'unit.patch_saved')->count())->toBe(1);

        // The same picture again changes nothing; a new one replaces the file, and the old file goes.
        uploadPatch($this, $this->sl, $this->section->id, $hostile)->assertRedirect();
        expect(AuditLogEntry::query()->where('action', 'unit.patch_saved')->count())->toBe(1);

        uploadPatch($this, $this->sl, $this->section->id, PatchFixtures::png(100, 100))->assertRedirect();
        $new = UnitPatch::query()->sole();
        expect($new->path)->not->toBe($patch->path)->and(Storage::disk(UnitPatchFiles::DISK)->allFiles())->toBe([$new->path]);
    });

    it('lets the company commander set one for the whole company, and the section leader remove only their own', function () {
        uploadPatch($this, $this->co, $this->company->id, PatchFixtures::png(64, 64))->assertRedirect();
        uploadPatch($this, $this->sl, $this->section->id, PatchFixtures::png(32, 64))->assertRedirect();

        $this->actingAs($this->sl)->delete("/units/{$this->section->id}/patch")->assertRedirect();
        $this->actingAs($this->sl)->delete("/units/{$this->company->id}/patch")->assertForbidden();

        expect(UnitPatch::query()->pluck('unit_id')->all())->toBe([$this->company->id]);
        expect(Storage::disk(UnitPatchFiles::DISK)->allFiles())->toHaveCount(1);
        expect(AuditLogEntry::query()->where('action', 'unit.patch_removed')->count())->toBe(1);
        $this->get("/patches/{$this->section->id}.png")->assertOk();
    });
});

describe('the wiki import', function () {
    beforeEach(function () {
        $this->admin = User::factory()->admin()->create();
        $this->page = <<<'HTML'
            <table class="wikitable">
              <tr><td><img src="/images/1/1c/C-2-7HQ_Small.png"></td><td>Company Headquarters</td></tr>
              <tr><td><img src="/images/3/3e/1-1-C-2-7_1026.png"></td><td>Alpha Section</td><td>Phantoms</td></tr>
              <tr><td><img src="https://wiki.7cav.us/images/6/68/Horse-Patch.png"></td><td>Bravo Section</td><td>Dark Horse</td></tr>
              <tr><td><img src="https://evil.example/images/x.png"></td><td>Nobody</td></tr>
            </table>
            HTML;
    });

    it('ties rows to units by an image named after the designation, else by the nickname, and only wiki images', function () {
        $rows = ImportWikiPatchesHandler::rows($this->page);

        expect(count($rows))->toBe(3);
        expect(ImportWikiPatchesHandler::imageFor($this->section, $rows))->toBe('/images/3/3e/1-1-C-2-7_1026.png');
        expect(ImportWikiPatchesHandler::imageFor($this->other, $rows))->toBe('https://wiki.7cav.us/images/6/68/Horse-Patch.png');
        // The platoon's designation is inside the section's file name, but not as a whole token.
        expect(ImportWikiPatchesHandler::imageFor($this->platoon, $rows))->toBeNull();
        expect(ImportWikiPatchesHandler::pageTitle('C/2-7'))->toBe('Charlie_Company_C/2-7')
            ->and(ImportWikiPatchesHandler::pageTitle('B/ACD'))->toBe('Bravo_Company_B/ACD')
            ->and(ImportWikiPatchesHandler::pageTitle('1/C/2-7'))->toBeNull();
    });

    it('is for Admins only', function () {
        expect(fn () => app(ImportWikiPatchesHandler::class)->handle($this->co))->toThrow(AuthorizationException::class);
    });

    it('lists what it would import on a dry run, and fetches no image', function () {
        $mock = MockClient::global(['wiki.7cav.us/wiki/*' => MockResponse::make($this->page)]);

        $result = app(ImportWikiPatchesHandler::class)->handle($this->admin, dryRun: true);

        expect($result->imported)->toBe(['1/1/C/2-7', '2/1/C/2-7'])
            ->and($result->unmatched)->toContain('C/2-7', '1/C/2-7');
        $mock->assertSentCount(1);
        expect(UnitPatch::query()->count())->toBe(0);
    });

    it('reports a page it cannot read, a redirect included, and saves nothing', function () {
        MockClient::global(['wiki.7cav.us/wiki/*' => MockResponse::make('', 302, ['Location' => 'https://evil.example/'])]);

        $result = app(ImportWikiPatchesHandler::class)->handle($this->admin);

        expect($result->failed)->toHaveKey('1/1/C/2-7')->and(UnitPatch::query()->count())->toBe(0);
    });

    it('refuses a wiki image that is not an image, through the same checks as an upload', function () {
        MockClient::global([
            'wiki.7cav.us/wiki/*' => MockResponse::make($this->page),
            'wiki.7cav.us/images/*' => MockResponse::make('<svg onload="alert(1)"/>'),
        ]);

        $result = app(ImportWikiPatchesHandler::class)->handle($this->admin);

        expect($result->failed)->toMatchArray(['1/1/C/2-7' => 'Use a PNG, JPEG or WebP image. Other files, SVG and GIF included, are not taken.'])
            ->and(UnitPatch::query()->count())->toBe(0);
    });

    it('imports each matched image, audited with the Admin as actor, and keeps patches units already have', function () {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('needs GD, as production and CI have');
        }
        storedPatch($this->other->id, PatchFixtures::png(16, 16));
        MockClient::global([
            'wiki.7cav.us/wiki/*' => MockResponse::make($this->page),
            'wiki.7cav.us/images/*' => MockResponse::make(PatchFixtures::png(60, 60)),
        ]);

        $result = app(ImportWikiPatchesHandler::class)->handle($this->admin);

        expect($result->imported)->toBe(['1/1/C/2-7'])->and($result->kept)->toBe(['2/1/C/2-7']);
        $patch = UnitPatch::query()->where('unit_id', $this->section->id)->sole();
        expect($patch->source)->toBe('wiki')->and($patch->source_url)->toBe('https://wiki.7cav.us/images/3/3e/1-1-C-2-7_1026.png');
        expect(AuditLogEntry::query()->where('action', 'unit.patch_imported')->where('actor_id', $this->admin->id)->count())->toBe(1);
    });
});
