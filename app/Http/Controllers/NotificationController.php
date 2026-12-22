<?php

namespace App\Http\Controllers;

use App\Authorization\ActAs;
use App\Authorization\ScopeResolver;
use App\Commands\Discord\DiscordOutbox;
use App\Commands\Discord\SetDiscordSubscription;
use App\Models\DiscordSubscription;
use App\Models\User;
use App\Repositories\DiscordRepository;
use App\Repositories\NotificationRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The header's bell: the signed-in user's own notifications, read when it opens, and marking them read. Every read and
 * mark goes through {@see NotificationRepository} with the signed-in user's id, so an id from anyone else's
 * notifications is a 404, the same as one that does not exist. Only to a user signed in as themselves: during a
 * view-as preview or while an Admin acts as someone the list is empty and a mark is refused, so nobody reads or
 * clears another person's bell. Marking read is not audited: it changes nothing but the user's own bell.
 *
 * With cavbot2 set up, the list also carries `discord`, which kinds of Discord message from CavBot the user said yes to
 * (Epic 9: `reminders`, `notifications`), and {@see discord()} turns one on or off; without it `discord` is null and
 * the bell shows no Discord options.
 */
class NotificationController extends Controller
{
    /** How many the bell lists. */
    public const LIMIT = 20;

    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly ScopeResolver $scope,
        private readonly DiscordRepository $discord,
        private readonly DiscordOutbox $outbox,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->owner($request);

        return response()->json([
            'notifications' => $user === null ? [] : $this->notifications->recentFor($user->id, self::LIMIT),
            'unread' => $user === null ? 0 : $this->notifications->unreadCountFor($user->id),
            'discord' => $user === null ? null : $this->discordOptions($user),
        ]);
    }

    /** Turn one kind of Discord message on or off for the signed-in user themselves (Epic 9). */
    public function discord(Request $request, SetDiscordSubscription $handler): JsonResponse
    {
        $user = $this->owner($request) ?? abort(403, 'Discord messages are set only by their owner, signed in as themselves.');

        if (! $this->outbox->available()) {
            abort(404);
        }

        $data = $request->validate([
            'topic' => ['required', Rule::in(DiscordSubscription::TOPICS)],
            'on' => ['required', 'boolean'],
        ]);

        $handler->handle($user, (string) $data['topic'], (bool) $data['on']);

        return response()->json(['discord' => $this->discordOptions($user)]);
    }

    /**
     * What the bell's Discord options show, or null without cavbot2: each topic on or off, and whether the portal last
     * heard that no Discord account is linked to their forum account.
     *
     * @return array{reminders: bool, notifications: bool, unlinked: bool}|null
     */
    private function discordOptions(User $user): ?array
    {
        if (! $this->outbox->available()) {
            return null;
        }

        $forumUserId = (int) $user->forum_user_id;
        $topics = $this->discord->topicsOf($forumUserId);

        return [
            'reminders' => in_array(DiscordSubscription::REMINDERS, $topics, true),
            'notifications' => in_array(DiscordSubscription::NOTIFICATIONS, $topics, true),
            'unlinked' => $this->discord->unlinked([$forumUserId]) !== [],
        ];
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $user = $this->owner($request) ?? abort(403, 'Notifications are marked read only by their owner, signed in as themselves.');

        if (! $this->notifications->markRead($user->id, $notification)) {
            abort(404);
        }

        return response()->json(['unread' => $this->notifications->unreadCountFor($user->id)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $user = $this->owner($request) ?? abort(403, 'Notifications are marked read only by their owner, signed in as themselves.');

        $this->notifications->markAllRead($user->id);

        return response()->json(['unread' => 0]);
    }

    /** The signed-in user, or null during a view-as preview or while an Admin acts as someone. */
    private function owner(Request $request): ?User
    {
        $user = $request->user();

        if ($user === null || $request->attributes->get(ActAs::ADMIN_ATTRIBUTE) !== null || $this->scope->activeViewAs($user) !== null) {
            return null;
        }

        return $user;
    }
}
