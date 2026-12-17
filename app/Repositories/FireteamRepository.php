<?php

namespace App\Repositories;

use App\Models\FireteamAssignment;
use App\Models\FireteamOrder;
use App\Models\FireteamSetting;
use App\Models\FlightSeat;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `fireteam_assignments`, `flight_seats` and `fireteam_settings` (AD-2): a section's unofficial
 * fireteams or flights and how a unit's rollcall post shows them. Written only by the audited fireteam Commands
 * (`SetFireteamRole`, `SetFlightSeat`, `SetSectionFireteamOptions`, `SetCompanyFireteamPolicy`); read by the rollcall.
 */
interface FireteamRepository
{
    /**
     * Every fireteam row of the section, keyed by `trooper_id`. Includes rows of troopers no longer placed there; the
     * caller reads them against the section's current troopers.
     *
     * @return Collection<int, FireteamAssignment>
     */
    public function assignmentsIn(int $sectionId): Collection;

    /**
     * Make the trooper the leader of the section's fireteam lettered `$team` (0 = Alpha; null leaves it unlettered). A
     * trooper who was a member of another fireteam leaves it; one who already led a fireteam keeps their members under
     * the new letter.
     */
    public function makeLeader(int $sectionId, int $trooperId, ?int $team = null): FireteamAssignment;

    /**
     * Write down the letters of leaders whose rows have none yet (`trooper_id => team`), so the letters they were
     * shown under stay theirs. Rows that are not leader rows, or already have a letter, are left alone.
     *
     * @param  array<int, int>  $teams
     */
    public function keepLetters(int $sectionId, array $teams): void;

    /**
     * Put the trooper in the fireteam the FTL `$leaderTrooperId` leads, moving them out of any other.
     */
    public function makeMember(int $sectionId, int $trooperId, int $leaderTrooperId): FireteamAssignment;

    /**
     * Take the trooper out of the section's fireteams. When they led one, its members are taken out with them, so no
     * row ever follows a trooper who is not an FTL. Returns the removed row (its attributes still set), or null when
     * the trooper had none.
     */
    public function remove(int $sectionId, int $trooperId): ?FireteamAssignment;

    /**
     * Every flight seat of the section, keyed by `trooper_id`. Includes rows of troopers no longer placed there; the
     * caller reads them against the section's current troopers.
     *
     * @return Collection<int, FlightSeat>
     */
    public function seatsIn(int $sectionId): Collection;

    /**
     * Put the trooper in seat `$seat` of flight `$flight`, moving them out of any other seat. Returns null, writing
     * nothing, when another trooper holds that seat by the time the row is locked.
     */
    public function seat(int $sectionId, int $trooperId, int $flight, int $seat): ?FlightSeat;

    /**
     * Take the trooper out of the section's flights. Returns the removed row (its attributes still set), or null when
     * the trooper had none.
     */
    public function unseat(int $sectionId, int $trooperId): ?FlightSeat;

    /**
     * The unit's fireteam setting, or null when nothing was ever set for it.
     */
    public function settingFor(int $unitId): ?FireteamSetting;

    /**
     * Write the unit's fireteam setting, creating it if needed. Only the keys given change; a null value clears that
     * choice back to "not set".
     *
     * @param  array{fireteam_order?: ?FireteamOrder, show_fireteams?: ?bool, sl_asl_lead_fireteams?: ?bool, use_flights?: ?bool}  $values
     */
    public function updateSetting(int $unitId, array $values): FireteamSetting;
}
