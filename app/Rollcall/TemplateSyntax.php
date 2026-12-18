<?php

namespace App\Rollcall;

/**
 * The grammar of a rollcall template (Story 3.10, AD-17), checked when an Admin saves one so a typo is refused instead
 * of reaching every section's rollcall. The renderer is `resources/js/lib/bbcode.js`, which runs in the browser so the
 * preview follows each toggle; this is its twin for validation only. Both read the shared cases in
 * `tests/Fixtures/bbcode-templates.json`, so they accept and refuse the same templates with the same messages.
 *
 * The language is Mustache's core and nothing more, so it cannot run code:
 *   {{name}} and {{name|upper}}   print a value
 *   {{#name}} ... {{/name}}       repeat for each trooper (`troopers`), event (`events`), class (`classes`) or
 *                                 both (`events_and_classes`), or show when a flag or value is set
 *   {{^name}} ... {{/name}}       show when it is not set
 * Every name comes from the fixed lists below.
 */
final class TemplateSyntax
{
    /** Names printable anywhere in a template. */
    public const TOP_STRINGS = ['unit', 'unit_name', 'nickname', 'week', 'week_start', 'week_end', 'training_date', 'training_topic', 'coc', 'coc_levels', 'events', 'classes', 'events_and_classes', 'count', 'signed', 'attended', 'sp_attendance', 'patch', 'airframe_label', 'columns'];

    /** Yes-or-no names about the whole post, usable only as sections, anywhere in a template. */
    public const TOP_FLAGS = ['fireteams_shown', 'flights_shown', 'airframes_shown'];

    /**
     * The lists a template may repeat over: the troopers, the week's calendar events (#751), apart from them the week's
     * classes (14DEC26), and both together in start order (17DEC26). `events`, `classes` and `events_and_classes` are
     * also values, which print each one on its own line. Lists do not nest.
     */
    public const LISTS = ['troopers', 'events', 'classes', 'events_and_classes'];

    /** Names printable inside {{#troopers}}. */
    public const ROW_STRINGS = ['n', 'role', 'rank', 'rank_short', 'rank_icon', 'rank_icon_width', 'rank_insignia', 'qualification', 'qualification_name', 'airframe', 'vehicle', 'flight', 'flight_number', 'group', 'group_bar', 'wings_callsign', 'name', 'name_link', 'display_name', 'milpac_url', 'rc', 'sp', 'rc_image', 'sp_image'];

    /**
     * Yes-or-no names, usable only as sections, inside {{#troopers}}. `sp_attached` is never set since Attached merged
     * into Make-up complete (2026-10-30); it stays a name a template may use, so a template saved before still renders.
     */
    public const ROW_FLAGS = ['sp_present', 'sp_missed', 'sp_excused', 'sp_makeup', 'sp_attached', 'sp_loa', 'sp_unmarked', 'rc_yes', 'rc_no', 'rc_makeup_requested', 'rc_excused', 'rc_loa', 'rc_unsigned', 'is_sl', 'is_asl', 'is_ftl', 'is_flight_lead', 'flight_start', 'group_start'];

    /** Names printable inside {{#events}} (#751), {{#classes}} and {{#events_and_classes}}. */
    public const EVENT_STRINGS = ['event_name', 'event_start', 'event_url'];

    public const FILTERS = ['upper', 'lower'];

    /** What each list repeats for, in the message that says it cannot be printed. */
    private const EACH = ['troopers' => 'trooper', 'events' => 'event', 'classes' => 'class', 'events_and_classes' => 'event or class'];

