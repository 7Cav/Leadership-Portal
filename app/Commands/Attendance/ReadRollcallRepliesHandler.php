<?php

namespace App\Commands\Attendance;

use App\Commands\Demo\DemoMode;
use App\Integration\Forum\Data\ForumPost;
use App\Integration\Forum\ForumApi;
use App\Integration\Forum\ForumRequestException;
use App\Models\Attendance;
use App\Models\RollcallPostCheck;
use App\Models\RollcallReply;
use App\Models\RollcallSignature;
use App\Models\RollcallSource;
use App\Models\SectionPractice;
use App\Models\SyncRun;
use App\Models\Trooper;
use App\Models\Unit;
use App\Repositories\AttendanceRepository;
use App\Repositories\RollcallReplyRepository;
use App\Repositories\RollcallReplyWrite;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\SyncRunRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use App\Repositories\WeeklyReportRepository;
use App\Rollcall\ChainOfCommand;
use App\Rollcall\ReplyAnswer;
use App\Support\Time\WeekLabel;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Reads the signatures from the roll call threads' replies. Each section's roll call for a week is one forum thread:
 * the one its leader linked when marking it posted (#703). This reads that thread's replies through the forum API
 * ({@see ForumApi::fetchThreadPosts()}) and sets each replying trooper's signature, so the leader no longer copies the
 * answers over by hand.
 *
 * Which weeks: every practice marked posted with a thread link, from next week (a roll call posted early) and the running
 * week back {@see WEEKS_BACK} weeks (never
 * before `WeekOf::floor()`), whose section report has not been sent (AD-12: a sent week is frozen). Generated demo
 * practices are not read.
 *
 * Whose replies: a reply's author is matched to a trooper on that section's roll call for the week
 * ({@see TrooperRepository::onRollcall()}) by their forum user id, or, for a trooper with no forum id cached yet, by
 * their whole username, ignoring case (never more than one). A reply from anyone else (a leader of another section, a
 * trooper of another section, a guest) is ignored. The opening post is the roll call itself and is not a reply; a
 * deleted or moderated reply is not read. A trooper's latest reply counts.
 *
 * What it writes: the answer {@see ReplyAnswer} reads from the reply. Each trooper's latest reply is kept in
 * `rollcall_replies` (the post, its date and the answer, never its text), so the roll call page can show it beside a
 * signature a leader set and list the replies whose answer was not recognised. The signature goes through
 * {@see AttendanceRepository::signRollcallFromReply()}: a signature a leader set by hand is never overwritten, one a
 * reply gave follows the trooper's latest reply, and a reply with no answer recognised leaves (or puts back) the
 * trooper unsigned. A trooper whose reply was deleted gets the signature it gave taken back.
 *
 * A thread with more than {@see MAX_PAGES} pages, a link that is not a thread on the forum, and a thread the forum
 * refuses or cannot send are each a problem for that week only: nothing of that week is written, since a part read
 * would take back signatures from the replies it did not reach. The run is recorded in `sync_runs` (source
 * `rollcall-replies`): `inserted` counts the signatures set from a reply, `updated` the ones taken back, `needs_review`
 * the replies with no answer recognised, and `errored` the weeks that could not be read, which makes the run
 * `partial`. A system run is covered by that row (AD-16's carve-out for system jobs); there is no actor to audit.
 *
 * The report lock is checked before a week's thread is read and again just before its writes. Like the capture's
 * system pre-mark ({@see MarkAttendanceHandler::preMark()}), the writes are not one transaction with that check, so a
 * report sent in the moment between the two can still see this week's last signatures land.
 *
 * The same read checks the roll call post itself, with no extra call to the forum: the thread's opening post must be
 * visible and written by a leader of the section or of a unit above it ({@see ChainOfCommand::leaders()}, matched by
 * forum user id, or by whole username for a leader with no forum id cached, as replies are), or by the user who marked
 * the roll call posted. Otherwise the week is flagged: no opening post, one deleted or awaiting moderation, one by
 * someone else, or a thread also linked as another section's or another week's roll call. A link that is not a thread,
 * a thread too long to read and a thread the forum refuses for good are recorded as a flag too; a forum that does not
 * answer, or fails for the moment, says nothing about the post, so the last result stands. What was found is kept on the
 * practice ({@see RollcallPostCheck}, {@see SectionPracticeRepository::recordPostCheck()}) with when it was read, and is
 * cleared when the leader links another thread or undoes the posted mark.
 *
 * One week can also be read on demand ({@see readOne()}): a leader's "Read replies now" on a posted roll call. Both
 * paths share one cache lock ({@see LOCK}), so an on-demand read never runs beside the hourly one; the hourly run waits
 * for it, the on-demand read is refused while the hourly one runs. Once the lock is let go, the section's leaders are
 * told about each reply that newly says the trooper cannot attend or asks for a make-up ({@see RollcallReplyAlerts}),
 * never for a demo practice; a failure there never fails the read. An Admin may stand in for a trooper on one roll call
 * for testing ({@see RollcallTestSigner}): their own replies on that thread are read as that trooper's.
 */
class ReadRollcallRepliesHandler
{
    /** How many weeks before the running one are still read, while their report is not sent. */
    public const WEEKS_BACK = 4;

    /** The most pages of one thread a run reads; a roll call thread is a page or two. */
    private const MAX_PAGES = 20;

    /** The answers a section's leaders are told about when a reply first gives them. */
    private const ALERTED = [RollcallSignature::CannotAttend, RollcallSignature::MakeupRequested];

    /** The lock every read of the replies holds, so the hourly run and an on-demand read never write at once. */
    public const LOCK = 'rollcall-replies:read';

    /** How long the lock may be held before it lapses on its own (a killed run). */
    private const LOCK_SECONDS = 900;

    /** How long the hourly run waits for an on-demand read to finish. */
    private const LOCK_WAIT_SECONDS = 120;

    public function __construct(
        private readonly ForumApi $forum,
        private readonly SectionPracticeRepository $practices,
        private readonly WeeklyReportRepository $reports,
        private readonly UnitRepository $units,
        private readonly TrooperRepository $troopers,
        private readonly AttendanceRepository $attendance,
        private readonly RollcallReplyRepository $replies,
        private readonly SyncRunRepository $syncRuns,
        private readonly RollcallTestSigner $testSigners,
        private readonly DemoMode $demoMode,
        private readonly RollcallReplyAlerts $alerts,
        private readonly ChainOfCommand $chain,
        private readonly UserRepository $users,
    ) {}

    /**
     * Whether the replies can be read at all: a forum API key is set. The scheduler only runs the reader then, so an
     * install without one does not record a failed run every hour.
     */
    public static function isConfigured(): bool
    {
        return filled(config('services.sevencav.api_key'));
    }

    /**
     * @throws Throwable the failure that stopped the run, after it has been recorded
     */
    public function handle(int|string $triggeredBy = 'system'): RollcallRepliesRead
    {
        $read = Cache::lock(self::LOCK, self::LOCK_SECONDS)->block(self::LOCK_WAIT_SECONDS, fn () => $this->readAll($triggeredBy));
        $this->alerts->send($read->alerts);

        return $read;
    }

    /**
     * Read one posted week's thread now, recorded as its own `sync_runs` row for the practice. The caller has checked
     * who may ask; this checks the week can be read: posted with a thread link, report not sent.
     *
     * @throws RepliesReadBusyException when another read of the replies is running
     * @throws RollcallWeekLockedException when the section's report for the week has been sent
     * @throws UnreadableThreadException when the week has no thread link, the link is not a thread, or it is too long
     * @throws ForumRequestException when the forum refuses the thread, fails or sends an unusable payload
     */
    public function readOne(SectionPractice $practice, int|string $triggeredBy, bool $quiet = false): RollcallRepliesRead
    {
        if (blank($practice->rollcall_thread_url)) {
            throw UnreadableThreadException::noThread();
        }

        if ($this->reports->isSentFor($practice->section_id, $practice->week_start)) {
            throw RollcallWeekLockedException::for($practice->section_id, $practice->week_start);
        }

        $read = $this->readOneLocked($practice, $triggeredBy, $quiet);
        $this->alerts->send($read->alerts);

        return $read;
    }

    /**
     * {@see readOne()} under the lock, which is let go before the leaders are told.
     *
     * @throws RepliesReadBusyException|UnreadableThreadException|ForumRequestException
     */
    private function readOneLocked(SectionPractice $practice, int|string $triggeredBy, bool $quiet): RollcallRepliesRead
    {
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new RepliesReadBusyException;
        }

        try {
            // A quiet read (demo mode's repeated one) records its run only once it has changed a signature.
            $run = $quiet ? null : $this->syncRuns->open(SyncRun::SOURCE_ROLLCALL_REPLIES, $triggeredBy, sectionPracticeId: $practice->id);

            try {
                $read = $this->readWeek($practice);
            } catch (ForumRequestException|UnreadableThreadException $e) {
                if ($run !== null) {
                    $this->syncRuns->complete($run, inserted: 0, updated: 0, inactivated: 0, errored: 1, error: mb_substr("Section practice {$practice->id}: {$e->getMessage()}", 0, 2000));
                }

                throw $e;
            } catch (Throwable $e) {
                if ($run !== null) {
                    $this->syncRuns->fail($run, $e->getMessage());
                }

                throw $e;
            }

            if ($run === null && $read->changed()) {
                $run = $this->syncRuns->open(SyncRun::SOURCE_ROLLCALL_REPLIES, $triggeredBy, sectionPracticeId: $practice->id);
            }

            if ($run !== null) {
                $this->syncRuns->complete($run, inserted: $read->signed, updated: $read->cleared, inactivated: 0, errored: 0, needsReview: $read->unrecognised);
            }

            return $read;
        } finally {
            $lock->release();
        }
    }

    /**
     * @throws Throwable the failure that stopped the run, after it has been recorded
     */
    private function readAll(int|string $triggeredBy): RollcallRepliesRead
    {
        // Runs are serialized by the job's lock, so a run still `in_progress` now was killed before it recorded itself.
        $this->syncRuns->failOrphaned(SyncRun::SOURCE_ROLLCALL_REPLIES);

        $run = $this->syncRuns->open(SyncRun::SOURCE_ROLLCALL_REPLIES, $triggeredBy);

        try {
            $now = CarbonImmutable::now();
            $current = WeekOf::start($now);
            $floor = WeekOf::floor($now);
            $from = $current->subWeeks(self::WEEKS_BACK);
            $from = $from->lessThan($floor) ? $floor : $from;

            $read = new RollcallRepliesRead;
            $problems = [];

            foreach ($this->practices->postedWithThreadFrom($from) as $practice) {
                if ($practice->week_start->greaterThan(WeekOf::next($current)) || $this->reports->isSentFor($practice->section_id, $practice->week_start)) {
                    continue;
                }

                // A link already found not to be a thread, or to a thread the forum deleted, reads the same every hour: it
                // was reported once and stays flagged on the roll call until the leader saves another link.
                if ($practice->rollcall_post_check?->isFinal() === true) {
                    continue;
                }

                try {
                    $read = $read->plus($this->readWeek($practice));
                } catch (ForumRequestException|UnreadableThreadException $e) {
                    $problems[] = "Section practice {$practice->id} (week of ".strtoupper($practice->week_start->format('dMy'))."): {$e->getMessage()}";
                }
            }

            $this->syncRuns->complete(
                $run,
                inserted: $read->signed,
                updated: $read->cleared,
                inactivated: 0,
                errored: count($problems),
                error: $problems === [] ? null : mb_substr(implode('; ', $problems), 0, 2000),
                needsReview: $read->unrecognised,
            );

            return $read->withWeeksFailed(count($problems));
        } catch (Throwable $e) {
            $this->syncRuns->fail($run, $e->getMessage());

            throw $e;
        }
    }

    /**
     * Read one week's thread and write what it says.
     *
     * @throws ForumRequestException when the forum refuses the thread, fails or sends an unusable payload
     * @throws UnreadableThreadException when the link is not a thread, or the thread is too long to read in one run
     */
    private function readWeek(SectionPractice $practice): RollcallRepliesRead
    {
        $threadUrl = (string) $practice->rollcall_thread_url;

        $threadId = $this->forum->threadIdFromUrl($threadUrl);

        if ($threadId === null) {
            $this->practices->recordPostCheck($practice, $threadUrl, RollcallPostCheck::NotAThread);

            throw UnreadableThreadException::notAThread();
        }

        try {
            $section = $this->units->find($practice->section_id);

            if ($section === null) {
                return new RollcallRepliesRead;
            }

            $roster = $this->troopers->onRollcall($section, $practice->week_start)->troopers;
            [$latest, $opening] = $this->readThread($threadId, $roster->all(), $this->standIn($practice, $roster->pluck('id')->map(fn ($id) => (int) $id)->all()));
        } catch (UnreadableThreadException $e) {
            $this->practices->recordPostCheck($practice, $threadUrl, RollcallPostCheck::Unreadable, $e->getMessage());

            throw $e;
        } catch (ForumRequestException $e) {
            // Only a refusal for good says something about the link; a forum that is down leaves the last result. A thread
            // the forum says does not exist is gone for good; one it will not show the portal may come back.
            if ($e->isGone()) {
                $this->practices->recordPostCheck($practice, $threadUrl, RollcallPostCheck::Gone);
            } elseif ($e->isPermanent()) {
                $this->practices->recordPostCheck($practice, $threadUrl, RollcallPostCheck::Unreadable, 'the forum will not show it to the portal');
            }

            throw $e;
        }

        // The report may have been sent while the thread was read.
        if ($this->reports->isSentFor($practice->section_id, $practice->week_start)) {
            return new RollcallRepliesRead;
        }

        [$check, $detail] = $this->checkPost($practice, $section, $threadId, $opening);
        $this->practices->recordPostCheck($practice, $threadUrl, $check, $detail);

        $answers = array_map(fn (ForumPost $post) => ReplyAnswer::read($post->message), $latest);
        $before = $this->replies->forPractice($practice);

        $this->replies->replace($practice, array_values(array_map(
            fn (int $trooperId) => new RollcallReplyWrite(
                trooperId: $trooperId,
                postId: $latest[$trooperId]->postId,
                postUrl: $latest[$trooperId]->url ?? $this->postUrl($latest[$trooperId]),
                postedAt: $latest[$trooperId]->postedAt,
                answer: $answers[$trooperId],
            ),
            array_keys($latest),
        )));

        $rows = $this->attendance->forPractice($practice)->keyBy('trooper_id');
        $ids = $roster->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $signed = 0;
        $cleared = 0;

        // In trooper-id order, the lock order of every other attendance writer.
        foreach ($ids as $trooperId) {
            $replied = array_key_exists($trooperId, $latest);

            // No reply: only a signature an earlier reply gave has anything to take back.
            if (! $replied && $rows->get($trooperId)?->rollcall_source !== RollcallSource::Reply) {
                continue;
            }

            $answer = $replied ? ($answers[$trooperId] ?? RollcallSignature::Unsigned) : RollcallSignature::Unsigned;
            $row = $this->attendance->signRollcallFromReply($practice, $trooperId, $answer);

            if ($row instanceof Attendance) {
                $answer === RollcallSignature::Unsigned ? $cleared++ : $signed++;
            }
        }

        return new RollcallRepliesRead(
            weeks: 1,
            signed: $signed,
            cleared: $cleared,
            unrecognised: count(array_filter($answers, fn (?RollcallSignature $answer) => $answer === null)),
            alerts: $practice->is_demo ? [] : $this->newAlerts($practice, $section, $roster->keyBy('id')->all(), $latest, $answers, $before),
        );
    }

    /**
     * The replies the section's leaders are told about ({@see RollcallReplyAlerts}): a trooper's latest reply that says
     * they cannot attend or asks for a make-up, when the stored reply before this read was another post or said
     * something else. A reply already read is never told twice, and a trooper who changes their answer is told again.
     *
     * @param  array<int, Trooper>  $roster  keyed by trooper id
     * @param  array<int, ForumPost>  $latest
     * @param  array<int, RollcallSignature|null>  $answers
     * @param  Collection<int, RollcallReply>  $before  the practice's replies before this read, keyed by trooper id
     * @return list<RollcallReplyAlert>
     */
    private function newAlerts(SectionPractice $practice, Unit $section, array $roster, array $latest, array $answers, Collection $before): array
    {
        $alerts = [];

        foreach ($latest as $trooperId => $post) {
            $answer = $answers[$trooperId] ?? null;
            $stored = $before->get($trooperId);
            $trooper = $roster[$trooperId] ?? null;

            if (! in_array($answer, self::ALERTED, true) || $trooper === null
                || ($stored !== null && (int) $stored->forum_post_id === $post->postId && $stored->answer === $answer)) {
                continue;
            }

            $alerts[] = new RollcallReplyAlert(
                sectionId: $section->id,
                section: (string) ($section->callsign ?? $section->name),
                weekStart: CarbonImmutable::instance($practice->week_start),
                trooperId: $trooperId,
                trooperCavId: $trooper->cav_id === null ? null : (int) $trooper->cav_id,
                trooper: $trooper->display_name,
                answer: $answer,
            );
        }

        return $alerts;
    }

    /**
     * Each roll call trooper's latest visible reply on the thread, keyed by trooper id, and the thread's opening post
     * whatever its state (null when the forum sent none). Every page is read; a thread longer than {@see MAX_PAGES} is
     * refused rather than read in part.
     *
     * @param  list<Trooper>  $roster
     * @param  array<int, int>  $standIn  an Admin's forum user id => the roll call trooper their replies count for
     * @return array{0: array<int, ForumPost>, 1: ?ForumPost}
     *
     * @throws UnreadableThreadException
     */
    private function readThread(int $threadId, array $roster, array $standIn = []): array
    {
        $byForumId = [];
        $byName = [];

        foreach ($roster as $trooper) {
            if ($trooper->forum_user_id !== null) {
                $byForumId[(int) $trooper->forum_user_id] = (int) $trooper->id;
            } elseif (filled($trooper->username)) {
                // A username only stands in for a trooper whose forum id is not cached yet: one with an id is matched
                // by it alone, so a renamed account is never mistaken for someone else.
                $byName[mb_strtolower(trim((string) $trooper->username))][] = (int) $trooper->id;
            }
        }

        $latest = [];
        $opening = null;
        $page = 1;

        do {
            $posts = $this->forum->fetchThreadPosts($threadId, $page);

            foreach ($posts->posts as $post) {
                if ($post->isFirstPost) {
                    $opening ??= $post;

                    continue;
                }

                if (! $post->isVisible() || $post->userId <= 0) {
                    continue;
                }

                $named = $byName[mb_strtolower(trim($post->username))] ?? [];
                $trooperId = $standIn[$post->userId] ?? $byForumId[$post->userId] ?? (count($named) === 1 ? $named[0] : null);

                if ($trooperId === null) {
                    continue;
                }

                $seen = $latest[$trooperId] ?? null;

                if ($seen === null || $post->postedAt->greaterThan($seen->postedAt) || ($post->postedAt->equalTo($seen->postedAt) && $post->postId > $seen->postId)) {
                    $latest[$trooperId] = $post;
                }
            }

            $page++;

            if ($posts->hasMore() && $page > self::MAX_PAGES) {
                throw UnreadableThreadException::tooLong(self::MAX_PAGES);
            }
        } while ($posts->hasMore());

        ksort($latest);

        return [$latest, $opening];
    }

    /**
     * What the thread's opening post says about the roll call post: found, or the first flag that applies, with its
     * detail ({@see RollcallPostCheck}).
     *
     * @return array{0: RollcallPostCheck, 1: ?string}
     */
    private function checkPost(SectionPractice $practice, Unit $section, int $threadId, ?ForumPost $opening): array
    {
        if ($opening === null) {
            return [RollcallPostCheck::Missing, null];
        }

        if (! $opening->isVisible()) {
            return [RollcallPostCheck::Hidden, $opening->messageState];
        }

        if (! $this->byLeader($practice, $section, $opening)) {
            return [RollcallPostCheck::NotLeader, $opening->userId > 0 && filled($opening->username) ? $opening->username : 'a guest'];
        }

        // The same thread can be one roll call only: another week's or another section's link to it is a copy-paste slip.
        $others = $this->practices->postedLinkingThread($threadId, $practice->id)
            ->filter(fn (SectionPractice $other) => $this->forum->threadIdFromUrl((string) $other->rollcall_thread_url) === $threadId)
            ->values();

        if ($others->isNotEmpty()) {
            $first = $others->first();
            $whose = $first->section_id === $practice->section_id ? "this section's roll call" : 'the roll call of '.($first->section?->callsign ?? $first->section?->name ?? 'another section');
            $more = $others->count() > 1 ? ' and '.($others->count() - 1).' more' : '';

            return [RollcallPostCheck::Shared, "{$whose} for the week ending ".WeekLabel::ending($first->week_start).$more];
        }

        return [RollcallPostCheck::Found, null];
    }

    /**
     * Whether the opening post's author leads the section or a unit above it, or marked the roll call posted. Matched by
     * forum user id, and for a leader with no forum id cached yet by whole username, ignoring case, as replies are.
     */
    private function byLeader(SectionPractice $practice, Unit $section, ForumPost $post): bool
    {
        if ($post->userId <= 0) {
            return false;
        }

        $marker = $practice->rollcall_posted_by === null ? null : $this->users->find((int) $practice->rollcall_posted_by);

        if ($marker?->forum_user_id !== null && (int) $marker->forum_user_id === $post->userId) {
            return true;
        }

        $name = mb_strtolower(trim($post->username));

        return $this->chain->leaders($section)->contains(fn (Trooper $leader) => $leader->forum_user_id !== null
            ? (int) $leader->forum_user_id === $post->userId
            : filled($leader->username) && mb_strtolower(trim((string) $leader->username)) === $name);
    }

    /**
     * The test stand-in set on this roll call ({@see RollcallTestSigner}), as forum user id => trooper id, while the
     * trooper is still on the roll call.
     *
     * @param  list<int>  $rosterIds
     * @return array<int, int>
     */
    private function standIn(SectionPractice $practice, array $rosterIds): array
    {
        $signer = $this->demoMode->isOn() ? $this->testSigners->for($practice->id) : null;

        return $signer !== null && in_array($signer->trooperId, $rosterIds, true) ? [$signer->forumUserId => $signer->trooperId] : [];
    }

    /** A post's own link, for a forum that did not send one. */
    private function postUrl(ForumPost $post): string
    {
        return rtrim((string) config('services.sevencav.base_url'), '/')."/posts/{$post->postId}/";
    }
}
