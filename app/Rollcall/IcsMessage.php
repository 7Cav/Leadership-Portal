<?php

namespace App\Rollcall;

use App\Models\ArtifactType;
use App\Models\Trooper;
use App\Models\Unit;

/**
 * The ICS message (B/2-7 feedback, 29OCT26): the text a section sends a trooper who has just joined it. It is a template
 * like the roll call's (Administration > Templates > ICS, 06DEC26), in three kinds: for a new trooper, a re-enlistment and an
 * incoming transfer ({@see ArtifactType::ics()}). Leaders write it once with codes such as `{{display_name}}`, and the ICS
 * page fills them in for each trooper. The portal never sends it: the leader copies it into a forum conversation and
 * marks the trooper sent.
 *
 * The codes are a small fixed set, checked when a template is saved ({@see problem()}). Each value is made inert the
 * way the roll call's are (`bbcode.js` `inert()`), so a name can never open or close a BBCode tag.
 */
final class IcsMessage
{
    public const MAX_LENGTH = 10000;

    /** The codes a template may use, with what each prints. Shown on the page in this order. */
    public const CODES = [
        'display_name' => 'Short rank and username, such as PFC Reyes.M',
        'name' => 'The forum username, such as Reyes.M',
        'rank' => 'The full rank, such as Private First Class',
        'rank_short' => 'The short rank, such as PFC',
        'unit' => "The section's callsign, such as 2/1/A/1-7",
        'unit_name' => "The section's name, such as 2nd Section",
        'nickname' => "The section's nickname, its own or its platoon's, such as Jaegers. Empty when neither has one",
        'sender' => 'You, the leader sending it, such as SGT Vasquez.R',
        'from_unit' => 'Where a trooper who transferred in came from, such as 1/1/A/1-7. Empty for anyone else',
        'sptime' => "The section's weekly practice slot, such as Thursdays 0200Z. Empty when none is set",
        'coc' => "The section's chain of command up to its battalion, one line per billet, each holder linked to their milpac",
        'coc_levels' => 'The same chain of command grouped by level, each under a bold heading: Section Leadership, Platoon Leadership, Company Leadership, Battalion Leadership',
        'patch' => "The section's unit patch as an image, its own or the nearest unit above it that has one. Nothing when none has one",
        'airframe' => "The airframe or vehicle picked for the trooper on the roll call, from the section's approved list, such as F-15E. Empty when none is picked",
        'vehicle' => 'The same as {{airframe}}, for units that crew vehicles, such as M1A2 Abrams. Empty when none is picked',
    ];

    /**
     * The codes whose value is already BBCode the portal built ({@see sectionValues()}): printed as they are, not made
     * inert, since the names and words inside them were made inert when they were built.
     */
    private const BUILT = ['coc', 'coc_levels', 'patch'];

    /** The weekday names `{{sptime}}` prints, 0 Sunday to 6 Saturday, as `SectionPracticeSlot::weekday`. */
    private const WEEKDAYS = ['Sundays', 'Mondays', 'Tuesdays', 'Wednesdays', 'Thursdays', 'Fridays', 'Saturdays'];

    /** The text a section starts from for a new trooper while nobody has written their own. */
    public const STARTER = "Hello {{display_name}},\n\nWelcome to {{unit_name}} ({{unit}})! This is your ICS from your section staff.\n\n"
        ."[Write what every new trooper in your section should know: when section practice is, who to ask, and what to do first.]\n\n"
        .'{{sender}}';

    /** The starting text for a trooper who re-enlisted. */
    public const REENLISTMENT_STARTER = "Welcome back, {{display_name}}!\n\nGood to have you in the Cav again, now with {{unit_name}} ({{unit}}). This is your ICS from your section staff.\n\n"
        ."[Write what a returning trooper should know: what changed since they left, when section practice is, and who to ask.]\n\n"
        .'{{sender}}';

