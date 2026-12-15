<?php

namespace App\Http\Controllers;

use App\Commands\WeeklyReports\SectionTrainingSubject;
use App\Models\PlatoonTrainingTopic;
use App\Models\UnaccountedReason;
use App\Models\Unit;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportStatus;
use App\Repositories\PlatoonTrainingTopicRepository;
use App\Repositories\RollcallFlow;
use App\Repositories\SectionPracticeRepository;
use App\Repositories\UnitRepository;
use App\Repositories\WeeklyReportRepository;
use App\Support\Time\WeekOf;
use Carbon\CarbonImmutable;

/**
 * The roll call's weekly cycle (#703): the `flow` prop, which flow the week follows and whether its roll call was
 * created, the `training` prop, the week's training topic as the weekly report holds it, and the `lastTopic` prop, the
 * topic of the section's last week that had one, which the Create step offers. The roll call page reads
 * both on load and its cycle writes answer with them, so the page and the server show the same state.
 */
final class RollcallCycleProps
{
    /** How many earlier weeks {@see self::lastTopic()} looks back for a topic. */
    public const LAST_TOPIC_WEEKS = 4;

    public function __construct(
        private readonly WeeklyReportRepository $reports,
        private readonly PlatoonTrainingTopicRepository $topics,
        private readonly UnitRepository $units,
        private readonly SectionPracticeRepository $practices,
    ) {}

    /**
     * `version` is {@see RollcallFlow::V1} or {@see RollcallFlow::V2}; `created` says when and by whom a flow 2 roll call
     * was created, null until it is (and always for flow 1, which has no create step).
     *
     * @return array{version: int, created: array{at: string, by: ?string}|null}
     */
    public function flow(Unit $section, CarbonImmutable $weekStart): array
    {
        $practice = $this->practices->find($section->id, $weekStart);

        return [
            'version' => RollcallFlow::of($practice, $weekStart),
            'created' => $practice?->rollcall_created_at === null ? null : [
                'at' => $practice->rollcall_created_at->toIso8601String(),
                'by' => $practice->rollcallCreatedBy?->username,
            ],
        ];
    }

    /**
     * The section's draft report as the close step writes it (#703): its `notes`, the `unaccounted` reasons chosen
     * (`[{trooper_id, reason}]`), and the `reasons` a trooper may be given (`[{value, label}]`). A sent report shows what
     * it froze.
     *
     * @return array{notes: ?string, unaccounted: list<array{trooper_id: int, reason: string}>, reasons: list<array{value: string, label: string}>}
     */
    public function draft(Unit $section, CarbonImmutable $weekStart): array
    {
        $report = $this->reports->find($section->id, $weekStart);

        return [
            'notes' => $report?->notes,
            'unaccounted' => array_values($report->unaccounted ?? []),
            'reasons' => array_map(fn (UnaccountedReason $reason) => ['value' => $reason->value, 'label' => $reason->label()], UnaccountedReason::cases()),
        ];
    }

    /**
     * `subject` is the topic the report shows: the platoon's when it enforces one, else the section's own, else the
     * platoon's (a sent report keeps the subject it froze). `platoon` names the platoon whose topic is set, null with
     * none. `canEdit` is false for a viewer who cannot write the section, a sent week, a week before the floor, or a
     * topic the platoon enforces; a view-as preview is the page's to say.
     *
     * @return array{subject: ?string, enforced: bool, platoon: ?string, canEdit: bool}
     */
    public function training(Unit $section, CarbonImmutable $weekStart, bool $canWrite): array
    {
        $report = $this->reports->find($section->id, $weekStart);
        $sent = $report?->status === WeeklyReportStatus::Sent;
        $topic = $sent ? null : $this->topics->forSection($section, $weekStart);
        $platoon = $topic === null ? null : $this->units->find($topic->unit_id);

        return [
            'subject' => $this->subjectOf($report, $topic),
            'enforced' => (bool) $topic?->enforced,
            'platoon' => $platoon?->name,
            'canEdit' => $canWrite && ! $sent && ! WeekOf::isBeforeFloor($weekStart) && ! $topic?->enforced,
        ];
    }

    /**
     * The topic a weekly class trained last (0.9.0, topic carry-over): the subject of the section's most recent earlier
     * week that has one, looking back {@see self::LAST_TOPIC_WEEKS} weeks, so a week off or a week nobody typed a topic
     * for does not lose it. The subject is the one the report shows for that week, as {@see self::training()} gives it
     * (a sent report's frozen one, else the platoon's enforced topic, the section's own, or the platoon's). `week` is
     * that week's start, `YYYY-MM-DD`. The Create step offers it, so it is null once this week's roll call is created,
     * on a week of the three-step flow, which has no Create step, and when no recent week has a topic. Only the topic
     * carries over: the date comes from the practice slot.
     *
     * @return array{subject: string, week: string}|null
     */
    public function lastTopic(Unit $section, CarbonImmutable $weekStart): ?array
    {
        $practice = $this->practices->find($section->id, $weekStart);

        if ($practice?->rollcall_created_at !== null || RollcallFlow::of($practice, $weekStart) !== RollcallFlow::V2) {
            return null;
        }

        for ($back = 1; $back <= self::LAST_TOPIC_WEEKS; $back++) {
            $week = $weekStart->subWeeks($back);
            $report = $this->reports->find($section->id, $week);
            $topic = $report?->status === WeeklyReportStatus::Sent ? null : $this->topics->forSection($section, $week);
            $subject = trim((string) $this->subjectOf($report, $topic));

            if ($subject !== '') {
                return ['subject' => $subject, 'week' => $week->toDateString()];
            }
        }

        return null;
    }

    /**
     * A week's topic as its report shows it: the subject a sent report froze, else the platoon's enforced topic, the
     * section's own entry, or the platoon's topic ({@see SectionTrainingSubject::effective()}). `$topic` is the
     * platoon's for that week, and is not read for a sent report.
     */
    private function subjectOf(?WeeklyReport $report, ?PlatoonTrainingTopic $topic): ?string
    {
        return $report?->status === WeeklyReportStatus::Sent ? $report->training_subject : SectionTrainingSubject::effective($topic, $report?->training_subject);
    }
}
