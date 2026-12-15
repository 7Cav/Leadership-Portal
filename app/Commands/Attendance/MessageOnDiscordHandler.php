<?php

namespace App\Commands\Attendance;

use App\Authorization\ScopeResolver;
use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\CavbotUnavailable;
use App\Integration\Cavbot\Data\CavbotRecipient;
use App\Kpi\AutoExcused;
use App\Kpi\KpiService;
use App\Kpi\TrooperAttendance;
use App\Loa\LoaCoverage;
use App\Models\Attendance;
use App\Models\AttendanceStatus;
use App\Models\RollcallSignature;
use App\Models\SectionPractice;
use App\Models\Trooper;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekLabel;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * "Message on Discord" on the roll call's signatures step (0.9.0 "PM the unsigned"): one Discord direct message to each
 * trooper of the section who has not signed this week, or to each who still owes a make-up, sent by cavbot2 through
 * {@see CavbotApi}. The forum PM link beside it needs no server; this is its Discord twin, offered only while cavbot2
 * is configured ({@see available()}).
 *
 * **Who.** Worked out here from the week's marks, never taken from the page, by the same rules the page lists them by:
 * - `unsigned`: on the roll call with no signature yet (no row, or `unsigned`), leaving out a trooper whose leave
 *   covers the week ({@see LoaCoverage}, or an older stored `loa` mark) and one excused automatically
 *   ({@see AutoExcused}), who are not expected to sign. Only while the week's signatures are open: the running week
 *   (next week's open when it starts, as on the page).
 * - `makeup`: on the roll call and owing a make-up in the KPI window ({@see TrooperAttendance::$makeupOwedWeeks}),
 *   the same list as the page's "owe a make-up" count.
 *
 * Either way a trooper with no forum account is left out and named in the answer: cavbot2 finds the Discord account
 * through the forum one ({@see CavbotRecipient}).
 *
 * **Once an hour.** A second message of the same kind for the same section-week within an hour is refused, with who
 * sent the first and when, so two leaders of one section (or a double click) do not message a trooper twice. It is a
 * refusal, not a question: the leader sends again after the hour. The hour is claimed atomically in the cache
 * ({@see claim()}) before cavbot2 is called, so a second request is refused even while the first is still sending,
 * and even when the week has no practice row yet; a send that fails gives the claim back.
 *
 * **Audit.** A send cavbot2 took is an audit entry on the week's practice (AD-16), `rollcall.discord.unsigned` or
 * `rollcall.discord.makeup`, with the outcome as its note; the hour is also read back from those entries, should the
 * cache be cleared. A refused or failed send leaves none: nothing went out. The practice row is created if the week has
 * none yet, as marking does.
 *
 * Refuses a section outside the actor's write scope (AD-8), a unit that is not a section and a week before the floor.
 * Every cavbot2 failure becomes {@see DiscordMessageRefusedException::unavailable()}: the leader reads that nothing was
 * sent, and nothing else waits on the bot.
 */
class MessageOnDiscordHandler
{
    /** Minutes before the same message may go out again for the same section-week. */
    public const RESEND_AFTER_MINUTES = 60;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly SectionPracticeRepository $practices,
        private readonly AttendanceRepository $attendance,
        private readonly LoaCoverage $loaCoverage,
        private readonly AutoExcused $autoExcused,
        private readonly KpiService $kpis,
        private readonly AuditLogRepository $auditLog,
        private readonly AuditEnvelope $audit,
        private readonly CavbotApi $cavbot,
    ) {}

    /** Whether the roll call offers "Message on Discord" at all: only with cavbot2 configured. */
    public function available(): bool
    {
        return $this->cavbot->isConfigured();
    }

    /**
     * @throws MessageOnDiscordForbiddenException outside the actor's write scope
     * @throws InvalidAttendanceMarkException when the unit is not a section, or the week is before `WeekOf::floor()`
     * @throws DiscordMessageRefusedException when nothing was sent: not configured, unreachable, sent within the hour,
     *                                        signatures closed, or nobody to message
     */
    public function handle(User $actor, MessageOnDiscord $command): DiscordMessageResult
    {
        if (! $this->scope->writeScope($actor)->contains($command->sectionId)) {
            throw new MessageOnDiscordForbiddenException;
        }

        if (! $this->available()) {
            throw DiscordMessageRefusedException::notConfigured();
        }

        $section = $this->units->find($command->sectionId);

        if ($section?->type !== UnitType::Section) {
            throw InvalidAttendanceMarkException::notASection($command->sectionId);
        }

        $weekStart = WeekOf::start($command->week);

        if (WeekOf::isBeforeFloor($weekStart)) {
            throw InvalidAttendanceMarkException::weekBeforeFloor($weekStart);
        }

        $unsigned = $command->kind === MessageOnDiscord::UNSIGNED;
        $now = CarbonImmutable::now();

        if ($unsigned && ! $weekStart->equalTo(WeekOf::start($now))) {
            throw DiscordMessageRefusedException::closed();
        }

        $who = $unsigned ? 'The unsigned' : 'Troopers who owe a make-up';
        $action = 'rollcall.discord.'.$command->kind;
        $practice = $this->practices->find($section->id, $weekStart);

        if ($practice !== null) {
            $this->refuseWithinTheHour($practice, $action, $who, $now);
        }

        $troopers = $unsigned ? $this->unsigned($section, $weekStart, $practice) : $this->owingMakeup($section, $weekStart);

        if ($troopers->isEmpty()) {
            throw DiscordMessageRefusedException::nobody($unsigned ? 'is still unsigned' : 'owes a make-up');
        }

        [$reachable, $noForum] = $troopers->partition(fn (Trooper $trooper) => filled($trooper->username));
        $recipients = $reachable->map(fn (Trooper $trooper) => new CavbotRecipient($trooper->forum_user_id, (string) $trooper->username))->values()->all();
        $byKey = $reachable->keyBy(fn (Trooper $trooper) => $trooper->forum_user_id !== null ? (string) $trooper->forum_user_id : (string) $trooper->username);

        if ($recipients === []) {
            throw DiscordMessageRefusedException::noForumAccount($noForum->map->display_name->values()->all());
        }

        $slot = $this->claim($section->id, $weekStart, $command->kind, $actor, $who, $now);

        try {
            $delivery = $this->cavbot->sendDirectMessages(
                $recipients,
                $this->message($command->kind, $weekStart),
                $practice?->rollcall_thread_url ?: route('rollcall.show', ['unit' => $section->id, 'week' => $weekStart->toDateString()]),
                'rollcall-'.$command->kind,
            );
        } catch (CavbotUnavailable $e) {
            report($e);
            Cache::forget($slot);

            throw DiscordMessageRefusedException::unavailable();
        } catch (Throwable $e) {
            Cache::forget($slot);

            throw $e;
        }

        $result = new DiscordMessageResult(
            count($delivery->sent),
            array_values(array_map(fn (string $key) => $byKey->get($key)?->display_name ?? $key, $delivery->unknown)),
            $noForum->map->display_name->values()->all(),
        );

        $this->audit->recordEvent($actor->id, $action, $practice ?? $this->practices->findOrCreate($section->id, $weekStart), [$result->summary()]);

        return $result;
    }

    /** @throws DiscordMessageRefusedException when the same message went out for this practice within the hour */
    private function refuseWithinTheHour(SectionPractice $practice, string $action, string $who, CarbonImmutable $now): void
    {
        $last = $this->auditLog->forTarget($practice, [$action])->last();

        if ($last !== null && $last->created_at->greaterThan($now->subMinutes(self::RESEND_AFTER_MINUTES))) {
            throw DiscordMessageRefusedException::recent($who, WeekLabel::zulu($last->created_at), $last->actor?->username ?? 'another leader');
        }
    }

    /**
     * Claims the section-week's hour for this kind of message before anything is sent: `Cache::add` succeeds for one
     * request only, so a second one (another leader, a double click) is refused while the first is still with cavbot2.
     * Holds who claimed it and when, for the refusal. Returns the key, to give the claim back when the send fails.
     *
     * @throws DiscordMessageRefusedException when the slot is already taken
     */
    private function claim(int $sectionId, CarbonImmutable $weekStart, string $kind, User $actor, string $who, CarbonImmutable $now): string
    {
        $key = "rollcall.discord:{$sectionId}:{$weekStart->toDateString()}:{$kind}";

        if (! Cache::add($key, ['by' => $actor->username, 'at' => $now->getTimestamp()], self::RESEND_AFTER_MINUTES * 60)) {
            $held = Cache::get($key);

            throw DiscordMessageRefusedException::recent(
                $who,
                WeekLabel::zulu(CarbonImmutable::createFromTimestamp($held['at'] ?? $now->getTimestamp())),
                $held['by'] ?? 'another leader',
            );
        }

        return $key;
    }

    /**
     * Who on the roll call has not signed: no signature yet, not covered by leave, not excused automatically.
     *
     * @return Collection<int, Trooper>
     */
    private function unsigned(Unit $section, CarbonImmutable $weekStart, ?SectionPractice $practice): Collection
    {
        $troopers = $this->troopers->onRollcall($section, $weekStart)->troopers;
        $ids = $troopers->modelKeys();
        $marks = $practice === null ? collect() : $this->attendance->forPractice($practice)->keyBy('trooper_id');
        $covers = $this->loaCoverage->forTroopers($ids, $weekStart);
        $excused = $this->autoExcused->forTroopers($ids, $weekStart);

        return $troopers->toBase()->filter(function (Trooper $trooper) use ($marks, $covers, $excused) {
            /** @var Attendance|null $mark */
            $mark = $marks->get($trooper->id);

            return ($mark?->rollcall ?? RollcallSignature::Unsigned) === RollcallSignature::Unsigned
                && ! $covers[$trooper->id]->isCovered()
                && $mark?->status !== AttendanceStatus::Loa
                && ! isset($excused[$trooper->id]);
        })->values();
    }

    /**
     * Who on the roll call still owes a make-up, by the KPI service's one reading of it (AD-21).
     *
     * @return Collection<int, Trooper>
     */
    private function owingMakeup(Unit $section, CarbonImmutable $weekStart): Collection
    {
        $owing = $this->kpis->trooperAttendance($section, $weekStart)
            ->filter(fn (TrooperAttendance $row) => $row->makeupOwedWeeks !== [])
            ->keys();

        return $this->troopers->onRollcall($section, $weekStart)->troopers->toBase()
            ->filter(fn (Trooper $trooper) => $owing->contains($trooper->id))
            ->values();
    }

    /** The words of the message; cavbot2 adds the link. */
    private function message(string $kind, CarbonImmutable $weekStart): string
    {
        return $kind === MessageOnDiscord::UNSIGNED
            ? 'Please sign your section\'s roll call for the week ending '.WeekLabel::ending($weekStart).'.'
            : 'You owe a section practice make-up. Talk to your section leader to arrange one.';
    }
}
