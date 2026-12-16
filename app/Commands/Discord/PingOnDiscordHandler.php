<?php

namespace App\Commands\Discord;

use App\Authorization\ScopeResolver;
use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\CavbotUnavailable;
use App\Integration\Cavbot\Data\CavbotRecipient;
use App\Models\DiscordMessage;
use App\Models\RollcallSignature;
use App\Models\Trooper;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Repositories\DiscordRepository;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitLeadRepository;
use App\Repositories\UnitRepository;
use App\Support\Audit\AuditEnvelope;
use App\Support\Time\WeekLabel;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * "Ping on Discord" (Epic 9, 9.1): a leader asks cavbot2 to send one person a Discord direct message that says who is
 * asking, what for, and links to the page.
 *
 * - **Sign** ({@see PingOnDiscord::SIGN}): an unsigned trooper on this week's roll call of a section the leader may
 *   write. Troopers sign by replying on the forum, so the roll call must be posted with its thread, which the message
 *   links.
 * - **Post** ({@see PingOnDiscord::POST}): the leader of a section whose roll call is not posted yet, pinged by someone
 *   who may write the unit above it (the platoon leader and up). The message links the portal's roll call page.
 *
 * Only for the running week. A trooper with no forum account, or whose forum account has no Discord account linked as
 * far as the portal knows ({@see DiscordRepository::unlinked()}), is refused with why. The same ping to the same person
 * within an hour is refused with `confirm` until the leader confirms, and nobody is pinged more than
 * {@see self::DAILY_LIMIT} times in 24 hours, whoever asks. The ping is claimed under a lock before it is sent, so a
 * double click or two leaders at once send it once.
 *
 * Audited (AD-16): a ping cavbot2 took is logged in `discord_messages` inside the audit envelope as
 * `discord.ping.sign` or `discord.ping.post`, with its outcome (sent, or no Discord linked). A failed send leaves no
 * row: nothing went out, and the leader reads that.
 */
class PingOnDiscordHandler
{
    /** Minutes in which the same ping to the same person asks the leader to confirm. */
    public const RESEND_AFTER_MINUTES = 60;

    /** Pings one trooper may get in 24 hours, from everyone together. */
    public const DAILY_LIMIT = 3;

    public function __construct(
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly SectionPracticeRepository $practices,
        private readonly AttendanceRepository $attendance,
        private readonly UnitLeadRepository $leads,
        private readonly DiscordRepository $discord,
        private readonly AuditEnvelope $audit,
        private readonly CavbotApi $cavbot,
    ) {}

    /** Whether the portal offers pings at all: only with cavbot2 configured. */
    public function available(): bool
    {
        return $this->cavbot->isConfigured();
    }

