<?php

namespace App\Tutorial;

use App\Models\Unit;
use App\Models\UnitType;
use App\Repositories\TutorialPracticeRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;

/**
 * The guided steps of a tutorial ({@see TutorialTrack}), picked by who the person plays ({@see TutorialPersona}), and
 * how far they got in each, read from their own practice copy. Each step names the getting started guide step it ticks
 * when done. A checklist item can also be ticked in the browser by a click (`click`, a selector), for an action that
 * leaves nothing on the server, such as copying a reminder.
 */
final class TutorialSteps
{
    /**
     * Confirm practice took place: the button on Close for review, else the item in the roll call's More menu, else that
     * menu's own button while it is shut, so something is always pointed at.
     */
    private const CONFIRM = '[data-testid="confirm-practice"], [data-testid="menu-confirm-practice"], '
        .'body:not(:has([data-testid="confirm-practice"], [data-testid="menu-confirm-practice"])) [data-testid="rollcall-more"]';

    /** The report's "I have read the preview" tick, on the page or in the send dialog. */
    private const REVIEWED = '#reviewed, label[for="reviewed"], [data-testid="send-reviewed"]';

    /** The tick while it is empty, then Review and send (or Send anyway) and the dialog's Send report. */
    private const SEND = '#reviewed[data-state="unchecked"], [data-testid="send-reviewed"]:has([data-state="unchecked"]), '
        .'body:has(#reviewed[data-state="checked"]) :is([data-testid="send-button"], [data-testid="send-anyway"], [data-testid="send-confirm"])';

    public function __construct(private readonly TutorialPracticeRepository $practice) {}

    /**
     * The step ids for a persona, in order: roll call and the weekly report for anyone who leads a unit (and Admins),
     * the staff report for HQ staff, the roster for everyone, the Admin pages for Admins.
     *
     * @return list<string>
     */
    public static function idsFor(TutorialPersona $persona, TutorialTrack $track = TutorialTrack::Basics): array
    {
        if ($track === TutorialTrack::FixProblems) {
            // A missing report is chased from above the sections.
            $above = in_array($persona->leads, [UnitType::Platoon, UnitType::Company, UnitType::Battalion], true);

            return array_values(array_filter(['makeup', 'guest', 'blocked-report', $above ? 'missing-report' : null]));
        }

        return array_values(array_filter([
            $persona->leadsUnit() ? 'rollcall' : null,
            $persona->leadsUnit() ? 'weekly-report' : null,
            $persona->hqStaff !== null ? 'staff-report' : null,
            'roster',
            $persona->admin ? 'admin' : null,
        ]));
    }

    /**
     * The sidebar link to `$labels` (`nav-{label}` in AppSidebar.vue), shown in the tutorial blue while the step's page
     * is not open.
     */
    private static function nav(string ...$labels): string
    {
        return implode(', ', array_map(fn (string $label) => '[data-testid="nav-'.$label.'"]', $labels));
    }

    /**
     * `$selector` while roll call step `$n` is open, and that step's tab while another one is: the page shows one step
     * at a time, in a section labelled by the step's heading (`step-{n}-title`).
     */
    private static function onRollcallStep(int $n, string ...$selectors): string
    {
        return '[data-step="'.$n.'"]:not([aria-current="step"])'.implode('', array_map(fn (string $selector) => ', section[aria-labelledby="step-'.$n.'-title"] '.$selector, $selectors));
    }

    /**
     * A trooper's signature or practice choice on the roll call, as either layout nests it: the three-step weeks group
     * the troopers by kind (`data-kind` above `data-trooper`), the Sign and mark rows hold both choices in the trooper's
     * row (Story 10.12 review findings).
     *
     * @return list<string>
     */
    private static function choiceOf(string $kind, int $trooperId): array
    {
        return [
            '[data-kind="'.$kind.'"] [data-trooper="'.$trooperId.'"]',
            '[data-trooper="'.$trooperId.'"] [data-kind="'.$kind.'"]',
        ];
    }

