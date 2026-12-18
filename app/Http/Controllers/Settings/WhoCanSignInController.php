<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\PageAccess;
use App\Authorization\PortalRole;
use App\Authorization\SignInRoster;
use App\Http\Controllers\Controller;
use App\Models\Trooper;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration > Who can sign in: every serving trooper checked against the sign-in rule ({@see PortalRole}), with
 * the roles that let each one in, and the titles that count by name with who holds them now, so an Admin can answer
 * "why can't I sign in" and see a listed title that matches nobody. Admin only, like the audit log (AD-6); read only,
 * so there is no Command. The checking is {@see SignInRoster}'s.
 */
class WhoCanSignInController extends Controller
{
    public function __construct(
        private readonly SignInRoster $roster,
        private readonly PortalRole $role,
        private readonly PageAccess $pages,
    ) {}

    public function index(Request $request): Response
    {
        // `actsAsAdmin`: an Admin previewing a leader sees what that leader would, which is no such page.
        $this->pages->adminSetting($request->user(), 'Only an Admin may open this page.')->orAbort();

        ['people' => $people, 'troopers' => $troopers] = $this->roster->read();

        return Inertia::render('Settings/WhoCanSignIn', [
            'people' => $people->map(fn (array $person) => self::person($person['trooper'], $person['user'], $person['reasons']))->values(),
            'titles' => collect($this->roster->titles($troopers))->map(fn (array $row) => [
                'title' => $row['title'],
                'kind' => $row['kind'],
                'holders' => collect($row['holders'])->map(fn (Trooper $trooper) => [
                    'trooperId' => $trooper->id,
                    'name' => $trooper->display_name,
                    // The billet that matched the title, which may be a secondary one.
                    'billet' => collect($trooper->billets())->first(fn (string $billet) => PortalRole::titleMatches($billet, $row['title'])) ?? $trooper->billet,
                ])->values(),
            ])->values(),
            'servingCount' => $troopers->count(),
            // Off (SIGN_IN_REQUIRES_ROLE=false), every serving trooper signs in: the page then shows who would pass.
            'ruleOn' => $this->role->required(),
        ]);
    }

    /**
     * One row: a serving trooper (with their account, if they have signed in), or an Admin by the flag with no serving
     * milpac, keyed by milpac or by account.
     *
     * @param  list<array{key: string, detail: ?string}>  $reasons
     * @return array<string, mixed>
     */
    private static function person(?Trooper $trooper, ?User $user, array $reasons): array
    {
        return [
            'key' => $trooper !== null ? "t{$trooper->id}" : "u{$user?->id}",
            'trooperId' => $trooper?->id,
            'name' => $trooper?->display_name ?? $user?->username,
            'billet' => $trooper?->billet,
            // The secondary billets' titles, in Cav's order (the primary left out).
            'secondaryBillets' => $trooper === null ? [] : array_values(array_slice($trooper->billets(), filled($trooper->billet) ? 1 : 0)),
            // Never signed in: no account is linked to the milpac yet.
            'account' => $user !== null,
            // The forum name they sign in with, when it is not the name on their milpac.
            'signsInAs' => $user !== null && $trooper !== null && mb_strtolower((string) $user->username) !== mb_strtolower((string) $trooper->username) ? $user->username : null,
            'reasons' => $reasons,
        ];
    }
}