    /** The starting text for a trooper who transferred in. */
    public const TRANSFER_STARTER = "Hello {{display_name}},\n\nWelcome to {{unit_name}} ({{unit}}) from {{from_unit}}! This is your ICS from your new section staff.\n\n"
        ."[Write what a trooper moving in should know: when section practice is, how this section runs, and who to ask.]\n\n"
        .'{{sender}}';

    /** The starting text of an ICS kind. */
    public static function starter(ArtifactType $type): string
    {
        return match ($type) {
            ArtifactType::IcsReenlistment => self::REENLISTMENT_STARTER,
            ArtifactType::IcsTransfer => self::TRANSFER_STARTER,
            default => self::STARTER,
        };
    }

    private const CODE = '/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/';

    /**
     * Why `$body` cannot be saved, or null when it can: empty, too long, or a code that is not one of {@see CODES}.
     */
    public static function problem(string $body): ?string
    {
        if (trim($body) === '') {
            return 'Write the message first.';
        }

        if (mb_strlen($body) > self::MAX_LENGTH) {
            return 'Keep the message under '.number_format(self::MAX_LENGTH).' characters.';
        }

        preg_match_all(self::CODE, $body, $matches);
        $unknown = array_values(array_unique(array_diff($matches[1], array_keys(self::CODES))));

        if ($unknown !== []) {
            return (count($unknown) === 1 ? 'There is no code {{'.$unknown[0].'}}' : 'There are no codes '.implode(', ', array_map(fn ($code) => '{{'.$code.'}}', $unknown)))
                .'. Use one of: '.implode(', ', array_map(fn ($code) => '{{'.$code.'}}', array_keys(self::CODES))).'.';
        }

        return null;
    }

    /**
     * `$body` with every code filled in for `$trooper` joining `$section`, sent by `$sender` (their display name). A code
     * it does not know is left as written.
     *
     * @param  ?Unit  $platoon  the section's parent, for the nickname when the section has none of its own.
     * @param  ?string  $fromUnit  where a trooper who transferred in came from, for `{{from_unit}}`.
     * @param  array{sptime?: string, coc?: string, coc_levels?: string, patch?: string}  $sectionValues  the section's own
     *                                                                                                    codes, the same for every trooper: {@see sectionValues()}.
     * @param  ?string  $airframe  the airframe or vehicle picked for the trooper ({@see SectionAirframes}), for `{{airframe}}`.
     */
    public static function render(string $body, Trooper $trooper, Unit $section, ?Unit $platoon, string $sender, ?string $fromUnit = null, array $sectionValues = [], ?string $airframe = null): string
    {
        $values = [
            'display_name' => $trooper->display_name,
            'name' => filled($trooper->username) ? $trooper->username : "#{$trooper->cav_id}",
            'rank' => (string) $trooper->rank,
            'rank_short' => (string) $trooper->rank_short,
            'unit' => $section->callsign ?? $section->name,
            'unit_name' => $section->name,
            'nickname' => (string) ($section->label ?? $platoon?->label ?? ''),
            'sender' => $sender,
            'from_unit' => (string) $fromUnit,
            'airframe' => (string) $airframe,
            'vehicle' => (string) $airframe,
            'sptime' => '',
            'coc' => '',
            'coc_levels' => '',
            'patch' => '',
            ...array_intersect_key($sectionValues, array_flip(['sptime', 'coc', 'coc_levels', 'patch'])),
        ];

        return preg_replace_callback(self::CODE, function (array $match) use ($values) {
            if (! array_key_exists($match[1], $values)) {
                return $match[0];
            }

            return in_array($match[1], self::BUILT, true) ? $values[$match[1]] : self::inert($values[$match[1]]);
        }, $body);
    }

