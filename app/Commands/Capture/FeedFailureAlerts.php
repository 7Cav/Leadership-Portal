<?php

namespace App\Commands\Capture;

use App\Models\TelemetryInterface;
use App\Notifications\FeedFailing;
use App\Repositories\GameRepository;
use App\Repositories\TelemetryConnectionRepository;
use App\Repositories\TelemetryReadStreak;
use App\Repositories\TrooperRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Notification;

/**
 * Records each read of an attendance feed and tells S6 when one keeps failing: the capture run and Test connection
 * record every outcome here, in place of the repository, so a feed that is down is noticed before a leader finds a roll
 * call with no server data.
 *
 * When a source fails `portal.feed_alerts.after_failures` reads in a row (3 by default; 0 turns the alert off), the
 * serving holders of `portal.feed_alerts.billets` (S6 1IC, S6 2IC) who have a portal account are told in the bell
 * ({@see FeedFailing}), once for that run of failures. When it answers again they are told that too. One answer ends the
 * run, so a feed that fails now and then never alerts. A source named otherwise than its interface (a test double) has
 * no row to keep and is skipped, as before. The message names the game, the interface, the server and the typed
 * reason, never a key or an address (AD-23).
 */
class FeedFailureAlerts
{
    public function __construct(
        private readonly TelemetryConnectionRepository $connections,
        private readonly GameRepository $games,
        private readonly TrooperRepository $troopers,
        private readonly UserRepository $users,
    ) {}

    /** Record one read of `$source`, a source of `$serverLabel` read for game `$gameId`, and alert when it is due. */
    public function record(int $gameId, string $serverLabel, CaptureSource $source, bool $succeeded, ?string $reason): void
    {
        if (($interface = TelemetryInterface::tryFrom($source->name)) === null) {
            return;
        }

        $after = (int) config('portal.feed_alerts.after_failures', 0);
        $streak = $this->connections->record($gameId, $source->gameServerId, $interface, $succeeded, $reason, $after > 0 ? $after : null);

        if ($streak->alertDue) {
            $this->tell($this->failingMessage($gameId, $serverLabel, $interface, $streak, (string) $reason), false);
        } elseif ($streak->recovered) {
            $this->tell($this->recoveredMessage($gameId, $serverLabel, $interface, $streak), true);
        }
    }

    private function failingMessage(int $gameId, string $serverLabel, TelemetryInterface $interface, TelemetryReadStreak $streak, string $reason): string
    {
        return sprintf(
            '%s: %s has failed %d reads in a row since %s (%s). Check it on Games and servers.',
            $this->gameName($gameId),
            $this->feed($serverLabel, $interface),
            $streak->failures,
            self::when($streak->failingSince),
            $reason === '' ? 'no reason given' : $reason,
        );
    }

    private function recoveredMessage(int $gameId, string $serverLabel, TelemetryInterface $interface, TelemetryReadStreak $streak): string
    {
        return sprintf(
            '%s: %s answers again, after %d failed %s since %s.',
            $this->gameName($gameId),
            $this->feed($serverLabel, $interface),
            $streak->failures,
            $streak->failures === 1 ? 'read' : 'reads',
            self::when($streak->failingSince),
        );
    }

    /** "the CRCON feed of Hell Let Loose (WW2) server": the server's label with the interface that read it. */
    private function feed(string $serverLabel, TelemetryInterface $interface): string
    {
        return "the {$interface->label()} feed of {$serverLabel}";
    }

    private function gameName(int $gameId): string
    {
        return $this->games->find($gameId)?->name ?? 'A game';
    }

    /** The portal's date and Zulu time: 15DEC26 0105Z. */
    private static function when(?DateTimeImmutable $moment): string
    {
        return $moment === null ? 'then' : strtoupper($moment->setTimezone(new DateTimeZone('UTC'))->format('dMy Hi')).'Z';
    }

    private function tell(string $message, bool $recovered): void
    {
        $holders = $this->troopers->servingCavIdsByBillet(array_values((array) config('portal.feed_alerts.billets', [])));
        $recipients = $this->users->withCavIds($holders);

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new FeedFailing($message, route('settings.games', ['tab' => 'servers'], false), $recovered));
    }
}
