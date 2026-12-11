<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\PageAccess;
use App\Commands\Console\CloseConsoleSession;
use App\Http\Controllers\Controller;
use App\Models\ConsoleCommand;
use App\Models\ConsoleSession;
use App\Models\User;
use App\Repositories\ConsoleSessionRepository;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Console history (#834): every developer console session, for every Admin, so oversight of the
 * console never rests with the people who hold it. Sessions newest first, by person and dates; one session's reason,
 * sign-in, address and every line in order. What a command printed was never kept, so it is not here. Read only.
 */
class ConsoleHistoryController extends Controller
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly ConsoleSessionRepository $sessions,
        private readonly PageAccess $pages,
    ) {}

    public function index(Request $request): Response
    {
        $this->pages->adminSetting($request->user(), 'Only an Admin may review console history.')->orAbort();

        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'session' => ['nullable', 'integer'],
        ]);

        $page = $this->sessions->history($filters['user_id'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null, self::PER_PAGE);
        $now = CarbonImmutable::now();
        $selected = isset($filters['session']) ? $this->sessions->withCommands((int) $filters['session']) : null;

        return Inertia::render('Settings/ConsoleHistory', [
            'filters' => [
                'user_id' => $filters['user_id'] ?? null,
                'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null,
            ],
            'people' => $this->sessions->openers()->map(fn (User $user) => ['id' => $user->id, 'name' => $user->username])->values(),
            'sessions' => [
                'data' => collect($page->items())->map(fn (ConsoleSession $session) => $this->row($session, $now))->values(),
                'page' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
            'selected' => $selected === null ? null : [
                ...$this->row($selected, $now),
                'ip' => $selected->ip,
                'userAgent' => $selected->user_agent,
                'signIn' => $selected->sso_confirmed_at->toIso8601String(),
                'commands' => $selected->commands->map(fn (ConsoleCommand $command) => [
                    'id' => $command->id,
                    'at' => $command->entered_at->toIso8601String(),
                    'line' => $command->line,
                    'keys' => $command->keys,
                ])->values(),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function row(ConsoleSession $session, CarbonImmutable $now): array
    {
        return [
            'id' => $session->id,
            'who' => $session->user?->username,
            'reason' => $session->reason,
            'tab' => $session->tab,
            'openedAt' => $session->created_at->toIso8601String(),
            'lasted' => CloseConsoleSession::lasted($session->created_at, $session->closed_at ?? $now),
            'lines' => $session->lines,
            'ended' => $session->ended?->value,
            'endedLabel' => $session->ended?->label(),
        ];
    }
}