    /**
     * The codes that depend on the section only, built once for the ICS page: the practice slot, the chain of command
     * as {@see ChainOfCommand::lines()} gives it, and the patch address as {@see SectionPatch::url()} gives it.
     *
     * @param  ?array{0: int, 1: int}  $slot  the slot as `[weekday, startMinute]`, or null when none is set.
     * @param  list<array{role: string, holders: list<array{rank: string, name: string, url: string}>, acting: bool, level?: string}>  $chain
     * @return array{sptime: string, coc: string, coc_levels: string, patch: string}
     */
    public static function sectionValues(?array $slot, array $chain, ?string $patchUrl): array
    {
        return [
            'sptime' => self::practiceTime($slot),
            'coc' => self::chainText($chain),
            'coc_levels' => self::chainLevelsText($chain),
            'patch' => $patchUrl !== null && preg_match(self::OWN_IMAGE, $patchUrl) === 1 ? "[img]{$patchUrl}[/img]" : '',
        ];
    }

    /** `{{sptime}}`: "Thursdays 0200Z", or empty when the section has no slot. */
    public static function practiceTime(?array $slot): string
    {
        if ($slot === null || ! isset(self::WEEKDAYS[$slot[0]])) {
            return '';
        }

        return self::WEEKDAYS[$slot[0]].' '.sprintf('%02d%02dZ', intdiv($slot[1], 60) % 24, $slot[1] % 60);
    }

    /**
     * `{{coc}}` as the roll call prints it (`bbcode.js` `chainText()`): one line per billet, `Role: [url=milpac]Rank
     * Name[/url]`, `Role: Vacant` when nobody holds it, an acting lead followed by "(acting)".
     *
     * @param  list<array{role: string, holders: list<array{rank: string, name: string, url: string}>, acting: bool}>  $chain
     */
    public static function chainText(array $chain): string
    {
        return implode("\n", array_map(function (array $line) {
            $names = array_map(function (array $holder) {
                $who = self::inert(trim(($holder['rank'] ?? '').' '.($holder['name'] ?? '')));

                return preg_match(self::LINK, (string) ($holder['url'] ?? '')) === 1 ? "[url={$holder['url']}]{$who}[/url]" : $who;
            }, $line['holders'] ?? []);

            return self::inert($line['role']).': '.($names === [] ? 'Vacant' : implode(', ', $names))
                .(($line['acting'] ?? false) && $names !== [] ? ' (acting)' : '');
        }, $chain));
    }

    /** The heading `{{coc_levels}}` puts above each level's billets, as `bbcode.js` `LEVEL_HEADINGS`. */
    private const LEVEL_HEADINGS = ['section' => 'Section Leadership', 'platoon' => 'Platoon Leadership', 'company' => 'Company Leadership', 'battalion' => 'Battalion Leadership'];

    /**
     * `{{coc_levels}}` as the roll call prints it (`bbcode.js` `chainLevelsText()`): the lines of {@see chainText()}
     * grouped by level, each level under `[b]Section Leadership:[/b]` and so on. A line with no level stays under the
     * heading before it.
     *
     * @param  list<array{role: string, holders: list<array{rank: string, name: string, url: string}>, acting: bool, level?: string}>  $chain
     */
    public static function chainLevelsText(array $chain): string
    {
        $out = [];
        $level = null;

        foreach ($chain as $line) {
            $own = $line['level'] ?? null;

            if ($own !== null && $own !== $level && isset(self::LEVEL_HEADINGS[$own])) {
                $out[] = '[b]'.self::LEVEL_HEADINGS[$own].':[/b]';
                $level = $own;
            }

            $out[] = self::chainText([$line]);
        }

        return implode("\n", $out);
    }

    /** A milpac link the message may carry, as `bbcode.js` `LINK`. */
    private const LINK = '/^https:\/\/[^\s\[\]"]+$/';

    /** The patch address, the portal's own route, as `bbcode.js` `OWN_IMAGE`. */
    private const OWN_IMAGE = '/^https?:\/\/[^\s\[\]"]+$/';

    /** The forum conversation's title: "ICS: 2/1/A/1-7". */
    public static function title(Unit $section): string
    {
        return 'ICS: '.($section->callsign ?? $section->name);
    }

    /** As `bbcode.js` `inert()`: a value can neither open nor close a tag, nor an [XTABLE] cell. */
    private static function inert(string $value): string
    {
        return str_replace(['[', ']', '{'], ["[\u{200B}", "\u{FF3D}", "{\u{200B}"], $value);
    }
}
