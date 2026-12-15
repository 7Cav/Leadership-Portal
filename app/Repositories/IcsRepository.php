<?php

namespace App\Repositories;

use App\Models\ArtifactType;
use App\Models\IcsAutoAdd;
use App\Models\IcsBotSend;
use App\Models\IcsKindOverride;
use App\Models\IcsRecord;
use App\Models\IcsStart;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Sole DB access for `ics_records`, `ics_starts` and `ics_kind_overrides` (AD-2, AD-22): which troopers were sent their section's ICS (B/2-7
 * feedback), who last started on one, and the kind a leader picked for a trooper (07DEC26). The message itself is a template ({@see TemplateVersionRepository}). Written by the audited ICS Commands only.
 * Also the portal's (Epic 11): its sends (`ics_bot_sends`) and the leaders added to every new ICS conversation (`ics_auto_adds`).
 */
interface IcsRepository
{
    /**
     * Who among `$trooperIds` was sent the ICS of `$unitId`, keyed by trooper id, each with the user who marked it.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, IcsRecord>
     */
    public function recordsIn(int $unitId, array $trooperIds): Collection;

    public function findRecord(int $trooperId, int $unitId): ?IcsRecord;

    /** Mark the trooper as sent the unit's ICS at `$at`. Marking again keeps the first mark. */
    public function markSent(int $trooperId, int $unitId, CarbonInterface $at, ?int $by): IcsRecord;

    /** Take the mark off. Returns the removed row, or null when there was none. */
    public function unmark(int $trooperId, int $unitId): ?IcsRecord;

    /**
     * Who last started on the ICS of `$unitId` for each of `$trooperIds` since `$since`, keyed by trooper id, each with
     * the user who started it.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, IcsStart>
     */
    public function startsIn(int $unitId, array $trooperIds, CarbonInterface $since): Collection;

    /** Note that `$by` started on the trooper's ICS at `$at`; starting again moves the note to the newest leader. */
    public function start(int $trooperId, int $unitId, CarbonInterface $at, ?int $by): IcsStart;

    /**
     * The kinds leaders picked for `$trooperIds` in `$unitId`, keyed by trooper id.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, IcsKindOverride>
     */
    public function kindsIn(int $unitId, array $trooperIds): Collection;

    public function findKind(int $trooperId, int $unitId): ?IcsKindOverride;

    /** Set the trooper's ICS kind in the unit, replacing any earlier pick. */
    public function setKind(int $trooperId, int $unitId, ArtifactType $type, ?string $fromUnit, ?int $by): IcsKindOverride;

    /** Go back to the kind the portal read. Returns the removed row, or null when there was none. */
    public function clearKind(int $trooperId, int $unitId): ?IcsKindOverride;

    /**
     * The portal's sends for `$trooperIds` in `$unitId`, keyed by trooper id, each with who asked for it.
     *
     * @param  list<int>  $trooperIds
     * @return Collection<int, IcsBotSend>
     */
    public function botSendsIn(int $unitId, array $trooperIds): Collection;

    public function findBotSend(int $id): ?IcsBotSend;

    public function findBotSendFor(int $trooperId, int $unitId): ?IcsBotSend;

    /**
     * Queue the portal's send of the trooper's ICS: a new row, or a failed one made new again. Null, writing nothing, when the
     * trooper already has one that is not failed (queued, sending or sent), also when another leader queued it a moment
     * before: the unique row is the lock.
     *
     * @param  list<int>  $recipientIds
     * @param  ?array<string, int|null>  $acting
     */
    public function queueBotSend(int $trooperId, int $unitId, ?int $by, string $title, string $message, array $recipientIds, ?array $acting): ?IcsBotSend;

    /** Move a queued send to sending and count the attempt. Null, changing nothing, when it is not queued. */
    public function startBotSend(int $id): ?IcsBotSend;

    /**
     * The forum took it: the send is sent, with its conversation, and the trooper is marked sent by the portal for the leader
     * who asked, unless a leader marked them sent meanwhile. Returns the trooper's mark.
     */
    public function finishBotSend(int $id, int $conversationId, CarbonInterface $at): IcsRecord;

    /** It did not go: back to queued for another try, or failed with `$error` when `$final`. */
    public function failBotSend(int $id, string $error, bool $final): IcsBotSend;

    /**
     * People added to a sent conversation since it started.
     *
     * @param  list<int>  $forumUserIds
     */
    public function addBotRecipients(int $id, array $forumUserIds): IcsBotSend;

    /**
     * The auto-add rows on `$unitIds`, each with its user.
     *
     * @param  list<int>  $unitIds
     * @return Collection<int, IcsAutoAdd>
     */
    public function autoAddsOn(array $unitIds): Collection;

    public function findAutoAdd(int $userId, int $unitId): ?IcsAutoAdd;

    public function setAutoAdd(int $userId, int $unitId): IcsAutoAdd;

    /** Returns the removed row, or null when there was none. */
    public function clearAutoAdd(int $userId, int $unitId): ?IcsAutoAdd;
}
