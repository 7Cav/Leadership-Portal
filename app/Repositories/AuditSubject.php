<?php

namespace App\Repositories;

use App\Models\AirframeKind;
use App\Models\AirframeList;
use App\Models\Attendance;
use App\Models\AttendanceStatus;
use App\Models\BattalionSetting;
use App\Models\CavBillet;
use App\Models\CavBilletAcknowledgement;
use App\Models\ChangelogEntry;
use App\Models\ChangelogState;
use App\Models\Course;
use App\Models\CrossSectionSighting;
use App\Models\DiscordMessage;
use App\Models\DiscordSubscription;
use App\Models\ExcusedWeekOverride;
use App\Models\FireteamAssignment;
use App\Models\FireteamSetting;
use App\Models\FlightSeat;
use App\Models\Game;
use App\Models\GameServer;
use App\Models\IcsAutoAdd;
use App\Models\IcsBotSend;
use App\Models\IcsKindOverride;
use App\Models\IcsRecord;
use App\Models\IdentitySource;
use App\Models\Loa;
use App\Models\PlatoonFtx;
use App\Models\PlatoonTrainingTopic;
use App\Models\PortalRoleGrant;
use App\Models\ReportEditRequest;
use App\Models\RoadmapEpic;
use App\Models\RoadmapItem;
use App\Models\RollcallSignature;
use App\Models\SectionPractice;
use App\Models\SectionPracticeSlot;
use App\Models\SignInTitleConfirmation;
use App\Models\StaffReport;
use App\Models\Template;
use App\Models\TemplateVersion;
use App\Models\TrainingPlan;
use App\Models\Trooper;
use App\Models\TrooperAirframe;
use App\Models\TrooperCallsign;
use App\Models\TrooperCourse;
use App\Models\TrooperGameIdentity;
use App\Models\TrooperPlacement;
use App\Models\Unit;
use App\Models\UnitAccountabilitySetting;
use App\Models\UnitActingLead;
use App\Models\UnitArms;
use App\Models\UnitBilletMapping;
use App\Models\UnitGuidon;
use App\Models\UnitOversight;
use App\Models\UnitPatch;
use App\Models\UnitTemplateChoice;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Support\Time\WeekLabel;
use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What an audit entry is about, in words (#audit-detail): its subject ("Staff report of 1LT Lindqvist.P, week 17OCT26
 * to 23OCT26") and the before and after values of what it changed. Written into `audit_log.details` with each new entry,
 * and worked out again from the stored target for an older entry that has none.
 *
 * Reads only relations already loaded (see {@see RELATIONS}), so it never queries on its own. Only the fields listed in
 * {@see FIELDS} are ever shown as changes: free text such as a report's notes stays out.
 */
final class AuditSubject
{
    /** What {@see describe()} reads, per target class: loaded once for a whole page of entries, or once per write. */
    public const RELATIONS = [
        SectionPractice::class => ['section'],
        Attendance::class => ['trooper', 'sectionPractice.section'],
        WeeklyReport::class => ['unit'],
        StaffReport::class => ['trooper'],
        SectionPracticeSlot::class => ['section'],
        BattalionSetting::class => ['unit'],
        UnitAccountabilitySetting::class => ['unit'],
        UnitGuidon::class => ['unit'],
        UnitPatch::class => ['unit'],
        IcsRecord::class => ['trooper', 'unit'],
        IcsKindOverride::class => ['trooper', 'unit'],
        IcsBotSend::class => ['trooper', 'unit'],
        IcsAutoAdd::class => ['unit'],
        ExcusedWeekOverride::class => ['trooper', 'section'],
        Template::class => ['company', 'section'],
        TemplateVersion::class => ['template.company', 'template.section'],
        UnitTemplateChoice::class => ['unit', 'template'],
        PlatoonTrainingTopic::class => ['unit'],
        TrainingPlan::class => ['unit'],
        PlatoonFtx::class => ['platoon'],
        CrossSectionSighting::class => ['trooper', 'practice.section'],
        TrooperCourse::class => ['trooper', 'course'],
        TrooperGameIdentity::class => ['trooper', 'game'],
        TrooperPlacement::class => ['trooper', 'unit'],
        PortalRoleGrant::class => ['user', 'unit'],
        FireteamAssignment::class => ['section'],
        FlightSeat::class => ['section', 'trooper'],
        FireteamSetting::class => ['unit'],
        UnitActingLead::class => ['unit', 'trooper'],
        UnitOversight::class => ['unit', 'trooper'],
        Loa::class => ['trooper'],
        UnitBilletMapping::class => ['unit', 'billet'],
        AirframeList::class => ['unit'],
        UnitArms::class => ['unit'],
        TrooperAirframe::class => ['trooper'],
        TrooperCallsign::class => ['trooper', 'game'],
    ];

    /** The fields shown as before and after, per target class, with the name each reads as. */
    private const FIELDS = [
        SectionPractice::class => ['slot_moved_to' => 'Moved to', 'slot_cancelled' => 'Cancelled', 'confirmed_at' => 'Confirmed', 'not_held' => 'Not held'],
        Attendance::class => ['status' => 'Practice', 'rollcall' => 'Roll call'],
        WeeklyReport::class => ['status' => 'Status', 'unlocked_until' => 'Unlocked until'],
        StaffReport::class => ['attended' => 'Attended', 'practice_type' => 'Practice type', 'ftx_date' => 'FTX date', 'presence_type' => 'Presence', 'office_hour_date' => 'Office hour', 'public_server_check' => 'Public server check', 'public_server_minutes' => 'Public server minutes', 'public_server_reason' => 'Public server reason', 'unlocked_until' => 'Unlocked until'],
        BattalionSetting::class => ['presence_minimum_minutes' => 'Presence minimum'],
        ChangelogEntry::class => ['date' => 'Date', 'body' => 'Text', 'major' => 'Major', 'technical' => 'Technical'],
        ChangelogState::class => ['technical_enabled' => 'Technical entries'],
        RoadmapItem::class => ['title' => 'Title', 'month' => 'Month', 'status' => 'Status', 'epic_id' => 'Epic', 'issue_number' => 'Issue'],
        RoadmapEpic::class => ['title' => 'Title', 'starts_month' => 'Starts', 'issue_number' => 'Issue'],
        UnitGuidon::class => ['format' => 'Format', 'primary_color' => 'Primary color', 'secondary_color' => 'Secondary color', 'top_left_text' => 'Top text', 'bottom_right_text' => 'Bottom text', 'large_text' => 'Large text'],
        UnitPatch::class => ['width' => 'Width', 'height' => 'Height', 'source' => 'Source', 'source_url' => 'From'],
        IcsKindOverride::class => ['type' => 'ICS', 'from_unit' => 'From'],
        IcsBotSend::class => ['status' => 'Forum PM', 'error' => 'Why not sent'],
        Template::class => ['name' => 'Name', 'enabled' => 'Switched on'],
        TrainingPlan::class => ['status' => 'Status'],
        PlatoonFtx::class => ['title' => 'Name', 'starts_at' => 'Starts', 'ends_at' => 'Ends'],
        ReportEditRequest::class => ['status' => 'Edit request'],
        PlatoonTrainingTopic::class => ['subject' => 'Topic', 'enforced' => 'Enforced'],
        TrooperCourse::class => ['status' => 'Status'],
        FireteamAssignment::class => ['role' => 'Role'],
        FireteamSetting::class => ['fireteam_order' => 'Order', 'show_fireteams' => 'Show fireteams', 'sl_asl_lead_fireteams' => 'SL and ASL lead fireteams', 'use_flights' => 'Flights'],
        Unit::class => ['name' => 'Name', 'callsign' => 'Callsign', 'label' => 'Label'],
        Game::class => ['name' => 'Name', 'event_tags' => 'Calendar tags', 'event_calendars' => 'Forum calendars'],
        GameServer::class => ['name' => 'Name'],
        UnitArms::class => ['aviation' => 'Aviation', 'armor' => 'Armor', 'combined_arms' => 'Combined arms'],
        User::class => ['is_admin' => 'Admin'],
        CavBillet::class => ['confirmed_title' => 'Confirmed name', 'unplaced_at' => 'Left unplaced'],
    ];

    private const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    /** How many changed rows of a batch are listed before the rest are counted. */
    private const MEMBER_LIMIT = 20;

    /** @return list<string> */
    public static function relationsOf(string $class): array
    {
        return self::RELATIONS[$class] ?? [];
    }

    /**
     * The details stored with a new entry: the target's subject and what changed on it and, for a batch, on each member
     * row. Called right after the mutation, while each model still knows its values from before the write.
     *
     * @param  list<Model>  $members
     * @return array{subject: ?string, changes: list<array{field: string, from: ?string, to: ?string}>}|null
     */
    public static function details(Model $target, array $members = []): ?array
    {
        $changes = self::changes($target);

        // The members that changed, as copies, so their names load in one query per class rather than one per row.
        $changed = [];
        foreach ($members as $member) {
            if ($member !== $target && ($memberChanges = self::changes($member)) !== []) {
                $changed[] = [clone $member, $memberChanges];
            }
        }
        $listed = array_slice($changed, 0, self::MEMBER_LIMIT);
        collect($listed)->map(fn (array $pair) => $pair[0])->groupBy(fn (Model $model) => $model::class)
            ->each(fn ($models, string $class) => (new EloquentCollection($models->all()))->loadMissing(self::relationsOf($class)));

        foreach ($listed as [$member, $memberChanges]) {
            $who = self::short($member);
            foreach ($memberChanges as $change) {
                $changes[] = [...$change, 'field' => $who !== null ? "{$who}: {$change['field']}" : $change['field']];
            }
        }
        if (count($changed) > self::MEMBER_LIMIT) {
            $changes[] = ['field' => 'And '.(count($changed) - self::MEMBER_LIMIT).' more', 'from' => null, 'to' => null];
        }

        $subject = self::describe(self::loaded($target));

        return $subject === null && $changes === [] ? null : ['subject' => $subject, 'changes' => $changes];
    }

    /** A copy of `$model` with what {@see describe()} reads loaded, leaving the caller's model as it was. */
    private static function loaded(Model $model): Model
    {
        $relations = self::relationsOf($model::class);

        if ($relations === []) {
            return $model;
        }

        $copy = clone $model;

        return $copy->loadMissing($relations);
    }

    /** The entry's subject from its target as stored now, or null when there is nothing more to say than its type. */
    public static function describe(?Model $target): ?string
    {
        $unit = fn (?Unit $unit) => $unit?->callsign ?? $unit?->name ?? 'a unit since deleted';
        $trooper = fn (?Trooper $trooper) => $trooper?->display_name ?? 'a trooper since removed';
        $week = fn (?DateTimeInterface $start) => $start !== null ? ', week '.WeekLabel::range($start) : '';
        $rel = fn (Model $model, string $path) => self::rel($model, $path);

        return match (true) {
            $target instanceof Attendance => 'Practice mark for '.$trooper($rel($target, 'trooper')).', '.$unit($rel($target, 'sectionPractice.section')).$week($rel($target, 'sectionPractice')?->week_start),
            $target instanceof SectionPractice => $unit($rel($target, 'section')).' practice'.$week($target->week_start),
            $target instanceof WeeklyReport => 'Weekly report '.$unit($rel($target, 'unit')).$week($target->week_start),
            $target instanceof StaffReport => 'Staff report of '.$trooper($rel($target, 'trooper')).$week($target->week_start),
            $target instanceof SectionPracticeSlot => 'Practice slot '.$unit($rel($target, 'section')),
            $target instanceof BattalionSetting => 'Presence minimum '.$unit($rel($target, 'unit')),
            $target instanceof UnitAccountabilitySetting => 'Accountability options '.$unit($rel($target, 'unit')),
            $target instanceof ChangelogEntry => 'Changelog entry '.($target->date !== null ? WeekLabel::date($target->date).' ' : '')
                .'"'.Str::limit(ChangelogEntry::plainText((string) $target->body), 60).'"',
            $target instanceof ChangelogState => 'Changelog settings',
            $target instanceof RoadmapItem => 'Roadmap topic "'.Str::limit((string) $target->title, 60).'"',
            $target instanceof RoadmapEpic => 'Roadmap epic "'.Str::limit((string) $target->title, 60).'"',
            $target instanceof UnitGuidon => 'Guidon of '.$unit($rel($target, 'unit')),
            $target instanceof UnitPatch => 'Patch of '.$unit($rel($target, 'unit')),
            $target instanceof IcsRecord => 'ICS for '.$trooper($rel($target, 'trooper')).', '.$unit($rel($target, 'unit')),
            $target instanceof IcsBotSend => 'ICS PM for '.$trooper($rel($target, 'trooper')).', '.$unit($rel($target, 'unit')),
            $target instanceof IcsAutoAdd => 'Auto-add to new ICS PMs, '.$unit($rel($target, 'unit')),
            $target instanceof IcsKindOverride => 'ICS kind for '.$trooper($rel($target, 'trooper')).', '.$unit($rel($target, 'unit')),
            $target instanceof ExcusedWeekOverride => 'Counted week of '.$trooper($rel($target, 'trooper')).', '.$unit($rel($target, 'section')).$week($target->week_start),
            $target instanceof TemplateVersion => self::template($rel($target, 'template'), $unit).', version '.$target->version,
            $target instanceof Template => self::template($target, $unit),
            $target instanceof UnitTemplateChoice => 'Template pick of '.$unit($rel($target, 'unit'))
                .($rel($target, 'template') !== null ? ': "'.$rel($target, 'template')->name.'"' : ''),
            $target instanceof PlatoonTrainingTopic => 'Training topic '.$unit($rel($target, 'unit')).$week($target->week_start),
            $target instanceof TrainingPlan => 'Training plan '.$unit($rel($target, 'unit')).', '.$target->month,
            $target instanceof PlatoonFtx => 'Platoon FTX '.$unit($rel($target, 'platoon')).' "'.Str::limit((string) $target->title, 60).'"'
                .($target->starts_at !== null ? ', '.WeekLabel::date($target->starts_at) : ''),
            $target instanceof CrossSectionSighting => $trooper($rel($target, 'trooper')).' at '.$unit($rel($target, 'practice.section')).$week($target->week_start),
            $target instanceof TrooperCourse => ($rel($target, 'course')?->name ?? 'A course').' for '.$trooper($rel($target, 'trooper')),
            $target instanceof TrooperGameIdentity => ($rel($target, 'game')?->name ?? 'Game').' identity of '.$trooper($rel($target, 'trooper')),
            $target instanceof TrooperPlacement => $trooper($rel($target, 'trooper')).' placed in '.$unit($rel($target, 'unit')),
            $target instanceof PortalRoleGrant => 'Staff grant for '.($rel($target, 'user')?->username ?? 'a user').' on '.$unit($rel($target, 'unit')),
            $target instanceof FireteamAssignment => 'Fireteams '.$unit($rel($target, 'section')),
            $target instanceof FireteamSetting => 'Fireteam display '.$unit($rel($target, 'unit')),
            $target instanceof FlightSeat => 'Flight seat '.FlightSeat::label((int) $target->flight, (int) $target->seat).' for '.$trooper($rel($target, 'trooper')).', '.$unit($rel($target, 'section')),
            $target instanceof AirframeList => 'Approved airframes and vehicles '.$unit($rel($target, 'unit')),
            $target instanceof UnitArms => 'What '.$unit($rel($target, 'unit')).' flies or drives',
            $target instanceof TrooperAirframe => 'Airframe or vehicle of '.$trooper($rel($target, 'trooper')),
            $target instanceof TrooperCallsign => 'Aviator callsign of '.$trooper($rel($target, 'trooper')).' in '.($rel($target, 'game')?->name ?? 'a game since removed'),
            $target instanceof UnitActingLead => 'Acting lead of '.$unit($rel($target, 'unit')).': '.$trooper($rel($target, 'trooper')),
            $target instanceof UnitOversight => 'Oversight of '.$unit($rel($target, 'unit')).': '.$trooper($rel($target, 'trooper')),
            $target instanceof Loa => 'LOA for '.$trooper($rel($target, 'trooper'))
                .($target->starts_at !== null ? ', '.WeekLabel::date($target->starts_at).' to '.($target->ends_at !== null ? WeekLabel::date($target->ends_at) : 'open') : ''),
            $target instanceof UnitBilletMapping => 'Billet "'.($rel($target, 'billet')?->title ?? "position {$target->cav_position_id}").'"'
                .($target->exists ? ' in '.$unit($rel($target, 'unit')) : ''),
            $target instanceof CavBilletAcknowledgement => 'Billet "'.$target->title.'" in two units at once',
            $target instanceof SignInTitleConfirmation => 'Sign-in title "'.$target->title.'" held by nobody',
            $target instanceof CavBillet => 'Billet "'.$target->title.'"'.($target->group_title !== null ? " in {$target->group_title}" : ''),
            $target instanceof DiscordMessage => 'Discord message to '.($target->username ?? 'a trooper').' ('.$target->reason.($target->subject !== null ? ", {$target->subject}" : '').')',
            $target instanceof DiscordSubscription => 'Discord '.$target->topic.' for forum account '.$target->forum_user_id,
            $target instanceof Unit => trim("{$target->callsign} {$target->name}"),
            $target instanceof Trooper => $target->display_name,
            $target instanceof User => $target->username,
            $target instanceof Course => "Course {$target->name}",
            $target instanceof Game => "Game {$target->name}",
            $target instanceof GameServer => "Server {$target->name}",
            default => null,
        };
    }

    /**
     * Before and after of every listed field the write changed. A practice slot reads as one "Slot" change, "none" on
     * the side where there was none (set for the first time, or cleared).
     *
     * @return list<array{field: string, from: ?string, to: ?string}>
     */
    public static function changes(Model $model): array
    {
        if ($model instanceof SectionPracticeSlot) {
            $slot = fn (?array $values) => $values === null ? 'none' : (self::WEEKDAYS[(int) $values['weekday']] ?? '?').' '.self::zulu((int) $values['start_minute']);
            $now = ['weekday' => $model->weekday, 'start_minute' => $model->start_minute];
            $before = [...$now, ...array_intersect_key($model->getPrevious(), $now)];

            return match (true) {
                ! $model->exists => [['field' => 'Slot', 'from' => $slot($now), 'to' => 'none']],
                $model->wasRecentlyCreated => [['field' => 'Slot', 'from' => 'none', 'to' => $slot($now)]],
                $before == $now => [],
                default => [['field' => 'Slot', 'from' => $slot($before), 'to' => $slot($now)]],
            };
        }

        // How an identity was made (#174): shown when the row is made, removed, or made again from another source.
        if ($model instanceof TrooperGameIdentity) {
            $label = fn (mixed $source) => ($source instanceof IdentitySource ? $source : IdentitySource::tryFrom((string) $source) ?? IdentitySource::Typed)->label();
            $previous = $model->getPrevious();

            $sourceChanges = match (true) {
                ! $model->exists => [['field' => 'Source', 'from' => $label($model->source), 'to' => 'none']],
                $model->wasRecentlyCreated => [['field' => 'Source', 'from' => 'none', 'to' => $label($model->source)]],
                array_key_exists('source', $model->getChanges()) && $label($previous['source'] ?? null) !== $label($model->source) => [['field' => 'Source', 'from' => $label($previous['source'] ?? null), 'to' => $label($model->source)]],
                default => [],
            };
            // The gamertag shown beside the ID: set, changed or cleared on an existing row, or given with a new one.
            $gamertagFrom = $model->wasRecentlyCreated ? null : (array_key_exists('gamertag', $previous) ? $previous['gamertag'] : $model->gamertag);
            $gamertagTo = $model->exists ? $model->gamertag : null;
            $gamertagChanged = $model->exists && ($model->wasRecentlyCreated ? $gamertagTo !== null : array_key_exists('gamertag', $model->getChanges()) && $gamertagFrom !== $gamertagTo);

            return $gamertagChanged ? [...$sourceChanges, ['field' => 'Gamertag', 'from' => $gamertagFrom ?? 'none', 'to' => $gamertagTo ?? 'none']] : $sourceChanges;
        }

        // A unit's accountability options (#663): what counts before and after, by label. No row means the unit follows
        // the options above it, which reads "Inherited".
        if ($model instanceof UnitAccountabilitySetting) {
            $list = fn (mixed $options) => $options === null ? 'Inherited'
                : (implode(', ', array_map(fn ($key) => UnitAccountabilitySetting::OPTION_LABELS[$key] ?? (string) $key, (array) $options)) ?: 'Nothing');
            $now = $model->options;
            $previous = $model->getPrevious();
            $before = array_key_exists('options', $previous) ? json_decode((string) $previous['options'], true) : $now;

            return match (true) {
                ! $model->exists => [['field' => 'Counts', 'from' => $list($now), 'to' => 'Inherited']],
                $model->wasRecentlyCreated => [['field' => 'Counts', 'from' => 'Inherited', 'to' => $list($now)]],
                $list($before) === $list($now) => [],
                default => [['field' => 'Counts', 'from' => $list($before), 'to' => $list($now)]],
            };
        }

        // A unit's approved airframes or vehicles (17DEC26): what the list names and the names on it, before and after.
        // No row means the unit uses the list above it, which reads "none".
        if ($model instanceof AirframeList) {
            $kind = fn (mixed $value) => $value === null ? 'none' : ($value instanceof AirframeKind ? $value : AirframeKind::tryFrom((string) $value))?->label() ?? (string) $value;
            $items = fn (mixed $value) => $value === null ? 'none' : (implode(', ', (array) $value) ?: 'none');
            $previous = $model->getPrevious();
            $before = [
                'kind' => array_key_exists('kind', $previous) ? $previous['kind'] : $model->kind,
                'items' => array_key_exists('items', $previous) ? json_decode((string) $previous['items'], true) : $model->items,
            ];
            $now = ['kind' => $model->kind, 'items' => $model->items];

            if (! $model->exists) {
                [$before, $now] = [$now, ['kind' => null, 'items' => null]];
            } elseif ($model->wasRecentlyCreated) {
                $before = ['kind' => null, 'items' => null];
            }

            return array_values(array_filter([
                ['field' => 'Kind', 'from' => $kind($before['kind']), 'to' => $kind($now['kind'])],
                ['field' => 'Approved', 'from' => $items($before['items']), 'to' => $items($now['items'])],
            ], fn (array $change) => $change['from'] !== $change['to']));
        }

        // A trooper's airframe or vehicle (17DEC26), "none" on the side where there was none.
        if ($model instanceof TrooperAirframe) {
            $from = $model->wasRecentlyCreated ? null : (array_key_exists('name', $model->getPrevious()) ? $model->getPrevious()['name'] : $model->name);

            return $from === $model->name ? [] : [['field' => 'Airframe or vehicle', 'from' => $from ?? 'none', 'to' => $model->name ?? 'none']];
        }

        // An aviator callsign (17DEC26): the callsign before and after, and only whether its story changed. The story is
        // for the AO's HQ alone, so the audit log never shows its words.
        if ($model instanceof TrooperCallsign) {
            $previous = $model->getPrevious();
            $was = fn (string $field) => $model->wasRecentlyCreated ? null : (array_key_exists($field, $previous) ? $previous[$field] : $model->{$field});
            $story = fn (mixed $text, mixed $unknown) => (bool) $unknown ? 'Unknown' : ($text === null || $text === '' ? 'none' : 'on file');
            $storyFrom = $story($was('story'), $was('story_unknown'));
            $storyTo = $story($model->story, $model->story_unknown);
            $storyChanged = $storyFrom !== $storyTo || ($storyTo === 'on file' && $was('story') !== $model->story);

            return array_values(array_filter([
                ['field' => 'Callsign', 'from' => $was('callsign') ?? 'none', 'to' => $model->callsign ?? 'none'],
                ['field' => 'Without wings', 'from' => (bool) $was('wings_override') ? 'Yes' : 'No', 'to' => (bool) $model->wings_override ? 'Yes' : 'No'],
                $storyChanged ? ['field' => 'Story', 'from' => $storyFrom, 'to' => $storyTo === 'on file' && $storyFrom === 'on file' ? 'changed' : $storyTo] : null,
            ], fn (?array $change) => $change !== null && $change['from'] !== $change['to']));
        }

        // A billet an Admin placed or moved on Org structure: the unit before and after, read from the units the write
        // loaded (`previousUnit` is null for a billet nothing placed before).
        if ($model instanceof UnitBilletMapping) {
            if (! $model->relationLoaded('previousUnit')) {
                return [];
            }
            $label = fn (?Unit $unit) => $unit === null ? 'none' : ($unit->callsign ?? $unit->name);

            return [['field' => 'Unit', 'from' => $label($model->getRelation('previousUnit')), 'to' => $label($model->getRelation('unit'))]];
        }

        // A billet in two units at once an Admin acknowledged, or whose acknowledgement they undid (2026-11-13).
        if ($model instanceof CavBilletAcknowledgement) {
            return $model->exists
                ? [['field' => 'Acknowledged', 'from' => 'no', 'to' => 'yes']]
                : [['field' => 'Acknowledged', 'from' => 'yes', 'to' => 'no']];
        }

        // A sign-in title an Admin confirmed nobody holds on purpose, or whose confirmation they took back (18DEC26).
        if ($model instanceof SignInTitleConfirmation) {
            return $model->exists
                ? [['field' => 'Confirmed held by nobody', 'from' => 'no', 'to' => 'yes']]
                : [['field' => 'Confirmed held by nobody', 'from' => 'yes', 'to' => 'no']];
        }

        // A guest a leader added or took back (#628): the entry names whose attendance changed.
        if ($model instanceof CrossSectionSighting) {
            if (! $model->isManual()) {
                return [];
            }
            $name = self::rel((clone $model)->loadMissing('trooper'), 'trooper')?->display_name ?? 'a trooper since removed';

            return match (true) {
                ! $model->exists => [['field' => 'Guest', 'from' => $name, 'to' => 'none']],
                $model->wasRecentlyCreated => [['field' => 'Guest', 'from' => 'none', 'to' => $name]],
                default => [],
            };
        }

        $fields = self::FIELDS[$model::class] ?? [];

        // A mark row deleted outright (Undo of a guest's makeup, #628): each value it held goes back to none.
        if ($model instanceof Attendance && ! $model->exists) {
            $changes = [];
            foreach ($fields as $field => $label) {
                $from = self::format($model->{$field});
                if ($from !== 'none') {
                    $changes[] = ['field' => $label, 'from' => $from, 'to' => 'none'];
                }
            }

            return $changes;
        }

        if ($fields === [] || ! $model->exists) {
            return [];
        }

        $previous = $model->getPrevious();
        $changed = array_intersect_key($model->getChanges(), $fields);

        // A first mark creates its row: it reads "none" before, the same as a later change from no mark.
        if ($model instanceof Attendance && $model->wasRecentlyCreated && $changed === []) {
            $changed = array_filter(array_intersect_key($model->getAttributes(), $fields), fn ($value) => $value !== null);
        }
        if ($changed === []) {
            return [];
        }

        // The old values read through the model's own casts, from a copy holding them.
        $before = (clone $model)->setRawAttributes([...$model->getAttributes(), ...$previous]);

        $changes = [];
        foreach (array_keys($changed) as $field) {
            // A game's forum calendars read in the kinds' own order: MySQL keeps a JSON object's keys in an order of its
            // own (shortest first), so the stored value would read `ftx 27; class 20; operation 15`.
            [$from, $to] = $model instanceof Game && $field === 'event_calendars'
                ? [self::format(array_key_exists($field, $previous) ? $before->eventCalendars() : null), self::format($model->eventCalendars())]
                : [self::format(array_key_exists($field, $previous) ? $before->{$field} : null), self::format($model->{$field})];
            if ($from !== $to) {
                $changes[] = ['field' => $fields[$field], 'from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }

    /** A member row's short name in a batch's change list: the trooper it is about, when it is about one. */
    private static function short(Model $model): ?string
    {
        // An identity in a batch reads as whose and on which game (#174), for a fan-out over games or a backfill of troopers.
        if ($model instanceof TrooperGameIdentity) {
            return (self::rel($model, 'trooper')?->display_name ?? 'A trooper').' on '.(self::rel($model, 'game')?->name ?? 'a game');
        }

        // A guest entry's change already names the guest.
        if ($model instanceof CrossSectionSighting) {
            return null;
        }

        $trooper = self::rel($model, 'trooper');

        return $trooper instanceof Trooper ? $trooper->display_name : self::describe($model);
    }

    private static function format(mixed $value): ?string
    {
        return match (true) {
            $value === null => 'none',
            $value instanceof AttendanceStatus => match ($value) {
                AttendanceStatus::Present => 'Attended',
                AttendanceStatus::Missed => 'Not attended',
                AttendanceStatus::Makeup => 'Make-up complete',
                AttendanceStatus::Excused => 'Excused',
                AttendanceStatus::Loa => 'LOA',
            },
            $value instanceof RollcallSignature => Str::ucfirst(str_replace('_', ' ', $value->value)),
            $value instanceof BackedEnum && method_exists($value, 'label') => $value->label(),
            $value instanceof BackedEnum => Str::ucfirst(str_replace('_', ' ', (string) $value->value)),
            $value instanceof DateTimeInterface => self::moment($value),
            is_bool($value) => $value ? 'Yes' : 'No',
            // A list (a game's calendar tags): its items in order, none when it is empty. Lists by key (a game's forum
            // calendars by kind) read `operation 15, 46; class 20`, leaving out an empty one.
            is_array($value) && array_filter($value, 'is_array') !== [] => Str::limit(implode('; ', array_filter(array_map(
                fn ($list, $key) => is_array($list) ? ($list === [] ? '' : $key.' '.implode(', ', array_map('strval', $list))) : $key.' '.$list,
                $value,
                array_keys($value),
            ))) ?: 'none', 60),
            is_array($value) => $value === [] ? 'none' : Str::limit(implode(', ', array_map('strval', $value)), 60),
            is_scalar($value) => Str::limit((string) $value, 60),
            default => null,
        };
    }

    /** `28OCT26`, or `Wed 28OCT26 23 59Z` (hair space, as the UI writes a Zulu time) for a moment with a time of day. */
    private static function moment(DateTimeInterface $value): string
    {
        $utc = CarbonImmutable::instance($value)->utc();

        return $utc->format('His') === '000000'
            ? WeekLabel::date($utc)
            : $utc->format('D').' '.WeekLabel::date($utc).' '.WeekLabel::zulu($utc);
    }

    /** A minute of the day as `23 59Z`, with the hair space the UI puts in a Zulu time. */
    private static function zulu(int $minute): string
    {
        return sprintf("%02d\u{200A}%02dZ", intdiv($minute, 60), $minute % 60);
    }

    /** @param  \Closure(?Unit): string  $unit */
    private static function template(?Template $template, \Closure $unit): string
    {
        // An ICS template says which kind (06DEC26); the roll call's reads as it always did.
        $kind = $template?->artifact_type?->isIcs() ? ' ('.$template->artifact_type->label().')' : '';

        return match (true) {
            $template === null => 'A template since deleted',
            $template->isRegimentDefault() => 'Regiment default template'.$kind,
            default => 'Template "'.$template->name.'" of '.$unit(self::rel($template, 'section') ?? self::rel($template, 'company')).$kind,
        };
    }

    /** A loaded relation along a dotted path, or null where one is missing or not loaded (never a lazy load). */
    private static function rel(Model $model, string $path): mixed
    {
        $current = $model;
        foreach (explode('.', $path) as $name) {
            if (! $current instanceof Model || ! $current->relationLoaded($name)) {
                return null;
            }
            $current = $current->getRelation($name);
        }

        return $current;
    }
}
