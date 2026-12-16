<?php

namespace App\Commands\Attendance;

use App\Integration\Cavbot\CavbotApi;
use App\Integration\Cavbot\CavbotUnavailable;
use App\Integration\Cavbot\Data\CavbotRecipient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * One leader's Discord direct message about the new "can't attend" and make-up replies of one read
 * ({@see RollcallReplyAlerts}), sent through cavbot2 on the queue, so a bot that is slow or down never holds up the
 * read or a leader's "Read replies now". Queued from the reply reader, a Command, which may not reach `app/Jobs`
 * (deptrac), so it is queued as it stands rather than wrapped in a job.
 *
 * One try: the bell already holds every alert, so a message cavbot2 could not take is logged and dropped rather than
 * retried (a retry could message the leader twice if the first one went out). The payload holds the leader's forum
 * account, the text and the link, never a key.
 */
class SendRollcallReplyDirectMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly ?int $forumUserId,
        public readonly string $username,
        public readonly string $message,
        public readonly string $url,
    ) {}

    public function handle(CavbotApi $cavbot): void
    {
        if (! $cavbot->isConfigured()) {
            return;
        }

        try {
            $delivery = $cavbot->sendDirectMessages([new CavbotRecipient($this->forumUserId, $this->username)], $this->message, $this->url, 'rollcall-reply');
        } catch (CavbotUnavailable $e) {
            Log::warning('A roll call reply alert was not sent on Discord.', ['leader' => $this->username, 'exception' => $e->getMessage()]);

            return;
        }

        if ($delivery->unknown !== []) {
            Log::info('A roll call reply alert was not sent on Discord: no Discord account is linked.', ['leader' => $this->username]);
        }
    }
}
