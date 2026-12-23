<?php

namespace App\Commands\Discord;

use App\Models\DiscordSubscription;
use App\Models\User;
use App\Repositories\DiscordRepository;
use App\Support\Audit\AuditEnvelope;

/**
 * Turns one kind of Discord message from CavBot on or off for the person themselves (Epic 9): reminders (9.3) or
 * copies of their notifications (9.4). Both start off. Kept by their forum account, which is what cavbot2 messages.
 * Audited as `discord.subscription.on` or `discord.subscription.off`. Who may change it (only the person, signed in as
 * themselves) is the controller's gate.
 */
class SetDiscordSubscription
{
    public function __construct(
        private readonly DiscordRepository $discord,
        private readonly AuditEnvelope $audit,
    ) {}

    /**
     * The topics now on for them.
     *
     * @return list<string>
     */
    public function handle(User $user, string $topic, bool $on): array
    {
        if (! in_array($topic, DiscordSubscription::TOPICS, true)) {
            throw new \InvalidArgumentException("No Discord topic {$topic}.");
        }

        $forumUserId = (int) $user->forum_user_id;

        if (in_array($topic, $this->discord->topicsOf($forumUserId), true) !== $on) {
            $this->audit->record($user->id, $on ? 'discord.subscription.on' : 'discord.subscription.off', null, false,
                fn () => $this->discord->setSubscription($forumUserId, $topic, $on, DiscordSubscription::VIA_PORTAL));
        }

        return $this->discord->topicsOf($forumUserId);
    }
}