    /**
     * @throws PingOnDiscordForbiddenException outside the actor's write scope
     * @throws DiscordPingRefusedException when nothing was sent
     */
    public function handle(User $actor, PingOnDiscord $command): DiscordPingResult
    {
        if (! in_array($command->reason, PingOnDiscord::REASONS, true)) {
            throw DiscordPingRefusedException::invalid('There is no such ping.');
        }

        $section = $this->units->find($command->sectionId);

        if ($section?->type !== UnitType::Section) {
            throw DiscordPingRefusedException::invalid('Pings are about a section\'s roll call.');
        }

        $sign = $command->reason === PingOnDiscord::SIGN;
        $gate = $sign ? $section->id : $section->parent_id;

        if ($gate === null || ! $this->scope->writeScope($actor)->contains($gate)) {
            throw new PingOnDiscordForbiddenException;
        }

        if (! $this->available()) {
            throw DiscordPingRefusedException::notConfigured();
        }

        $now = CarbonImmutable::now();
        $weekStart = WeekOf::start($command->week);

        if (! $weekStart->equalTo(WeekOf::start($now))) {
            throw DiscordPingRefusedException::invalid('Pings are only for this week\'s roll call.');
        }

        $practice = $this->practices->find($section->id, $weekStart);
        $callsign = $section->callsign ?? $section->name;

        if ($sign) {
            $trooper = $this->troopers->onRollcall($section, $weekStart)->troopers->firstWhere('id', $command->trooperId);

            if (! $trooper instanceof Trooper) {
                throw DiscordPingRefusedException::invalid('That trooper is not on this roll call.');
            }

            if ($practice === null || blank($practice->rollcall_thread_url)) {
                throw DiscordPingRefusedException::invalid('Post the roll call on the forum first: troopers sign by replying to its thread.');
            }

            $mark = $this->attendance->forPractice($practice)->firstWhere('trooper_id', $trooper->id);

            if (($mark?->rollcall ?? RollcallSignature::Unsigned) !== RollcallSignature::Unsigned) {
                throw DiscordPingRefusedException::invalid("{$trooper->display_name} has signed already.");
            }

            $url = (string) $practice->rollcall_thread_url;
        } else {
            if ($practice?->rollcall_posted_at !== null) {
                throw DiscordPingRefusedException::invalid("{$callsign}'s roll call is posted already.");
            }

            $trooper = $this->leads->leadsOf([$section->id])->get($section->id)?->trooper;

            if ($trooper === null) {
                throw DiscordPingRefusedException::invalid("{$callsign} has no section leader to ping.");
            }

            $url = route('rollcall.show', ['unit' => $section->id, 'week' => $weekStart->toDateString()]);
        }

        if (blank($trooper->username)) {
            throw DiscordPingRefusedException::invalid("{$trooper->display_name} has no forum account, so CavBot cannot find them on Discord.");
        }

        $unlinked = $trooper->forum_user_id === null ? [] : $this->discord->unlinked([(int) $trooper->forum_user_id]);

        if (isset($unlinked[(int) $trooper->forum_user_id])) {
            throw DiscordPingRefusedException::invalid("No Discord account is linked to {$trooper->display_name}'s forum account (CavBot, ".WeekLabel::date($unlinked[(int) $trooper->forum_user_id]).'). Ask them to link it in CavBot.');
        }

        $subject = PingOnDiscord::subject($section->id, $weekStart);
        $lock = Cache::lock("discord-ping:{$command->reason}:{$trooper->id}:{$subject}", 30);

        if (! $lock->get()) {
            throw DiscordPingRefusedException::busy();
        }

        try {
            if ($this->discord->countTo($trooper->id, PingOnDiscord::REASONS, $now->subDay()) >= self::DAILY_LIMIT) {
                throw DiscordPingRefusedException::limit($trooper->display_name, self::DAILY_LIMIT);
            }

            $last = $this->discord->latestTo([$trooper->id], $command->reason, $subject)->get($trooper->id);

            if (! $command->confirmed && $last !== null && $last->created_at->greaterThan($now->subMinutes(self::RESEND_AFTER_MINUTES))) {
                throw DiscordPingRefusedException::confirm($trooper->display_name, WeekLabel::zulu($last->created_at), $last->sender?->username ?? 'another leader');
            }

            try {
                $delivery = $this->cavbot->sendDirectMessages(
                    [new CavbotRecipient($trooper->forum_user_id === null ? null : (int) $trooper->forum_user_id, (string) $trooper->username)],
                    $this->message($actor, $sign, $callsign, $weekStart),
                    $url,
                    $command->reason,
                );
            } catch (CavbotUnavailable $e) {
                report($e);

                throw DiscordPingRefusedException::unavailable();
            }

            $outcome = $delivery->sent === [] && $delivery->unknown !== [] ? DiscordMessage::UNLINKED : DiscordMessage::SENT;

            /** @var DiscordMessage $logged */
            $logged = $this->audit->record($actor->id, $sign ? 'discord.ping.sign' : 'discord.ping.post', null, false, fn () => $this->discord->record(
                $command->reason,
                $trooper->forum_user_id === null ? null : (int) $trooper->forum_user_id,
                (string) $trooper->username,
                $trooper->id,
                null,
                $actor->id,
                $subject,
                $outcome,
            ));
            $logged->setRelation('sender', $actor);

            return new DiscordPingResult(
                $outcome === DiscordMessage::SENT
                    ? "Pinged {$trooper->display_name} on Discord."
                    : "Not sent: no Discord account is linked to {$trooper->display_name}'s forum account.",
                $logged,
            );
        } finally {
            $lock->release();
        }
    }

    /** The words of the ping; cavbot2 adds the link. */
    private function message(User $actor, bool $sign, string $callsign, CarbonImmutable $weekStart): string
    {
        $from = $actor->cav_id === null ? null : $this->troopers->byCavId([(int) $actor->cav_id])->get((int) $actor->cav_id);
        $who = $from?->display_name ?? (string) $actor->username;
        $week = WeekLabel::ending($weekStart);

        return $sign
            ? "{$who} asks you to sign {$callsign}'s roll call for the week ending {$week}. Reply on its forum thread."
            : "{$who} asks you to post {$callsign}'s roll call for the week ending {$week}.";
    }
}