    /**
     * Every step with its checklist ticked from the practice copy. Runs inside the sandbox.
     *
     * @return list<array<string, mixed>>
     */
    public function describe(int $userId, TutorialPersona $persona, ?CarbonImmutable $now = null, TutorialTrack $track = TutorialTrack::Basics): array
    {
        $week = WeekOf::reporting($now ?? CarbonImmutable::now('UTC'));
        $section = $this->practice->unitByCallsign(PracticeWorld::SECTION);
        $reportUnit = match ($persona->leads?->value) {
            'battalion' => $this->practice->unitByCallsign(PracticeWorld::BATTALION),
            'company' => $this->practice->unitByCallsign(PracticeWorld::COMPANY),
            'platoon' => $this->practice->unitByCallsign(PracticeWorld::PLATOON),
            default => $section,
        };
        $demo = $this->practice->trooperByUsername(PracticeWorld::DEMO);
        $self = $this->practice->trooperByUsername($persona->username);
        $facts = $this->practice->progress($userId, $section?->id, $reportUnit?->id, $demo?->id, $self?->id, $week);
        // A section writes its training subject and a platoon its topic for the sections; a company's or battalion's
        // report has neither, only notes.
        $hasSubject = $reportUnit === null || in_array($reportUnit->type, [UnitType::Section, UnitType::Platoon], true);
        // A section's report is sent from its roll call's last step, Close and send report, as in the real week.
        $closesOnRollcall = $reportUnit === null || $reportUnit->type === UnitType::Section;

        $visits = collect($facts['visits']);
        $visited = fn (string $prefix) => $visits->contains(fn (string $url) => str_starts_with($url, $prefix));
        // One page exactly, with or without a query: `/rollcall/5` is not `/rollcall/50`.
        $opened = fn (string $page) => $visits->contains(fn (string $url) => $url === $page || str_starts_with($url, $page.'?'));
        $rollcall = '/rollcall/'.($section?->id ?? '');
        $report = '/reports/'.($reportUnit?->id ?? '').'/'.$week->toDateString();
        $roster = '/roster';
        $strength = $visits->contains(fn (string $url) => str_starts_with($url, '/roster') && str_contains($url, 'view=strength'));

        $steps = [
            'rollcall' => [
                'title' => 'Run roll call',
                'body' => 'Follow the blue outline. Make this week\'s roll call, post it, then choose for SPC Demo.K, who has not replied yet and was not on the game server.',
                'href' => $rollcall,
                'note' => 'Any link works here: nothing goes to the forum. In your real section, a choice you make by hand always wins over the game server.',
                'guide' => 'run-roll-call',
                'nav' => self::nav('Roll call'),
                // The next thing to do is shown in the tutorial blue, each on its own step of the roll call (#703): Create
                // roll call, then the empty thread link box and Mark as posted once it has one, then Demo.K's signing and
                // mark on Sign and mark, then Confirm practice took place: the button on Close for review, or the item in
                // the page's More menu, or that menu's button while the menu is shut. A step's tab is blue only while
                // another step is open.
                'highlight' => match (true) {
                    ! $facts['created'] => self::onRollcallStep(1, '[data-testid="create-rollcall"]'),
                    ! $facts['posted'] => self::onRollcallStep(2, '[data-testid="thread-url"]:placeholder-shown', '[data-testid="mark-posted"]:not(:disabled)'),
                    $demo !== null && ! $facts['demoSigned'] => self::onRollcallStep(3, ...self::choiceOf('signature', $demo->id)),
                    $demo !== null && ! $facts['demoMarked'] => self::onRollcallStep(3, ...self::choiceOf('practice', $demo->id)),
                    ! $facts['confirmed'] => self::CONFIRM,
                    default => null,
                },
                'checklist' => [
                    ['label' => 'Open the roll call of 1st Section', 'done' => $opened($rollcall)],
                    ['label' => 'Choose Create roll call', 'done' => $facts['created']],
                    ['label' => 'Paste a thread link and choose Mark as posted', 'done' => $facts['posted']],
                    ['label' => 'Choose a Roll call signing for SPC Demo.K', 'done' => $facts['demoSigned']],
                    ['label' => 'Choose an Attendance (SP) mark for SPC Demo.K', 'done' => $facts['demoMarked']],
                    ['label' => 'Confirm practice took place, in the ⋯ menu', 'done' => $facts['confirmed']],
                ],
            ],
            'weekly-report' => $closesOnRollcall ? [
                'title' => 'Close the week and send the report',
                'body' => 'On Close for review, open Training, notes and checks. Write the training topic and a short note, then choose Close and send report. Tick that you read the preview and send it.',
                'href' => $rollcall.'?step=4',
                // A section's report is sent from its roll call's last step; the send dialog opens on the report.
                'area' => ['/rollcall', '/reports'],
                'note' => 'A sent report can still be changed until it is due. Here it goes nowhere.',
                'guide' => 'send-the-weekly-report',
                'nav' => self::nav('Roll call'),
                // On Close for review: the collapsed Training, notes and checks, then the topic, then the notes, then
                // Close and send report. On the report (where the roll call lands, its send dialog open): the subject and
                // notes there if still empty, the "I have read the preview" tick, then Send report.
                'highlight' => match (true) {
                    ! $facts['subject'] => self::onRollcallStep(4, '[data-testid="close-more-toggle"][aria-expanded="false"]', '#training-topic').', #training-subject',
                    ! $facts['note'] => self::onRollcallStep(4, '[data-testid="close-more-toggle"][aria-expanded="false"]', '#close-notes').', #report-notes',
                    ! $opened($report) => self::onRollcallStep(4, '[data-testid="close-send"]'),
                    ! $facts['sent'] => self::SEND,
                    default => null,
                },
                'checklist' => [
                    ['label' => 'Write the training topic', 'done' => $facts['subject']],
                    ['label' => 'Write a short note for command', 'done' => $facts['note']],
                    ['label' => 'Choose Close and send report', 'done' => $opened($report)],
                    ['label' => 'Tick I have read the preview', 'done' => $facts['sent'], 'click' => self::REVIEWED],
                    ['label' => 'Choose Send report', 'done' => $facts['sent']],
                ],
            ] : [
                'title' => 'Send the weekly report',
                'body' => ($hasSubject ? 'Open your unit\'s report, write the topic and a short note' : 'Open your unit\'s report, write a short note').', tick that you read the preview, and send.',
                'href' => $report,
                'area' => '/reports',
                'note' => 'A sent report can still be changed until it is due. Here it goes nowhere.',
                'guide' => 'send-the-weekly-report',
                'nav' => self::nav('Reports'),
                // On the roll-up, the unit's row, then Open report beside it; on the report, the subject (a platoon's
                // topic for its sections), the notes, the "I have read the preview" tick, Review and send, Send report.
                'highlight' => match (true) {
                    $reportUnit !== null && ! $opened($report) => '[data-row-id="'.$reportUnit->id.'"]:not([aria-selected="true"]), [data-report-unit="'.$reportUnit->id.'"] [data-testid="open-report"], '.$this->expandTo($reportUnit),
                    $hasSubject && ! $facts['subject'] => '#training-subject, #platoon-topic',
                    ! $facts['note'] => '#report-notes',
                    ! $facts['sent'] => self::SEND,
                    default => null,
                },
                'checklist' => array_values(array_filter([
                    ['label' => 'Open your unit\'s report', 'done' => $opened($report)],
                    $hasSubject ? ['label' => 'Write the training topic', 'done' => $facts['subject']] : null,
                    ['label' => 'Write a short note for command', 'done' => $facts['note']],
                    ['label' => 'Tick I have read the preview', 'done' => $facts['sent'], 'click' => self::REVIEWED],
                    ['label' => 'Choose Review and send, then Send report', 'done' => $facts['sent']],
                ])),
            ],
            'staff-report' => [
                'title' => 'Send your staff report',
                'body' => 'Say which section practices you attended this week, add anything else you did, then send it.',
                'href' => '/staff-report',
                // Staff reports lists the reader's own with a Send your staff report button.
                'area' => ['/staff-report', '/staff-reports'],
                'note' => 'In the portal it also goes to the staff sheet. Here it does not.',
                'guide' => 'send-a-staff-report',
                'nav' => self::nav('Staff report', 'Staff reports'),
                'highlight' => $facts['staffSent'] ? null : '[data-testid="staff-report-send"], [data-testid="own-staff-report-send"]',
                'checklist' => [
                    ['label' => 'Open your staff report', 'done' => $visited('/staff-report')],
                    ['label' => 'Send it', 'done' => $facts['staffSent']],
                ],
            ],
            'roster' => [
                'title' => 'Read the roster',
                'body' => 'See who is in your unit. Open the Strength tab to see how it changed over the last weeks, then open one trooper\'s page.',
                'href' => $roster,
                'note' => null,
                'guide' => 'read-your-roster',
                'nav' => self::nav('Roster'),
                // The Strength tab, then the way to a trooper's page: Order of battle while no trooper rows are shown,
                // then Demo.K's row, or any trooper's name link when Demo.K is not there. The row's highlight waits while a
                // flyout is open (RecordFlyout renders a sheet-content), so it never points under the overlay.
                'highlight' => match (true) {
                    ! $strength => '[data-testid="view-strength"]',
                    ! $visited('/troopers/') => implode(', ', array_filter([
                        'body:not(:has([data-member], .tr-trooper)) [data-testid="view-orbat"]',
                        $demo === null ? null : 'body:not(:has([data-slot="sheet-content"])) :is([data-testid="trooper-'.$demo->id.'"], [data-testid="matrix-trooper-'.$demo->id.'"])',
                        $demo === null ? '[data-testid="trooper-link"]' : null,
                    ])),
                    default => null,
                },
                'checklist' => [
                    ['label' => 'Open the roster', 'done' => $visited('/roster')],
                    ['label' => 'Open the Strength tab', 'done' => $strength],
                    ['label' => 'Open a trooper\'s page', 'done' => $visited('/troopers/')],
                ],
            ],
            'admin' => [
                'title' => 'Look at the Admin pages',
                'body' => 'Open Org structure to see the practice unit, then the Audit log. Everything you did in the tutorial is there, and only there.',
                'href' => '/settings/org-structure',
                'note' => 'The real audit log has none of it.',
                'guide' => null,
                // Both pages are in the sidebar: the one still to open.
                'nav' => null,
                'highlight' => match (true) {
                    ! $visited('/settings/org-structure') => self::nav('Org structure'),
                    ! $visited('/settings/audit-log') => self::nav('Audit log'),
                    default => null,
                },
                'checklist' => [
                    ['label' => 'Open Org structure', 'done' => $visited('/settings/org-structure')],
                    ['label' => 'Open the Audit log', 'done' => $visited('/settings/audit-log')],
                ],
            ],
        ];

        if ($track === TutorialTrack::FixProblems) {
            $steps = $this->fixSteps($week, $section, $opened, $rollcall, $facts['confirmed']);
        }

        return array_map(function (string $id) use ($steps) {
            $step = $steps[$id];

            return ['id' => $id, 'highlight' => null, 'nav' => null, 'area' => null, ...$step, 'done' => collect($step['checklist'])->every(fn (array $item) => $item['done'])];
        }, self::idsFor($persona, $track));
    }

