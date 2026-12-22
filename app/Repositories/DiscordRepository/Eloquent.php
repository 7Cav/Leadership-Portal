<?php

namespace App\Repositories\DiscordRepository;

use App\Models\DiscordLink;
use App\Models\DiscordMessage;
use App\Models\DiscordSubscription;
use App\Repositories\DiscordRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class Eloquent implements DiscordRepository
{
    public function record(
        string $reason,
        ?int $forumUserId,
        ?string $username,
        ?int $trooperId,
        ?int $userId,
        ?int $senderId,
        ?string $subject,
        string $outcome,
    ): DiscordMessage {
        return DiscordMessage::query()->create([
            'reason' => $reason,
            'forum_user_id' => $forumUserId,
            'username' => $username,
            'trooper_id' => $trooperId,
            'user_id' => $userId,
            'sender_id' => $senderId,
            'subject' => $subject,
            'outcome' => $outcome,
        ]);
    }

    public function latestTo(array $trooperIds, string $reason, string $subject): Collection
    {
        if ($trooperIds === []) {
            return collect();
        }

        return DiscordMessage::query()
            ->with('sender')
            ->whereIn('trooper_id', $trooperIds)
            ->where('reason', $reason)
            ->where('subject', $subject)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->keyBy('trooper_id');
    }

    public function latestFor(string $reason, array $subjects): Collection
    {
        if ($subjects === []) {
            return collect();
        }

        return DiscordMessage::query()
            ->with('sender')
            ->where('reason', $reason)
            ->whereIn('subject', $subjects)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->keyBy('subject');
    }

    public function countTo(int $trooperId, array $reasons, CarbonImmutable $since): int
    {
        return DiscordMessage::query()
            ->where('trooper_id', $trooperId)
            ->whereIn('reason', $reasons)
            ->where('created_at', '>=', $since)
            ->count();
    }

    public function alreadySent(string $reason, string $subject, array $forumUserIds): array
    {
        if ($forumUserIds === []) {
            return [];
        }

        return DiscordMessage::query()
            ->where('reason', $reason)
            ->where('subject', $subject)
            ->whereIn('forum_user_id', $forumUserIds)
            ->distinct()
            ->pluck('forum_user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function unlinked(array $forumUserIds): array
    {
        $forumUserIds = array_values(array_unique(array_filter($forumUserIds, fn ($id) => $id !== null)));

        if ($forumUserIds === []) {
            return [];
        }

        $checks = DiscordLink::query()->whereIn('forum_user_id', $forumUserIds)->get()->keyBy('forum_user_id');
        // The last 60 days of messages are enough to know the latest answer; older ones were overtaken by a daily check.
        $latest = DiscordMessage::query()
            ->whereIn('forum_user_id', $forumUserIds)
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(60))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['forum_user_id', 'outcome', 'created_at'])
            ->keyBy('forum_user_id');

        $unlinked = [];

        foreach ($forumUserIds as $id) {
            /** @var DiscordLink|null $check */
            $check = $checks->get($id);
            /** @var DiscordMessage|null $message */
            $message = $latest->get($id);

            // Whichever was learned last wins: the link check, or the answer to the latest message.
            $fromMessage = $message !== null && ($check === null || $message->created_at->greaterThan($check->checked_at));

            if ($fromMessage && $message->outcome === DiscordMessage::UNLINKED) {
                $unlinked[$id] = $message->created_at;
            } elseif (! $fromMessage && $check !== null && ! $check->linked) {
                $unlinked[$id] = $check->checked_at;
            }
        }

        return $unlinked;
    }

    public function rememberLinks(array $linked, array $unlinked, CarbonImmutable $at): int
    {
        $rows = [];

        foreach ([[$linked, true], [$unlinked, false]] as [$ids, $isLinked]) {
            foreach (array_unique($ids) as $id) {
                $rows[(int) $id] = ['forum_user_id' => (int) $id, 'linked' => $isLinked, 'checked_at' => $at];
            }
        }

        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            DiscordLink::query()->upsert($chunk, ['forum_user_id'], ['linked', 'checked_at']);
        }

        return count($rows);
    }

    public function countsSince(string $reason, array $forumUserIds, CarbonImmutable $since): array
    {
        if ($forumUserIds === []) {
            return [];
        }

        return DiscordMessage::query()
            ->where('reason', $reason)
            ->whereIn('forum_user_id', $forumUserIds)
            ->where('created_at', '>=', $since)
            ->groupBy('forum_user_id')
            ->selectRaw('forum_user_id, count(*) as sent')
            ->pluck('sent', 'forum_user_id')
            ->mapWithKeys(fn ($count, $id) => [(int) $id => (int) $count])
            ->all();
    }

    public function subscribedAmong(string $topic, array $forumUserIds): array
    {
        if ($forumUserIds === []) {
            return [];
        }

        return DiscordSubscription::query()
            ->where('topic', $topic)
            ->whereIn('forum_user_id', array_values(array_unique($forumUserIds)))
            ->pluck('forum_user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function subscribersOf(string $topic): array
    {
        return DiscordSubscription::query()
            ->where('topic', $topic)
            ->orderBy('forum_user_id')
            ->pluck('forum_user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function topicsOf(int $forumUserId): array
    {
        return DiscordSubscription::query()
            ->where('forum_user_id', $forumUserId)
            ->orderBy('topic')
            ->pluck('topic')
            ->map(fn ($topic) => (string) $topic)
            ->values()
            ->all();
    }

    public function setSubscription(int $forumUserId, string $topic, bool $on, string $via): DiscordSubscription
    {
        $row = DiscordSubscription::query()->where('forum_user_id', $forumUserId)->where('topic', $topic)->first();

        if ($on) {
            return $row ?? DiscordSubscription::query()->create(['forum_user_id' => $forumUserId, 'topic' => $topic, 'via' => $via]);
        }

        $row ??= new DiscordSubscription(['forum_user_id' => $forumUserId, 'topic' => $topic, 'via' => $via]);

        // The key is two columns, which Eloquent's own delete cannot name: delete by both, and hand back the row as it was.
        DiscordSubscription::query()->where('forum_user_id', $forumUserId)->where('topic', $topic)->delete();
        $row->exists = false;

        return $row;
    }
}