    /**
     * A template an Admin can start from when a company has none: the mockup's post, with a table of troopers and a
     * mark for each status, each trooper's rank insignia before their name. `{{rank_icon}}` is empty when Cav sends no
     * insignia, so the [IMG] tag sits in a `{{#rank_icon}}` section and prints nothing then. `{{rank_icon_width}}` sizes
     * each insignia so every rank looks the same size on the forum, which scales the height to match. It follows the
     * grammar, which a test checks. A Role column (Section Leader, Assistant Section Leader, FTL Alpha) shows only when the
     * section shows fireteam leaders and has at least one (`{{#fireteams_shown}}`); otherwise the table is as before.
     */
    public const STARTER = <<<'BBCODE'
[center]
[b]{{unit}} ROLL CALL | {{week|upper}}[/b]
[/center]

[b]Roll Call Accountability[/b]
[table]
[tr][th]#[/th][th]Name[/th]{{#fireteams_shown}}[th]Role[/th]{{/fireteams_shown}}[th]Signed RC[/th][th]Attended SP[/th][/tr]
{{#troopers}}[tr][td]{{n}}[/td][td]{{#rank_icon}}[img width="{{rank_icon_width}}" height="auto"]{{rank_icon}}[/img] {{/rank_icon}}{{rank}} {{name}}[/td]{{#fireteams_shown}}[td]{{role}}[/td]{{/fireteams_shown}}[td]{{#rc_yes}}✓{{/rc_yes}}{{#rc_no}}✗{{/rc_no}}{{#rc_makeup_requested}}MU{{/rc_makeup_requested}}{{#rc_excused}}EX{{/rc_excused}}{{#rc_loa}}LOA{{/rc_loa}}{{#rc_unsigned}}-{{/rc_unsigned}}[/td][td]{{#sp_present}}✓{{/sp_present}}{{#sp_missed}}✗{{/sp_missed}}{{#sp_excused}}EX{{/sp_excused}}{{#sp_makeup}}MU{{/sp_makeup}}{{#sp_loa}}LOA{{/sp_loa}}{{#sp_unmarked}}-{{/sp_unmarked}}[/td][/tr]
{{/troopers}}{{^troopers}}[tr][td]No troopers are placed in this section.[/td][/tr]
{{/troopers}}[/table]
BBCODE;

    /** One run of whitespace in each place, so a long run of spaces inside "{{ ... }}" cannot make the match slow. */
    private const TAG = '/\{\{\s*(?:([#^\/])\s*)?([a-z_]+)\s*(?:\|\s*([a-z]+)\s*)?\}\}/';

    /**
     * Null when the template is well formed, otherwise a sentence saying what is wrong.
     */
    public static function check(string $source): ?string
    {
        // A regex that fails (a backtrack or JIT limit) must never read as a valid template.
        if (preg_match_all(self::TAG, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return 'This template could not be checked.';
        }

        /** @var list<array{name: string, inverted: bool}> $stack */
        $stack = [];
        $last = 0;

        foreach ($matches as $match) {
            [$whole, $offset] = $match[0];
            $mark = $match[1][0];
            $name = $match[2][0];
            $filter = isset($match[3]) && $match[3][1] !== -1 ? $match[3][0] : null;

            if (str_contains(substr($source, $last, $offset - $last), '{{')) {
                return 'A "{{" with no matching "}}", or a tag that is not recognised.';
            }

            $last = $offset + strlen($whole);
            // The list the tag sits inside, if any: its own names may be used there.
            $list = self::openList($stack);

            if ($mark === '/') {
                if ($stack === []) {
                    return "\"{{/{$name}}}\" closes a section that is not open.";
                }

                $open = end($stack);

                if ($open['name'] !== $name) {
                    return "\"{{/{$name}}}\" does not match the open section \"{{".($open['inverted'] ? '^' : '#')."{$open['name']}}}\".";
                }

                array_pop($stack);

                continue;
            }

            if ($filter !== null && $mark !== '') {
                return "A section \"{{{$mark}{$name}}}\" takes no filter.";
            }

            if ($mark === '#' || $mark === '^') {
                $known = in_array($name, self::LISTS, true)
                    || in_array($name, self::TOP_STRINGS, true)
                    || in_array($name, self::TOP_FLAGS, true)
                    || self::inList($name, $list, [...self::ROW_STRINGS, ...self::ROW_FLAGS, ...self::EVENT_STRINGS]);

                if (! $known) {
                    return self::unknownName($name, $list);
                }

                if (in_array($name, self::LISTS, true) && $list === $name) {
                    return "\"{{#{$name}}}\" cannot be nested inside itself.";
                }

                if (in_array($name, self::LISTS, true) && $list !== null) {
                    return "\"{{#{$name}}}\" cannot go inside \"{{#{$list}}}\".";
                }

                $stack[] = ['name' => $name, 'inverted' => $mark === '^'];

                continue;
            }

            if (in_array($name, self::LISTS, true) && ! in_array($name, self::TOP_STRINGS, true)) {
                return "\"{$name}\" cannot be printed; use {{#{$name}}}...{{/{$name}}} to repeat for each ".self::EACH[$name].'.';
            }

            if (in_array($name, self::ROW_FLAGS, true) || in_array($name, self::TOP_FLAGS, true)) {
                return "\"{$name}\" is a yes-or-no value, so use {{#{$name}}}...{{/{$name}}} rather than printing it.";
            }

            if (! (in_array($name, self::TOP_STRINGS, true) || self::inList($name, $list, [...self::ROW_STRINGS, ...self::EVENT_STRINGS]))) {
                return self::unknownName($name, $list);
            }

            if ($filter !== null && ! in_array($filter, self::FILTERS, true)) {
                return "Unknown filter \"{$filter}\"; use ".implode(' or ', self::FILTERS).'.';
            }
        }

        if (str_contains(substr($source, $last), '{{')) {
            return 'A "{{" with no matching "}}", or a tag that is not recognised.';
        }

        if ($stack !== []) {
            return 'The section "{{#'.end($stack)['name'].'}}" is never closed.';
        }

        return null;
    }

    /**
     * The names that may be used only inside each list, by the list.
     *
     * @return array<string, list<string>>
     */
    private static function inLists(): array
    {
        return ['troopers' => [...self::ROW_STRINGS, ...self::ROW_FLAGS], 'events' => self::EVENT_STRINGS, 'classes' => self::EVENT_STRINGS, 'events_and_classes' => self::EVENT_STRINGS];
    }

    /**
     * The outermost list open on the stack, or null outside every list.
     *
     * @param  list<array{name: string, inverted: bool}>  $stack
     */
    private static function openList(array $stack): ?string
    {
        foreach ($stack as $frame) {
            if (in_array($frame['name'], self::LISTS, true)) {
                return $frame['name'];
            }
        }

        return null;
    }

    /**
     * Whether `$name` is one of `$names` that the open list lets a template use.
     *
     * @param  list<string>  $names
     */
    private static function inList(string $name, ?string $list, array $names): bool
    {
        return $list !== null && in_array($name, $names, true) && in_array($name, self::inLists()[$list], true);
    }

    /** A name of a list's own used outside that list is named as such; anything else is unknown. */
    private static function unknownName(string $name, ?string $list): string
    {
        foreach (self::inLists() as $owner => $names) {
            if ($owner !== $list && in_array($name, $names, true)) {
                return "\"{$name}\" can only be used inside {{#{$owner}}}.";
            }
        }

        return "Unknown name \"{$name}\".";
    }
}