    /**
     * The fixing problems tutorial's steps: a make-up, a guest, the report they block, and a section's report still out.
     *
     * @param  callable(string): bool  $opened
     * @return array<string, array<string, mixed>>
     */
    /**
     * The roll-up opens two levels deep, so for a battalion leader or an Admin the row to click sits inside a collapsed
     * one: the caret of each collapsed practice unit above `$unit` is pointed at until the row shows.
     */
    private function expandTo(?Unit $unit): string
    {
        $above = match ($unit?->type) {
            UnitType::Section => [PracticeWorld::REGIMENT, PracticeWorld::BATTALION, PracticeWorld::COMPANY, PracticeWorld::PLATOON],
            UnitType::Platoon => [PracticeWorld::REGIMENT, PracticeWorld::BATTALION, PracticeWorld::COMPANY],
            UnitType::Company => [PracticeWorld::REGIMENT, PracticeWorld::BATTALION],
            UnitType::Battalion => [PracticeWorld::REGIMENT],
            default => [],
        };

        return implode(', ', array_map(
            fn (string $callsign) => '[data-row-id="'.($this->practice->unitByCallsign($callsign)?->id ?? 0).'"][aria-expanded="false"] button[aria-label^="Expand"]',
            $above,
        )) ?: '[data-row-id="0"]';
    }

