<?php

namespace App\Http\Controllers;

use App\Authorization\ActAs;
use App\Authorization\ScopeResolver;
use App\Docs\DocsPages;
use App\Docs\GuideLibrary;
use App\Docs\ViewerAudience;
use App\Models\GuideFeedback;
use App\Models\User;
use App\Repositories\DocsProgressRepository;
use App\Repositories\GuideFeedbackRepository;
use App\Tutorial\TutorialPersonaResolver;
use App\Tutorial\TutorialSandbox;
use App\Tutorial\TutorialTrack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The in-portal guides (#409): docs home and one guide. It orchestrates only; which guides a viewer reads is the
 * {@see ViewerAudience} (from the ScopeResolver, so view-as applies) and what each page shows is {@see DocsPages}.
 *
 * The whole site answers 404 while `portal.docs` is off. A guide outside the viewer's audience answers 404 too, the
 * same as a slug that does not exist, so the answer never confirms that a guide for someone else is there.
 */
class DocsController extends Controller
{
    public function __construct(
        private readonly ViewerAudience $audience,
        private readonly DocsPages $pages,
        private readonly GuideLibrary $library,
        private readonly ScopeResolver $scope,
        private readonly DocsProgressRepository $progress,
        private readonly GuideFeedbackRepository $feedback,
    ) {}

    /** How many presses an Admin sees listed under a guide, newest first. */
    public const FEEDBACK_LOG_LIMIT = 100;

    public function index(Request $request, TutorialPersonaResolver $personas, TutorialSandbox $sandbox): Response
    {
        abort_unless(DocsPages::enabled(), 404);

        return Inertia::render('Docs/Index', [
            ...$this->pages->home($this->audience->of($request->user()), $this->facts($request->user())),
            // The fixing problems tutorial is offered to whoever leads a unit, read from their real standing: never from
            // inside a tutorial, where no tutorial is started anyway.
            'fixTutorial' => ! $sandbox->entered() && TutorialTrack::FixProblems->offeredTo($personas->for($request->user())),
        ]);
    }

    /**
     * The "?" help in the top bar (#411): the viewer's best guide for the page they were on (`?from=/rollcall`), or docs
     * home when none matches or the only match is a guide they may not read. The guide is told where they came from so
     * it can offer the way back. Only a path on this portal is passed on, never `//elsewhere`, and never one with a control
     * character or backslash, which a browser drops or reads as `/` and so could turn into `//elsewhere`.
     */
    public function help(Request $request): RedirectResponse
    {
        abort_unless(DocsPages::enabled(), 404);

        $from = (string) $request->query('from', '');
        if (! str_starts_with($from, '/') || str_starts_with($from, '//') || preg_match('/[\x00-\x1F\x7F\\\\]/', $from) === 1) {
            return redirect('/docs');
        }

        $guide = $this->library->guideFor($this->audience->of($request->user()), $from);

        return redirect($guide === null ? '/docs' : $guide.'?'.http_build_query(['from' => strtok($from, '#')]));
    }

    public function show(Request $request, string $section, string $slug): Response
    {
        abort_unless(DocsPages::enabled(), 404);

        $props = $this->pages->guide($this->audience->of($request->user()), $section, $slug, $this->facts($request->user()));
        abort_if($props === null, 404);

        // A tutorial step has its own page: progress, the step list and "Try it" in place of the guide's rail.
        return Inertia::render($props['steps'] === null ? 'Docs/Show' : 'Docs/Tutorial', [
            ...$props,
            // How readers answered "Did this answer your question?" here, for an Admin only (null for everyone else,
            // and for an Admin previewing someone who is not one).
            'ratings' => fn () => $this->scope->actsAsAdmin($request->user()) ? $this->ratings("{$section}/{$slug}") : null,
        ]);
    }

    /**
     * A press of "Did this answer your question?" under a guide the reader may read: logged with who pressed it, only
     * when it changes their answer (the same answer again is not logged twice). Not logged while an Admin acts as
     * someone, so the log only ever names the person who pressed (a view as refuses every write already). Not audited: it changes nothing anyone works with, like a page visit.
     */
    public function feedback(Request $request, string $section, string $slug): RedirectResponse
    {
        abort_unless(DocsPages::enabled(), 404);
        abort_if($this->pages->readable($this->audience->of($request->user()), $section, $slug) === null, 404);

        $helpful = $request->validate(['answer' => ['required', 'in:yes,no']])['answer'] === 'yes';

        if ($request->attributes->get(ActAs::ADMIN_ATTRIBUTE) === null) {
            $this->feedback->record($request->user()->id, "{$section}/{$slug}", $helpful);
        }

        return back();
    }

    /** `/docs/tutorial`: the first step of the getting started tutorial, or docs home when this reader has none. */
    public function tutorial(Request $request): RedirectResponse
    {
        abort_unless(DocsPages::enabled(), 404);

        return redirect($this->pages->tutorialStart($this->audience->of($request->user())) ?? '/docs');
    }

    /**
     * Each answer's share of the people who answered (their latest press counts), and the presses newest first.
     *
     * @return array<string, mixed>
     */
    private function ratings(string $guide): array
    {
        $tally = $this->feedback->tally($guide);
        $total = $tally['yes'] + $tally['no'];
        $yes = $total === 0 ? 0 : (int) round($tally['yes'] * 100 / $total);

        return [
            'total' => $total,
            'yes' => ['count' => $tally['yes'], 'percent' => $yes],
            'no' => ['count' => $tally['no'], 'percent' => $total === 0 ? 0 : 100 - $yes],
            'log' => $this->feedback->forGuide($guide, self::FEEDBACK_LOG_LIMIT)->map(fn (GuideFeedback $press) => [
                'id' => $press->id,
                'user' => $press->user->username,
                'answer' => $press->helpful ? 'yes' : 'no',
                'at' => $press->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * What the portal knows the reader has done, for the tutorial to tick off. The reader is whoever the
     * page is for: the viewer, or the person a view-as preview shows (their account, or the roster account of a trooper
     * who never signed in). A unit preview names no person, so only "signed in" is ticked there.
     *
     * @return list<string>
     */
    private function facts(User $viewer): array
    {
        $person = $this->scope->landingAccount($viewer);
        if ($person === null) {
            return [];
        }

        return $this->progress->factsFor(
            $person->exists ? $person->id : null,
            $person->cav_id === null ? null : (int) $person->cav_id,
            $this->scope->ledBy($person)?->id,
        );
    }
}
