<?php

namespace App\Commands\Attendance;

use App\Integration\Cavbot\CavbotApi;
use App\Models\CommandRole;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Notifications\RollcallReplied;
use App\Repositories\UnitCommandMappingRepository;
use App\Repositories\UnitLeadRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells a section's leaders about the new "can't attend" and make-up replies a read of the roll call threads found
 * ({@see ReadRollcallRepliesHandler}, {@see RollcallReplyAlert}), so they need not wait to see them on the page.
 *
 * Who: the section's leaders with a portal account, the Section Leader (its lead, an acting lead included) and the
 * Assistant Section Leader (the billet mapped to the section that names an ASL). A section with neither tells its
 * platoon's leaders the same way (the Platoon Leader and the Platoon Sergeant), and no one further up. The trooper who
 * replied is never told about their own reply.
 *
 * How: each alert is one notification in the bell ({@see RollcallReplied}), linked to the trooper's card on the roll
 * call. When cavbot2 is set up ({@see CavbotApi::isConfigured()}), each leader also gets one Discord direct message for
 * the whole read, listing every alert for them, queued ({@see SendRollcallReplyDirectMessage}).
 *
 * It runs after the read has written and let go of its lock, and nothing it does can fail the read: an error is
 * logged and the read's result stands. A run that stopped on an error tells no one; the replies it stored are not new
 * to the next read either.
 */
class RollcallReplyAlerts
{
    public function __construct(
        private readonly UnitRepository $units,
        private readonly UnitLeadRepository $leads,
        private readonly UnitCommandMappingRepository $commands,
        private readonly UserRepository $users,
        private readonly CavbotApi $cavbot,
    ) {}

    /** @param  list<RollcallReplyAlert>  $alerts */
    public function send(array $alerts): void
    {
        if ($alerts === []) {
            return;
        }

        try {
            $this->deliver($alerts);
        } catch (Throwable $e) {
            Log::error('Roll call reply alerts were not sent.', ['alerts' => count($alerts), 'exception' => class_basename($e).': '.$e->getMessage()]);
        }
    }

    /** @param  list<RollcallReplyAlert>  $alerts */
    private function deliver(array $alerts): void
    {
        $leadersBySection = [];
        /** @var array<int, array{user: User, alerts: list<RollcallReplyAlert>}> $byLeader */
        $byLeader = [];

        foreach ($alerts as $alert) {
            $leaders = ($leadersBySection[$alert->sectionId] ??= $this->leadersOf($alert->sectionId))
                ->reject(fn (User $user) => $alert->trooperCavId !== null && (int) $user->cav_id === $alert->trooperCavId)
                ->values();

            if ($leaders->isEmpty()) {
                continue;
            }

            Notification::send($leaders, new RollcallReplied($alert->message(), $alert->url()));

            foreach ($leaders as $leader) {
                $byLeader[$leader->id]['user'] = $leader;
                $byLeader[$leader->id]['alerts'][] = $alert;
            }
        }

        if (! $this->cavbot->isConfigured()) {
            return;
        }

        foreach ($byLeader as ['user' => $leader, 'alerts' => $theirs]) {
            dispatch(new SendRollcallReplyDirectMessage(
                $leader->forum_user_id === null ? null : (int) $leader->forum_user_id,
                (string) $leader->username,
                self::directMessage($theirs),
                count($theirs) === 1 ? $theirs[0]->url(absolute: true) : self::rollcallUrl($theirs[0]),
            ));
        }
    }

    /**
     * The portal accounts of the section's SL and ASL, else of its platoon's PL and PSG.
     *
     * @return Collection<int, User>
     */
    private function leadersOf(int $sectionId): Collection
    {
        $section = $this->units->find($sectionId);
        $platoon = $section?->parent_id === null ? null : $this->units->find($section->parent_id);

        foreach ([$section, $platoon?->type === UnitType::Platoon ? $platoon : null] as $unit) {
            if ($unit === null) {
                continue;
            }

            $users = $this->commandTeamUsers($unit);

            if ($users->isNotEmpty()) {
                return $users;
            }
        }

        return collect();
    }

    /**
     * The accounts of a unit's lead (by billet or acting) and of the rest of its command team by billet: SL and ASL of
     * a section, PL and PSG of a platoon.
     *
     * @return Collection<int, User>
     */
    private function commandTeamUsers(Unit $unit): Collection
    {
        $lead = $this->leads->leadsOf([$unit->id])->get($unit->id)?->trooper;
        $team = $this->commands->teamsOf([$unit->id])->get($unit->id, collect())
            ->filter(fn (Trooper $trooper) => CommandRole::fromBillet($trooper->billet, $unit->type) !== null);

        $cavIds = collect([$lead])->filter()->merge($team)
            ->map(fn (Trooper $trooper) => $trooper->cav_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $cavIds === [] ? collect() : $this->users->withCavIds($cavIds)->values();
    }

    /** @param  list<RollcallReplyAlert>  $alerts */
    private static function directMessage(array $alerts): string
    {
        if (count($alerts) === 1) {
            return $alerts[0]->message();
        }

        return count($alerts)." new roll call replies:\n".implode("\n", array_map(fn (RollcallReplyAlert $alert) => '- '.$alert->message(), $alerts));
    }

    /** The roll call of the first alert's section and week, for a message that lists several troopers. */
    private static function rollcallUrl(RollcallReplyAlert $alert): string
    {
        return route('rollcall.show', ['unit' => $alert->sectionId, 'week' => $alert->weekStart->toDateString()]);
    }
}