    private function fixSteps(CarbonImmutable $week, ?Unit $section, callable $opened, string $rollcall, bool $confirmed): array
    {
        $other = $this->practice->unitByCallsign(PracticeWorld::OTHER_SECTION);
        $madeUp = $this->practice->trooperByUsername(PracticeWorld::MADE_UP);
        $guest = $this->practice->trooperByUsername(PracticeWorld::GUEST);
        $facts = $this->practice->fixProgress($section?->id, $madeUp?->id, $guest?->id, $week);
        $report = '/reports/'.($section?->id ?? '').'/'.$week->toDateString();
        $otherRollcall = '/rollcall/'.($other?->id ?? '');

        return [
            'makeup' => [
                'title' => 'Add a make-up',
                'body' => 'CPL Sample.R missed this week\'s practice and made it up at another unit\'s practice. On the Sign and mark step, mark them Make-up complete, then pick Another section\'s practice and 2/1/A/9-7, 2nd Section.',
                'href' => $rollcall,
                'note' => 'A mark you set by hand always wins over the game server.',
                'guide' => null,
                'nav' => self::nav('Roll call'),
                'highlight' => $facts['madeUp'] || $madeUp === null ? null : self::onRollcallStep(3, ...self::choiceOf('practice', $madeUp->id)),
                'checklist' => [
                    ['label' => 'Open the roll call of 1st Section', 'done' => $opened($rollcall)],
                    ['label' => 'Mark CPL Sample.R Make-up complete', 'done' => $facts['madeUp']],
                ],
            ],
            'guest' => [
                'title' => 'Add a guest',
                'body' => 'PFC Model.G of 2nd Section played at your practice on a console, so the game server did not see them. Add them under Guests on the Sign and mark step.',
                'href' => $rollcall,
                'note' => 'A guest gets a make-up on their own section\'s roll call, which their leader can change.',
                'guide' => null,
                'nav' => self::nav('Roll call'),
                'highlight' => $facts['guestAdded'] ? null : self::onRollcallStep(3, implode(', ', [
                    '[data-testid="guest-add"]',
                    '[data-testid="guest-search"]',
                    '[data-testid="guest-result-'.($guest?->id ?? 0).'"]',
                ])),
                'checklist' => [
                    ['label' => 'Add PFC Model.G as a guest', 'done' => $facts['guestAdded']],
                ],
            ],
            'blocked-report' => [
                'title' => 'Fix what blocks the report',
                'body' => '1st Section\'s report cannot be sent yet. Follow its checks: confirm the practice on the roll call, give PVT Trial.B\'s miss a reason, then send it and say whether Trial.B made up the practice.',
                'href' => $report,
                // The practice is confirmed on the roll call, so the step's blue follows the reader there.
                'area' => ['/reports', '/rollcall'],
                'note' => 'Send anyway skips a check, but never an unconfirmed practice.',
                'guide' => null,
                'nav' => self::nav('Reports'),
                'highlight' => match (true) {
                    ! $confirmed => '[data-check="confirmed"] a, '.self::CONFIRM,
                    // Confirmed: from the roll call to Reports, on the roll-up to the section's row and Open report,
                    // on the report to Trial.B's reason first and then the send.
                    ! $facts['sectionSent'] => implode(', ', [
                        'body:has([data-step]) [data-testid="nav-Reports"]',
                        '[data-row-id="'.($section?->id ?? 0).'"]:not([aria-selected="true"])',
                        $this->expandTo($section),
                        '[data-report-unit="'.($section?->id ?? 0).'"] [data-testid="open-report"]',
                        '[data-check="unaccounted"]:not([data-done])',
                        'body:has([data-check="unaccounted"][data-done]) :is([data-testid="send-button"], [data-testid="send-anyway"])',
                        '[data-testid="makeup-checks"]',
                        '[data-testid="send-confirm"]',
                    ]),
                    default => null,
                },
                'checklist' => [
                    ['label' => 'Confirm the practice', 'done' => $confirmed],
                    ['label' => 'Open 1st Section\'s report', 'done' => $opened($report)],
                    ['label' => 'Send the report, with PVT Trial.B\'s make-up answered', 'done' => $facts['sectionSent']],
                ],
            ],
            'missing-report' => [
                'title' => 'Chase a missing report',
                'body' => '2nd Section has not sent its report. Find it on the roll-up, copy the reminder for its leader, then choose Open roll call to see what is left.',
                'href' => '/reports',
                'area' => ['/reports', '/rollcall'],
                'note' => 'Here the reminder goes nowhere. In the portal, paste it to the section leader.',
                'guide' => null,
                'nav' => self::nav('Reports'),
                // Until both items are done: the copy is ticked in the browser, so the coach drops the blue once it is.
                'highlight' => $other === null ? null : implode(', ', [
                    // On a sent report (1st Section's, where the step before ends): back to the roll-up.
                    'body:not(:has([data-check])) nav[aria-label="Report mode"] a[href="/reports"]',
                    '[data-row-id="'.$other->id.'"]:not([aria-selected="true"])',
                    $this->expandTo($other),
                    '[data-report-unit="'.$other->id.'"] :is([data-testid="copy-reminder"], [data-testid="open-rollcall"])',
                    '[data-reminder-unit="'.$other->id.'"]',
                    '[data-check="confirmed"] a',
                ]),
                'checklist' => [
                    // Its own panel's Copy reminder, or the one beside it on its platoon's panel.
                    ['label' => 'Copy the reminder for 2nd Section', 'done' => false, 'click' => '[data-report-unit="'.($other?->id ?? 0).'"] [data-testid="copy-reminder"], [data-reminder-unit="'.($other?->id ?? 0).'"]'],
                    ['label' => 'Open 2nd Section\'s roll call', 'done' => $opened($otherRollcall)],
                ],
            ],
        ];
    }
}
