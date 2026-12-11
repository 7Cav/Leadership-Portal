<?php

namespace App\Http\Controllers;

use App\Repositories\TrooperRepository;
use Illuminate\Http\RedirectResponse;

/**
 * `/security/report`, the link security.txt gives a member for a sensitive report: a redirect to the 7cav.us direct
 * message form with the recipients, the title and the report template filled in. The recipients are the fixed
 * contacts (`portal.security.contacts`) plus whoever holds the contact billets (S6 1IC, S6 2IC) in the synced roster
 * now, each name once, so the link follows the S6 leadership without anyone editing the file. Public: 7cav.us asks
 * for its own sign-in.
 */
class SecurityReportController extends Controller
{
    public const TITLE = 'Leadership portal sensitive bug report';

    /** The same fields security.txt lists. */
    public const TEMPLATE = "What happened:\n\nWhere (page or link):\n\nSteps to get there:\n1. \n\nWhat someone could do with it:\n";

    /** Where 7cav.us starts a direct message; it reads `to`, `title` and `message` from the query string. */
    private const PM_URL = 'https://7cav.us/direct-messages/add';

    public function __invoke(TrooperRepository $troopers): RedirectResponse
    {
        $query = http_build_query([
            'to' => implode(',', $this->recipients($troopers)),
            'title' => self::TITLE,
            'message' => self::TEMPLATE,
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect()->away(self::PM_URL.'?'.$query);
    }

    /**
     * The fixed contacts, then the holders of the contact billets, each name once (ignoring case).
     *
     * @return list<string>
     */
    private function recipients(TrooperRepository $troopers): array
    {
        $names = array_map(fn ($name) => trim((string) $name), (array) config('portal.security.contacts', []));
        foreach ($troopers->servingUsernamesByBillet(array_values((array) config('portal.security.contact_billets', []))) as $holders) {
            array_push($names, ...$holders);
        }

        $seen = [];
        $recipients = [];
        foreach ($names as $name) {
            $key = mb_strtolower($name);
            if ($name !== '' && ! isset($seen[$key])) {
                $seen[$key] = true;
                $recipients[] = $name;
            }
        }

        return $recipients;
    }
}
