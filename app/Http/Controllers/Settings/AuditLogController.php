<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\PageAccess;
use App\Authorization\ScopeResolver;
use App\Http\Controllers\Controller;
use App\Models\ArtifactType;
use App\Models\AuditLogEntry;
use App\Models\FireteamAssignment;
use App\Models\FireteamSetting;
use App\Models\FlightSeat;
use App\Models\Game;
use App\Models\GameIdentityText;
use App\Models\GamePlayerDismissal;
use App\Models\GameServer;
use App\Models\PlatoonTrainingTopic;
use App\Models\PortalRoleGrant;
use App\Models\SectionPractice;
use App\Models\Template;
use App\Models\TemplateVersion;
use App\Models\TrainingPlan;
use App\Models\Trooper;
use App\Models\TrooperCallsign;
use App\Models\TrooperCourse;
use App\Models\TrooperGameIdentity;
use App\Models\Unit;
use App\Models\UnitTemplateChoice;
use App\Models\UnitType;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Repositories\AuditLogRepository;
use App\Repositories\AuditSubject;
use App\Repositories\UnitRepository;
use App\Support\Time\WeekLabel;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin audit-log review (Story 1.14, AD-16). Reads `AuditLogRepository` directly per the slim,
 * Laravel-idiomatic layer model (mirrors `StaffGrantsController`). Unlike `StaffGrants`, viewing
 * itself is Admin-only (AC #4) — there is no read/write split here, so the gate covers the whole
 * action.
 */
class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogRepository $auditLog,
        private readonly ScopeResolver $scope,
        private readonly UnitRepository $units,
        private readonly PageAccess $pages,
    ) {}

    public function index(Request $request): Response
    {
        // `actsAsAdmin`, not the raw flag: an Admin previewing a leader (view-as, Story 1.13)
        // sees what that leader would — no audit log.
        $this->pages->adminSetting($request->user(), 'Only an Admin may review the audit log.')->orAbort();

        $filters = $request->validate([
            'actor_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:255'],
            'target_type' => ['nullable', 'string', 'max:255'],
            'target_id' => ['nullable', 'string', 'max:255'],
            // `date_format:Y-m-d`, not the looser `date` rule — `date` accepts anything
            // `strtotime()` parses (e.g. "now", "+1 day"), which `AuditLogRepository::filtered()`
            // would then hand straight to the query, silently returning an empty result instead
            // of failing loudly. `Y-m-d` matches what the `<input type="date">` controls emit.
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            // The entries about this unit or anything under it.
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ]);

        $tree = $this->units->tree();

        $entries = $this->auditLog->filtered(
            actorId: $filters['actor_id'] ?? null,
            action: $filters['action'] ?? null,
            targetType: $filters['target_type'] ?? null,
            targetId: $filters['target_id'] ?? null,
            dateFrom: $filters['date_from'] ?? null,
            dateTo: $filters['date_to'] ?? null,
            withinUnit: isset($filters['unit_id']) ? $tree->firstWhere('id', (int) $filters['unit_id']) : null,
        );

        // What the page's entries changed, read once for the whole page (one query per target type), so each entry can
        // link to it without a query of its own.
        $targets = $this->auditLog->targetsOf($entries->items());

        $units = $tree->keyBy('id');
        $entries = $entries->through(fn (AuditLogEntry $entry) => [
            'id' => $entry->id,
            'actor' => $entry->actor?->username ?? 'System',
            // Who an Admin was acting as when they did this (#379): a person ("acting as Vasquez.R"), or a billet
            // ("acting as Section Leader 2/1/A/1-7"; a unit deleted since reads "a unit since deleted").
            'onBehalfOf' => $entry->onBehalfOf?->username ?? match (true) {
                $entry->on_behalf_of_unit_id === null => null,
                default => $units->get($entry->on_behalf_of_unit_id)?->billet() ?? 'a unit since deleted',
            },
            'action' => $entry->action,
            'target_type' => $entry->target_type,
            'target_id' => $entry->target_id,
            'link' => $this->link($targets["{$entry->target_type}#{$entry->target_id}"] ?? null),
            // The page the change was made on, to open it again (`{ href, label }`), or null for an entry from before
            // pages were kept, or one with no page behind it (a sync).
            'page' => self::pageLink($entry->page),
            // What the entry is about and what it changed: as written with the entry, or for an older entry without
            // them, the subject read from its target as it is now (null when the target is gone).
            'subject' => $entry->details['subject'] ?? AuditSubject::describe($targets["{$entry->target_type}#{$entry->target_id}"] ?? null),
            'changes' => $entry->details['changes'] ?? [],
            'reason' => $entry->reason,
            'content_digest' => $entry->content_digest,
            'created_at' => $entry->created_at->toIso8601String(),
        ])
            // Without this, `next_page_url`/`prev_page_url` carry no query string (Laravel only
            // appends one that's been set explicitly), so paging silently drops every filter and
            // the Admin ends up looking at an unfiltered page while the form still shows the
            // filters they set.
            ->appends(array_filter($filters, fn ($value) => $value !== null));

        return Inertia::render('Settings/AuditLog', [
            'entries' => $entries,
            'filters' => $filters,
            'actorOptions' => $this->auditLog->actors()->map(fn ($user) => [
                'id' => $user->id,
                'username' => $user->username,
            ])->values(),
            'actionOptions' => $this->auditLog->actions()->values(),
            // Every unit, in tree order, for the unit filter.
            'unitOptions' => $tree->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'label' => $unit->callsign ? "{$unit->callsign} {$unit->name}" : $unit->name,
                'depth' => max(0, substr_count($unit->path, '/') - 1),
            ])->values(),
        ]);
    }

    /**
     * Where to see what an entry changed, and what to call it: a section practice's rollcall week, a weekly report, a
     * unit's roster, a trooper's milpac (also for their game identities, courses and placement, and for the portal user
     * they sign in as), a template (a company's or the regiment default), a section's template pick,
     * the staff grants, a platoon's training plan, a section's rollcall (for its fireteams and fireteam display), a platoon's report week (for its
     * training topic), the Games page (for a game), the Servers tab of Games and servers (for a game server), or the rollcall week where a dismissed player was last captured. Null
     * when the target is gone or has no page.
     *
     * @return array{href: string, label: string}|null
     */
    /** The page names, by the first part of a portal address. */
    private const PAGES = [
        'home' => 'Home',
        'roster' => 'Roster',
        'rollcall' => 'Roll call',
        'reports' => 'Reports',
        'staff-report' => 'Staff report',
        'staff-reports' => 'Staff reports',
        'training-plans' => 'Training plan',
        'troopers' => 'Trooper page',
        'readiness' => 'Training readiness',
        'game-identities' => 'Game identities',
        'changelog' => 'Changelog',
        'docs' => 'Guides',
        'notifications' => 'Notifications',
    ];

    /**
     * A link to the page a change was made on: its address as kept with the entry, named after the page, such as
     * "Roll call" or "Settings, Org structure". Null when no page was kept, or for anything that is not a path on this
     * portal (an entry stored before that was checked), so the log never links to another site.
     *
     * @return array{href: string, label: string}|null
     */
    public static function pageLink(?string $page): ?array
    {
        // A path on this portal only, as `AuditPage::isLocal()` keeps it (Deptrac keeps controllers off Support\Audit):
        // a single leading `/`, and no backslash or control character a browser may read as `/` or drop.
        if ($page === null || ! str_starts_with($page, '/') || str_starts_with($page, '//') || preg_match('/[\x00-\x1F\x7F\\\\]/', $page) === 1) {
            return null;
        }

        $parts = array_values(array_filter(explode('/', (string) parse_url($page, PHP_URL_PATH)), fn (string $part) => $part !== ''));
        $first = $parts[0] ?? 'home';
        $label = match (true) {
            $first === 'settings' && isset($parts[1]) => 'Settings, '.ucfirst(str_replace('-', ' ', $parts[1])),
            isset(self::PAGES[$first]) => self::PAGES[$first],
            default => ucfirst(str_replace('-', ' ', $first)),
        };

        return ['href' => $page, 'label' => $label];
    }

    private function link(?object $target): ?array
    {
        $unit = fn (?Unit $unit) => $unit?->callsign ?? $unit?->name;

        return match (true) {
            $target instanceof SectionPractice && $target->section !== null => [
                'href' => route('rollcall.show', ['unit' => $target->section_id, 'week' => $target->week_start->toDateString()], false),
                'label' => "{$unit($target->section)} roll call, week ".WeekLabel::range($target->week_start),
            ],
            $target instanceof WeeklyReport && $target->unit !== null => [
                'href' => route('reports.show', ['unit' => $target->unit_id, 'week' => $target->week_start->toDateString()], false),
                'label' => "{$unit($target->unit)} report, week ".WeekLabel::range($target->week_start),
            ],
            $target instanceof Unit => [
                'href' => route('roster.index', ['unit' => $target->id], false),
                'label' => $unit($target),
            ],
            $target instanceof Trooper => $this->trooperLink($target),
            ($target instanceof TrooperGameIdentity || $target instanceof TrooperCourse || $target instanceof TrooperCallsign) && $target->trooper !== null => $this->trooperLink($target->trooper),
            $target instanceof TemplateVersion && $target->template !== null => [
                'href' => $this->templateHref($target->template),
                'label' => "{$this->templateLabel($target->template, $unit)}, version {$target->version}",
            ],
            $target instanceof Template => [
                'href' => $this->templateHref($target),
                'label' => $this->templateLabel($target, $unit),
            ],
            // A section's pick is made on its rollcall; a company's active template on the Templates page.
            $target instanceof UnitTemplateChoice && $target->unit?->type === UnitType::Section => [
                'href' => route('rollcall.show', ['unit' => $target->unit_id], false),
                'label' => "{$unit($target->unit)} roll call template",
            ],
            $target instanceof UnitTemplateChoice && $target->unit !== null => [
                'href' => route('settings.templates', array_filter(['type' => self::icsTab($target->artifact_type), 'company' => $target->unit_id]), false),
                'label' => "{$unit($target->unit)} active template",
            ],
            $target instanceof PortalRoleGrant => [
                'href' => route('settings.staff-grants', [], false),
                'label' => 'Staff grants',
            ],
            $target instanceof FlightSeat && $target->section !== null => [
                'href' => route('rollcall.show', ['unit' => $target->section_id], false),
                'label' => "{$unit($target->section)} flights",
            ],
            $target instanceof FireteamAssignment && $target->section !== null => [
                'href' => route('rollcall.show', ['unit' => $target->section_id], false),
                'label' => "{$unit($target->section)} fireteams",
            ],
            // A section's own display choices live on its rollcall. A company's policy has no page of its own: it is
            // set from any of its sections' rollcalls, so it links nowhere.
            $target instanceof FireteamSetting && $target->unit?->type === UnitType::Section => [
                'href' => route('rollcall.show', ['unit' => $target->unit_id], false),
                'label' => "{$unit($target->unit)} fireteam display",
            ],
            $target instanceof PlatoonTrainingTopic && $target->unit !== null => [
                'href' => route('reports.show', ['unit' => $target->unit_id, 'week' => $target->week_start->toDateString()], false),
                'label' => "{$unit($target->unit)} training topic, week ".WeekLabel::range($target->week_start),
            ],
            $target instanceof TrainingPlan && $target->unit !== null => [
                'href' => route('training-plans.show', ['unit' => $target->unit_id, 'month' => $target->month], false),
                'label' => "{$unit($target->unit)} training plan, {$target->month}",
            ],
            $target instanceof Game => [
                'href' => route('settings.games', [], false),
                'label' => "{$target->name} game",
            ],
            $target instanceof GameServer => [
                'href' => route('settings.games', ['tab' => 'servers'], false),
                'label' => "{$target->name} server",
            ],
            $target instanceof GamePlayerDismissal => $this->dismissalLink($target),
            // A user (a view-as target, a changed Admin flag) links to their trooper's milpac when they have one.
            $target instanceof User && $target->getRelationValue('trooper') !== null => $this->trooperLink($target->getRelationValue('trooper')),
            default => null,
        };
    }

    /**
     * `A/1-7 template "Training week"` (or the section's name for a section's own), or "Regiment default template" for
     * the one with no owner.
     *
     * @param  Closure(?Unit): ?string  $unit
     */
    private function templateLabel(Template $template, Closure $unit): string
    {
        return $template->isRegimentDefault()
            ? 'Regiment default template'
            : "{$unit($template->section ?? $template->company)} template \"{$template->name}\"";
    }

    /**
     * The Templates page open on the template: its company's, or its section's for a section's own, on its kind's tab.
     * Without the tab an ICS template is looked for among the roll call's and the page answers 404.
     */
    private function templateHref(Template $template): string
    {
        $owner = $template->isSectionTemplate() ? ['section' => $template->section_id] : ['company' => $template->company_id];

        return route('settings.templates', array_filter(['type' => self::icsTab($template->artifact_type), ...$owner, 'template' => $template->id]), false);
    }

    /** The Templates page's `type` for an ICS kind; null for the roll call's, the page's default tab. */
    private static function icsTab(?ArtifactType $type): ?string
    {
        return $type?->isIcs() ? $type->value : null;
    }

    /**
     * A dismissal belongs to no unit, so it links to the rollcall week of the latest practice that captured the player,
     * where it is listed with its undo. Null when no stored capture saw the player.
     *
     * @return array{href: string, label: string}|null
     */
    private function dismissalLink(GamePlayerDismissal $dismissal): ?array
    {
        $practice = $dismissal->getRelationValue('latestCapture')?->practice;

        if ($practice?->section === null) {
            return null;
        }

        $section = $practice->section->callsign ?? $practice->section->name;

        return [
            'href' => route('rollcall.show', ['unit' => $practice->section_id, 'week' => $practice->week_start->toDateString()], false),
            'label' => GameIdentityText::reveal($dismissal->player_name)." dismissed, {$section} roll call, week ".WeekLabel::range($practice->week_start),
        ];
    }

    /**
     * @return array{href: string, label: string}
     */
    private function trooperLink(Trooper $trooper): array
    {
        return ['href' => route('troopers.show', ['trooper' => $trooper->id], false), 'label' => $trooper->display_name];
    }
}
