<?php

namespace App\Sync;

/**
 * Cav answered the serving rosters with so few of the cached serving troopers that believing it would depart more of
 * them in one sync than a real week ever does (#1020). Believing it would mark them inactive, end their oversight and,
 * once a later sync brought them back, read every one of them as a re-enlistment, so the run is refused instead and
 * nothing is written (AD-4: a sync never wipes the cache on the strength of a bad response).
 */
class RosterExodusException extends RefusedRosterException
{
    public static function wouldDepart(int $departing, int $serving, int $limit): self
    {
        return new self(sprintf(
            'Cav\'s roster would mark %d of %d serving troopers departed, more than the %d one sync may depart. '
                .'Refusing the sync and writing nothing; the next run will retry. If they really left, run '
                .'php artisan portal:sync-roster --now --accept-departures once.',
            $departing,
            $serving,
            $limit,
        ));
    }
}
