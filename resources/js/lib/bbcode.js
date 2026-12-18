// The rollcall BBCode renderer (Story 3.10, AD-17, AD-20). It turns a company's active template and the week's marks into the
// BBCode a leader copies into the forum thread. It runs in the browser so the preview follows every toggle without a
// round trip, and it makes no outbound call of its own: the portal never posts to the forum.
//
// The template language is deliberately small and cannot run code. It is the same as Mustache's core, nothing more:
//   {{name}} and {{name|upper}} (or |lower)   print a value
//   {{#name}} ... {{/name}}                    repeat for each trooper (`troopers`), event (`events`), class
//                                              (`classes`) or both (`events_and_classes`), or show when a flag or
//                                              value is set
//   {{^name}} ... {{/name}}                    show when it is not set (use {{^troopers}} for an empty section)
// A value is set when it is not empty and not a count of zero, so {{^attended}} can say that nobody attended.
// Every name is from the fixed lists below, so a typo is refused when an Admin saves the template (the server checks
// the same grammar, `Rollcall\TemplateSyntax`, against the shared cases in tests/Fixtures/bbcode-templates.json).
//
// A value that contains "[" would be read by the forum as a tag, so it is written with a zero-width space after it. A
// username or billet can therefore never open or close BBCode.

import { insigniaWidth } from './rankInsignia';

/** Names printable anywhere in a template. */
export const TOP_STRINGS = ['unit', 'unit_name', 'nickname', 'week', 'week_start', 'week_end', 'training_date', 'training_topic', 'coc', 'coc_levels', 'events', 'classes', 'events_and_classes', 'count', 'signed', 'attended', 'sp_attendance', 'patch', 'airframe_label', 'columns'];
/** Yes-or-no names about the whole post, usable only as sections, anywhere in a template. */
export const TOP_FLAGS = ['fireteams_shown', 'flights_shown', 'airframes_shown'];
/**
 * The lists a template may repeat over: the troopers, the week's calendar events (#751), and apart from them the week's
 * classes (14DEC26). `events` and `classes` are also values, which print each one on its own line.
 */
export const LISTS = ['troopers', 'events', 'classes', 'events_and_classes'];
/** Names printable inside {{#troopers}}. */
export const ROW_STRINGS = ['n', 'role', 'rank', 'rank_short', 'rank_icon', 'rank_icon_width', 'rank_insignia', 'qualification', 'qualification_name', 'airframe', 'vehicle', 'flight', 'flight_number', 'group', 'group_bar', 'wings_callsign', 'name', 'name_link', 'display_name', 'milpac_url', 'rc', 'sp', 'rc_image', 'sp_image'];
/**
 * Yes-or-no names, usable only as sections, inside {{#troopers}}. `sp_attached` is never set since Attached merged into
 * Make-up complete; it stays so a template saved before still renders.
 */
export const ROW_FLAGS = ['sp_present', 'sp_missed', 'sp_excused', 'sp_makeup', 'sp_attached', 'sp_loa', 'sp_unmarked', 'rc_yes', 'rc_no', 'rc_makeup_requested', 'rc_excused', 'rc_loa', 'rc_unsigned', 'is_sl', 'is_asl', 'is_ftl', 'is_flight_lead', 'flight_start', 'group_start'];
/** Names printable inside {{#events}} and {{#classes}}. */
export const EVENT_STRINGS = ['event_name', 'event_start', 'event_url'];
export const FILTERS = ['upper', 'lower'];

// The names that may be used only inside each list, by the list.
const IN_LIST = { troopers: [...ROW_STRINGS, ...ROW_FLAGS], events: EVENT_STRINGS, classes: EVENT_STRINGS, events_and_classes: EVENT_STRINGS };
// What each list repeats for, in the message that says it cannot be printed.
const EACH = { troopers: 'trooper', events: 'event', classes: 'class', events_and_classes: 'event or class' };
// The word between the two dates of {{week}}. A filter changes the dates, never this word: {{week|upper}} prints
// 16MAY26 to 22MAY26, the house style for a week.
export const WEEK_JOIN = ' to ';

// What each name means, and an example: what a value prints, or how a section or filter is written. For the legend on
// Settings > Templates, which is built from the lists above; a test checks every listed name has an entry here and no
// entry is left over, so the legend cannot drift from what the parser accepts.
const MEANINGS = {
    unit: ["The section's callsign", '1/E/2-7'],
    unit_name: ["The section's name", '1st Section'],
    nickname: ["The section's nickname, as an Admin set it on Org structure: its own, else its platoon's. Empty when neither has one, so wrap it in {{#nickname}}...{{/nickname}} to leave out the words around it", 'Jaegers'],
    week: ['The Cav week, Saturday to Friday', `16May26${WEEK_JOIN}22May26`],
    week_start: ['The Saturday the week starts', '16May26'],
    week_end: ['The Friday the week ends', '22May26'],
    training_date: ["When this week's practice starts: the section's slot, or this week's own time when it was moved. Empty when there is no practice this week", 'Wed 20May26 2300Z'],
    training_topic: ["This week's training topic: the platoon's, or the section's own. The weekly report shows the same one. Empty until one is set", 'Land navigation: map and compass'],
    events: [
        "The week's events on the 7Cav calendar for the section's game, one per line: the start in Zulu, then the name linked to the event on the calendar. Operations, FTXs and other events; classes are left to {{classes}}. Empty when there are none or the calendar could not be read. As a list, {{#events}}...{{/events}} repeats what is inside once for each event and {{^events}}...{{/events}} shows when there are none",
        '[LIST]{{#events}}[*]{{event_start}}: {{event_name}}{{/events}}[/LIST]',
    ],
    classes: [
        "The week's classes on the 7Cav calendar for the section's game, those filed in the game's Classes calendar, printed like {{events}}: one per line, the start in Zulu, then the name linked to the class on the calendar. Empty when there are none or the calendar could not be read. As a list, {{#classes}}...{{/classes}} repeats what is inside once for each class, with the same {{event_name}}, {{event_start}} and {{event_url}}, and {{^classes}}...{{/classes}} shows when there are none",
        '[LIST]{{#classes}}[*]{{event_start}}: {{event_name}}{{/classes}}[/LIST]',
    ],
    events_and_classes: [
        "The week's events and classes together in one list, in the order they start, printed like {{events}}. Use it instead of {{events}} and {{classes}} for a post that does not keep classes apart. As a list, {{#events_and_classes}}...{{/events_and_classes}} repeats what is inside once for each, with the same {{event_name}}, {{event_start}} and {{event_url}}, and {{^events_and_classes}}...{{/events_and_classes}} shows when there are none",
        '[LIST]{{#events_and_classes}}[*]{{event_start}}: {{event_name}}{{/events_and_classes}}[/LIST]',
    ],
    event_name: ["The event's name, as the 7Cav calendar has it", 'SQUAD | Squad Saturday @1900Z'],
    event_start: ['When the event starts, in Zulu, with its weekday', '16MAY26 1900Z (SAT)'],
    event_url: ["The event's page on the 7Cav calendar, for a link of your own: [url={{event_url}}]{{event_name}}[/url]", 'https://7cav.us/events/1064/'],
    coc: ["The section's chain of command up to its battalion, one line per billet from the Assistant Section Leader up to the Battalion Commanding Officer. Each holder links to their milpac; an empty billet reads Vacant, an acting lead ends in (acting)", 'Section Leader: [url=…]Sergeant Jay.JH[/url]'],
    coc_levels: [
        'The same chain of command as {{coc}}, grouped by level: each level under a bold heading of its own (Section Leadership, Platoon Leadership, Company Leadership, Battalion Leadership), with its billets below it',
        '[b]Section Leadership:[/b]\nSection Leader: [url=…]Sergeant Jay.JH[/url]',
    ],
    count: ['How many troopers are in the section', '8'],
    signed: ['How many signed the roll call as will attend', '6'],
    attended: ['How many attended practice or completed a make-up', '5'],
    sp_attendance: [
        "Everyone who attended this roll call's section practice, one per line as short rank and name, senior rank first: the section's troopers marked as attended and the guests listed at the practice (troopers from other sections and staff). A make-up done somewhere else is not attendance at this practice, so it is left out. Empty when nobody attended, so wrap it in {{#sp_attendance}}...{{/sp_attendance}} to leave out a heading above it",
        'SGT Jay.JH\nCPL Adams.P',
    ],
    airframe_label: ["The word the section's approved list uses, Airframe or Vehicle, for a column heading. Empty when the section has no list", 'Airframe'],
    patch: ["The section's unit patch as an image 200 pixels high: its own, or the nearest unit above it that has one. Nothing when no unit up the chain has a patch. A unit's patch is set on its roster's Admin tab", '[img]https://portal.example/patches/12.png[/img]'],
    troopers: ['Repeats what is inside once for each trooper. {{^troopers}}...{{/troopers}} shows when the section is empty', '{{#troopers}}{{n}}. {{display_name}}{{/troopers}}'],
    n: ["The trooper's row number, from 1. The list runs SL, ASL, fireteam leaders when the section shows them, then everyone else, each by rank. In a section that shows its flights, the trooper's seat instead, such as 1-2 (- for a trooper without one)", '1'],
    role: ["The trooper's role: Section Leader, Assistant Section Leader, or the fireteam they lead (FTL Alpha) when the section shows fireteam leaders. In a section that flies, Flight Lead for seat 1 of a flight while flights are shown. Empty for everyone else", 'Section Leader (FTL Alpha)'],
    rank: ['The full rank', 'Sergeant'],
    rank_short: ['The short rank', 'SGT'],
    rank_icon: ['The rank insignia image from Cav, for an [IMG] tag. Empty when Cav has none, so wrap it in {{#rank_icon}}...{{/rank_icon}}', '{{#rank_icon}}[img]{{rank_icon}}[/img]{{/rank_icon}}'],
    rank_icon_width: ['The width to show the rank insignia at, such as 11px, so every rank looks the same size. Empty when Cav has no insignia', '[IMG width="{{rank_icon_width}}" height="auto"]{{rank_icon}}[/IMG]'],
    rank_insignia: ['The rank as its insignia image, sized like {{rank_icon_width}}, for a post that shows insignia instead of rank words. The short rank in words when Cav has no insignia for it', '[img width="11px" height="auto"]https://7cav.us/data/roster_ranks/0/18.jpg[/img]'],
    qualification: [
        "The image of the trooper's skill badge from their milpac, for an [IMG] tag: the highest one their MOS counts, earned in the section's game. Wings for aviation (Master, Senior or Army Aviator, then the Aircrew badges), the Cavalry Spurs for armor and cavalry scouts, the Combat or Expert Field Medical Badge for medics. Empty when they hold none, or Cav has no image for it, so wrap it in {{#qualification}}...{{/qualification}} and use {{^qualification}}-{{/qualification}} for the others. An [IMG] with no width shows it 60px wide; give the tag a width of your own to change that",
        '{{#qualification}}[img width="60px" height="auto"]{{qualification}}[/img]{{/qualification}}{{^qualification}}-{{/qualification}}',
    ],
    qualification_name: ["The name of the trooper's skill badge, as {{qualification}} picks it. Empty when they hold none", 'Army Aviator Badge'],
    airframe: [
        "The airframe or vehicle the trooper's section leaders picked for them on the roll call, from the approved list their platoon or a unit above it keeps on the roster's Admin tab. Empty when none is picked or the section has no list, so a column reads {{#airframe}}{{airframe}}{{/airframe}}{{^airframe}}-{{/airframe}}",
        'F-15E',
    ],
    vehicle: ['The same as {{airframe}}, for units that crew vehicles: the vehicle picked for the trooper from the approved list. Empty when none is picked', 'M1A2 Abrams'],
    flight: [
        "The trooper's flight seat, such as 1-2 (flight 1, seat 2), in a section that groups by flights and shows them. Seat 1 is the flight lead. Empty for a trooper with no seat, so a column reads {{#flight}}{{flight}}{{/flight}}{{^flight}}-{{/flight}}",
        '1-2',
    ],
    flight_number: ['The number of the flight the trooper sits in, such as 2 for seat 2-3, for a break line above each flight. Empty for a trooper with no seat', '2'],
    group: ["The name of the fireteam or flight the trooper is listed in, in the company's alphabet: Alpha for the first fireteam, and for flight 1. Empty for a trooper in none, and while the section hides them", 'Alpha'],
    group_bar: [
        "A bar above each fireteam or flight, as wide as the table it is in: a dark row with the group's name in its own colour (Alpha green, Bravo blue, then orange, red, purple, teal), printed at the first trooper of each group while the section lists them by fireteam or by flight. Put it just before the trooper row, in an [XTABLE] or a [TABLE] (where the forum draws no dark band, only the coloured name)",
        '{{group_bar}}{tr}{td}{{n}}{/td}{/tr}',
    ],
    wings_callsign: [
        "The trooper's aviator callsign in the AO this section is in, as the AO's HQ set it on the trooper's page. Never the story behind it. Empty when they have none, so a column reads {{#wings_callsign}}{{wings_callsign}}{{/wings_callsign}}{{^wings_callsign}}-{{/wings_callsign}}",
        'Viper',
    ],
    name: ['The forum username', 'Jay.JH'],
    name_link: ["The forum username, like {{name}}, linked to the trooper's milpac page on 7cav.us. Just the name when Cav has no milpac page for them", '[url=https://7cav.us/rosters/profile/12345/]Jay.JH[/url]'],
    display_name: ['Short rank and username, as the forum names a member', 'SGT Jay.JH'],
    milpac_url: ["Only the address of the trooper's milpac page on 7cav.us, to build a link of your own, such as one on the rank and name: [url={{milpac_url}}]{{display_name}}[/url]", 'https://7cav.us/rosters/profile/12345/'],
    rc: ['The roll call answer: Yes (will attend), No (will not attend), MU (make-up requested), EX (excused) or LOA (on leave and not signed), empty when unsigned', 'Yes'],
    sp: ['The practice mark: Yes (attended), No (not attended), EX (excused), MU (make-up complete) or LOA, empty when not marked', 'MU'],
    rc_image: ["The address of this trooper's live Signed RC image, for an [IMG] tag in their row: their roll call mark (a green ✓, a red ✗, MU-REQ, EX, LOA or -), drawn from the marks as they are when the forum fetches it (it may reuse an image for about a minute), so the post stays current without being pasted again", '[img]{{rc_image}}[/img]'],
    sp_image: ["The address of this trooper's live Attended SP image, for an [IMG] tag in their row: their practice mark (a green ✓, a red ✗, MU, EX, LOA or -), drawn from the marks as they are when the forum fetches it", '[img]{{sp_image}}[/img]'],
    sp_present: ['Attended section practice', '{{#sp_present}}✓{{/sp_present}}'],
    sp_missed: ['Did not attend section practice', '{{#sp_missed}}✗{{/sp_missed}}'],
    sp_excused: ['Excused from section practice this week, by a leader or automatically in a first week', '{{#sp_excused}}EX{{/sp_excused}}'],
    sp_makeup: ['Make-up complete: made up the practice, at another section or otherwise', '{{#sp_makeup}}MU{{/sp_makeup}}'],
    sp_attached: ['No longer set: Attached is now Make-up complete. Kept so older templates still render', '{{#sp_attached}}ATT{{/sp_attached}}'],
    sp_loa: ['On LOA for the week', '{{#sp_loa}}LOA{{/sp_loa}}'],
    sp_unmarked: ['No practice mark yet', '{{#sp_unmarked}}-{{/sp_unmarked}}'],
    rc_yes: ['Signed the roll call: will attend', '{{#rc_yes}}✓{{/rc_yes}}'],
    rc_no: ['Signed the roll call: will not attend', '{{#rc_no}}✗{{/rc_no}}'],
    rc_makeup_requested: ['Signed the roll call: make-up requested', '{{#rc_makeup_requested}}MU{{/rc_makeup_requested}}'],
    rc_excused: ['Excused from the roll call this week, by a leader or automatically in a first week', '{{#rc_excused}}EX{{/rc_excused}}'],
    rc_loa: ['On LOA for the week and has not signed the roll call', '{{#rc_loa}}LOA{{/rc_loa}}'],
    rc_unsigned: ['Has not signed the roll call, and is not on LOA', '{{#rc_unsigned}}-{{/rc_unsigned}}'],
    is_sl: ['The Section Leader', '{{#is_sl}}(SL) {{/is_sl}}'],
    is_asl: ['The Assistant Section Leader', '{{#is_asl}}(ASL) {{/is_asl}}'],
    is_ftl: ['Leads a fireteam, when the section shows fireteam leaders (the SL or ASL too, where the company allows it)', '{{#is_ftl}}(FTL) {{/is_ftl}}'],
    is_flight_lead: ['Leads their flight: sits in its seat 1 (1-1, 2-1 ...), while the section shows flights', '{{#is_flight_lead}}(Lead) {{/is_flight_lead}}'],
    group_start: ['The first trooper listed in their fireteam or flight, while the section lists them by fireteam or by flight, for a break line of your own above each group', '{{#group_start}}{tr}{td=colspan:{{columns}}}{{group}}{/td}{/tr}{{/group_start}}'],
    flight_start: [
        'The first trooper listed in their flight, so a template can put a break line above each flight. Lists by flight when the section lists flights by flight',
        '{{#flight_start}}{tr}{td=colspan:{{columns}}}Flight {{flight_number}}{/td}{/tr}{{/flight_start}}',
    ],
    fireteams_shown: ['The section shows fireteam leaders and has at least one, or shows its flights and has a trooper in a seat, so a Role column lists the flight leads', '{{#fireteams_shown}}[th]Role[/th]{{/fireteams_shown}}'],
    flights_shown: ['The section groups by flights, shows them, and has at least one trooper in a seat', '{{#flights_shown}}[th]Flight[/th]{{/flights_shown}}'],
    airframes_shown: ["The section has an approved list of airframes or vehicles, its platoon's or a unit's above it, so an airframe column only shows where it means something", '{{#airframes_shown}}[th]{{airframe_label}}[/th]{{/airframes_shown}}'],
    columns: [
        "The number of columns of the table it is written in, counted when the post is made, so a row of one cell can span the whole table and still fit when a column is added or a column only some sections show is left out. In the forum's [XTABLE] write {td=colspan:{{columns}}}; the forum's plain [TABLE] cannot merge cells, so there [td colspan=\"{{columns}}\"] becomes one cell followed by empty ones to the end of the row",
        '{tr}{td=colspan:{{columns}}|center}Alpha flight{/td}{/tr}',
    ],
    upper: ['Prints a value in capitals', '{{week|upper}}'],
    lower: ['Prints a value in lowercase', '{{unit|lower}}'],
};

/** The names the legend describes, so a test can hold them to the lists. */
export const DESCRIBED = Object.keys(MEANINGS);

// A short name for each code, for the chip the template editor's visual mode shows in its place and for the code picker.
// A test holds it to the same lists as the meanings.
const LABELS = {
    unit: 'Callsign',
    unit_name: 'Section name',
    nickname: 'Nickname',
    week: 'Week',
    week_start: 'Week start',
    week_end: 'Week end',
    training_date: 'Practice time',
    training_topic: 'Training topic',
    coc: 'Chain of command',
    coc_levels: 'Chain of command by level',
    events: 'Events',
    classes: 'Classes',
    events_and_classes: 'Events and classes',
    event_name: 'Event name',
    event_start: 'Event start',
    event_url: 'Event link',
    count: 'Trooper count',
    signed: 'Signed count',
    attended: 'Attended count',
    sp_attendance: 'SP attendance',
    rc_image: 'Signed RC image',
    patch: 'Unit patch',
    sp_image: 'Attended SP image',
    fireteams_shown: 'Fireteams shown',
    flights_shown: 'Flights shown',
    airframes_shown: 'Airframes in use',
    airframe_label: 'Airframe or Vehicle',
    columns: 'Table width',
    troopers: 'Each trooper',
    n: 'Row number',
    role: 'Role',
    rank: 'Rank',
    rank_short: 'Short rank',
    rank_icon: 'Rank insignia',
    rank_icon_width: 'Insignia width',
    rank_insignia: 'Rank as insignia',
    qualification: 'Skill badge',
    qualification_name: 'Skill badge name',
    airframe: 'Airframe',
    vehicle: 'Vehicle',
    flight: 'Flight seat',
    flight_number: 'Flight number',
    group: 'Fireteam or flight',
    group_bar: 'Group bar',
    group_start: 'First in group',
    wings_callsign: 'Aviator callsign',
    name: 'Trooper name',
    name_link: 'Name linked to milpac',
    display_name: 'Rank and name',
    milpac_url: 'Milpac address',
    rc: 'Roll call mark',
    sp: 'Practice mark',
    sp_present: 'Attended practice',
    sp_missed: 'Missed practice',
    sp_excused: 'Excused from practice',
    sp_makeup: 'Make-up complete',
    sp_attached: 'Attached (retired)',
    sp_loa: 'On LOA',
    sp_unmarked: 'Practice not marked',
    rc_yes: 'Will attend',
    rc_no: 'Will not attend',
    rc_makeup_requested: 'Make-up requested',
    rc_excused: 'Excused from roll call',
    rc_loa: 'On LOA, not signed',
    rc_unsigned: 'Not signed',
    is_sl: 'Section Leader',
    is_asl: 'Assistant Section Leader',
    is_ftl: 'Fireteam leader',
    is_flight_lead: 'Flight lead',
    flight_start: 'First in a flight',
    upper: 'in capitals',
    lower: 'in lowercase',
};

/** The names that have a short label, so a test can hold them to the lists. */
export const LABELLED = Object.keys(LABELS);

// The ICS message's codes the roll call has not (06DEC26, `lib/icsTemplate.js`), so the editor's chips and picker name
// them too. The ones both share (`display_name`, `unit` ...) keep the roll call's label.
const ICS_LABELS = { sender: 'Sender', from_unit: 'Came from', sptime: 'Practice slot' };

/** The ICS codes with a label of their own. */
export const ICS_LABELLED = Object.keys(ICS_LABELS);

/** The short name of a code, as the visual editor's chip and the code picker show it; the name itself if it has none. */
export function codeLabel(name) {
    if (Object.hasOwn(LABELS, name)) return LABELS[name];

    return Object.hasOwn(ICS_LABELS, name) ? ICS_LABELS[name] : name;
}

/**
 * Every code the template language accepts, grouped as the parser reads them, each with a one-line meaning and an
 * example. Built from the same lists as {@link parse}. `where` says where a group's codes may be used, if anywhere
 * in particular. `open` and `close` are what the editor puts in when the code is clicked: a section's open and close
 * tags go around the selection, and any other code has an empty `close`.
 *
 * @returns {{key: string, title: string, where: string, entries: {name: string, label: string, code: string, open: string, close: string, meaning: string, example: string}[]}[]}
 */
export function templateLegend() {
    const group = (key, title, where, names, codeOf) => ({
        key,
        title,
        where,
        entries: names.map((name) => ({ name, ...codeOf(name), label: codeLabel(name), meaning: MEANINGS[name]?.[0] ?? '', example: MEANINGS[name]?.[1] ?? '' })),
    });
    const single = (code) => ({ code, open: code, close: '' });
    const tag = (name) => single(`{{${name}}}`);
    const block = (name) => ({ code: `{{#${name}}}...{{/${name}}}`, open: `{{#${name}}}`, close: `{{/${name}}}` });

    return [
        group('values', 'Values', 'Anywhere in the template', TOP_STRINGS, tag),
        group('topFlags', 'Yes/no flags for the post', 'Anywhere in the template', TOP_FLAGS, block),
        group('lists', 'Lists', '', LISTS, block),
        group('rowValues', 'Trooper values', 'Inside {{#troopers}}', ROW_STRINGS, tag),
        group('rowFlags', 'Yes/no flags for a trooper', 'Inside {{#troopers}}', ROW_FLAGS, block),
        group('eventValues', 'Event values', 'Inside {{#events}}, {{#classes}} or {{#events_and_classes}}', EVENT_STRINGS, tag),
        group('filters', 'Filters', 'After a value', FILTERS, (name) => single(`{{value|${name}}}`)),
    ];
}

// The sample section's chain of command. Its milpac links only show where a link goes; a real section's are the server's.
const sampleHolder = (rank, name, id) => [{ rank, name, url: `https://example.com/milpac/${id}` }];
export const SAMPLE_CHAIN = [
    { role: 'Assistant Section Leader', holders: [], acting: false, level: 'section' },
    { role: 'Section Leader', holders: sampleHolder('Sergeant', 'Jay.JH', 1), acting: false, level: 'section' },
    { role: 'Platoon Sergeant', holders: sampleHolder('Staff Sergeant', 'Randolph.R', 2), acting: false, level: 'platoon' },
    { role: 'Platoon Leader', holders: sampleHolder('First Lieutenant', 'Laui.M', 3), acting: true, level: 'platoon' },
    { role: 'Company First Sergeant', holders: sampleHolder('First Sergeant', 'Stover.C', 4), acting: false, level: 'company' },
    { role: 'Company Executive Officer', holders: [], acting: false, level: 'company' },
    { role: 'Company Commanding Officer', holders: sampleHolder('Captain', 'Adams.P', 5), acting: false, level: 'company' },
    { role: 'Battalion Sergeant Major', holders: sampleHolder('Sergeant Major', 'Preacher.A', 6), acting: false, level: 'battalion' },
    { role: 'Battalion Executive Officer', holders: sampleHolder('Major', 'Korfias.F', 7), acting: false, level: 'battalion' },
    { role: 'Battalion Commanding Officer', holders: sampleHolder('Lieutenant Colonel', 'Dallas.E', 8), acting: false, level: 'battalion' },
];

// The sample week's calendar events.
const SAMPLE_EVENTS = [
    { event_name: 'SQUAD | Squad Saturday @1900Z', event_start: '16MAY26 1900Z (SAT)', event_url: 'https://7cav.us/events/1064/' },
    { event_name: 'SQUAD | Operation Paper Trail', event_start: '17MAY26 2000Z (SUN)', event_url: 'https://7cav.us/events/4075/' },
];

// The sample week's classes.
const SAMPLE_CLASSES = [{ event_name: 'VCTS | Basic Leadership Course [BLC]', event_start: '20MAY26 0200Z (WED)', event_url: 'https://7cav.us/events/4120/' }];

// The forum's own rank insignia, for the sample section's rows.
const SAMPLE_ICON = (file) => `https://7cav.us/data/roster_ranks/0/${file}`;

// The sample section's flight seats by row, so a template that prints `{{flight}}` shows something in the preview.
const SAMPLE_FLIGHTS = ['1-1', '1-2', '1-3', '2-1', '2-2', ''];
// Their groups' names, flight 1 first.
const SAMPLE_GROUPS = ['Alpha', 'Bravo'];

// A stand-in skill badge for the sample's rows: a real trooper's is the image on their milpac.
const SAMPLE_BADGE = 'https://example.com/awards/army-aviator-badge.png';

/**
 * A made-up section to fill a template with, for the preview on Settings > Templates. The section and the first trooper
 * are the legend's own examples; the other rows show the other marks, and one has no rank insignia. The totals are
 * counted from the rows, as {@link rollcallContext} counts them.
 */
export function sampleContext() {
    const example = (name) => MEANINGS[name][1];
    const row = (n, role, rank, rankShort, icon, name, rc, sp, badge = null, airframe = '', callsign = '', flight = SAMPLE_FLIGHTS[n - 1] ?? '') => ({
        n: String(n),
        role,
        is_sl: role.startsWith('Section Leader'),
        is_asl: role.startsWith('Assistant Section Leader'),
        is_ftl: role.includes('FTL'),
        flight,
        flight_number: flight.split('-')[0] ?? '',
        is_flight_lead: flight.endsWith('-1'),
        // The sample lists its seats by flight, so each flight starts where its number changes.
        flight_start: flight !== '' && (n === 1 || !SAMPLE_FLIGHTS[n - 2]?.startsWith(`${flight.split('-')[0]}-`)),
        group: flight === '' ? '' : SAMPLE_GROUPS[Number(flight.split('-')[0]) - 1],
        group_start: flight !== '' && (n === 1 || !SAMPLE_FLIGHTS[n - 2]?.startsWith(`${flight.split('-')[0]}-`)),
        group_bar: flight !== '' && (n === 1 || !SAMPLE_FLIGHTS[n - 2]?.startsWith(`${flight.split('-')[0]}-`)) ? groupBar({ name: SAMPLE_GROUPS[Number(flight.split('-')[0]) - 1], index: Number(flight.split('-')[0]) - 1 }) : '',
        rank,
        rank_short: rankShort,
        rank_icon: icon ? SAMPLE_ICON(icon) : '',
        rank_icon_width: icon ? `${insigniaWidth(SAMPLE_ICON(icon))}px` : '',
        rank_insignia: rankShort,
        qualification: badge ? SAMPLE_BADGE : '',
        qualification_name: badge ?? '',
        airframe,
        vehicle: airframe,
        wings_callsign: callsign,
        name,
        name_link: name,
        display_name: `${rankShort} ${name}`,
        milpac_url: `https://7cav.us/rosters/profile/${12345 + n}/`,
        rc: { yes: 'Yes', no: 'No', makeup: 'MU', excused: 'EX', loa: 'LOA' }[rc] ?? '',
        sp: { present: 'Yes', missed: 'No', excused: 'EX', makeup: 'MU', loa: 'LOA' }[sp] ?? '',
        sp_present: sp === 'present',
        sp_missed: sp === 'missed',
        sp_excused: sp === 'excused',
        sp_makeup: sp === 'makeup',
        sp_attached: false,
        sp_loa: sp === 'loa',
        sp_unmarked: sp === null,
        rc_yes: rc === 'yes',
        rc_no: rc === 'no',
        rc_makeup_requested: rc === 'makeup',
        rc_excused: rc === 'excused',
        rc_loa: rc === 'loa',
        rc_unsigned: rc === null,
        // The live result images are drawn for a real section; the sample only shows where each address would go.
        rc_image: `https://example.com/rollcall-images/sample/rc/${n}.png`,
        sp_image: `https://example.com/rollcall-images/sample/sp/${n}.png`,
    });
    const troopers = [
        row(1, example('role'), example('rank'), example('rank_short'), '18.jpg?1741376797', example('name'), 'yes', 'makeup', null, example('airframe'), example('wings_callsign')),
        row(2, 'FTL Bravo', 'Corporal', 'CPL', '19.jpg?1741376805', 'Adams.P', 'yes', 'present', example('qualification_name'), example('airframe'), 'Gator'),
        row(3, '', 'Specialist', 'SPC', '20.jpg?1741376814', 'Reyes.M', 'no', 'loa', null, 'F-16C'),
        row(4, '', 'Private First Class', 'PFC', '21.jpg?1741376823', 'Novak.T', 'makeup', 'missed'),
        row(5, '', 'Private', 'PVT', '22.jpg?1741376831', 'Okafor.B', null, null),
        row(6, '', 'Private', 'PVT', '22.jpg?1741376831', 'Ibarra.L', 'excused', 'excused'),
    ];

    return {
        unit: example('unit'),
        unit_name: example('unit_name'),
        nickname: example('nickname'),
        week: example('week'),
        week_start: example('week_start'),
        week_end: example('week_end'),
        training_date: example('training_date'),
        training_topic: example('training_topic'),
        coc: SAMPLE_CHAIN,
        coc_levels: SAMPLE_CHAIN,
        events: SAMPLE_EVENTS,
        classes: SAMPLE_CLASSES,
        events_and_classes: [...SAMPLE_EVENTS, ...SAMPLE_CLASSES],
        count: String(troopers.length),
        signed: String(troopers.filter((trooper) => trooper.rc_yes).length),
        attended: String(troopers.filter((trooper) => trooper.sp_present || trooper.sp_makeup).length),
        // The sample's one trooper marked as attended, with a guest from another section above them by rank.
        sp_attendance: [
            { rank: 'SGT', name: 'Hale.S' },
            { rank: 'CPL', name: 'Adams.P' },
        ],
        // A real section's patch is the portal's; the sample shows a stand-in, so the preview shows where it goes.
        patch: 'https://example.com/patches/sample.png',
        fireteams_shown: troopers.some((trooper) => trooper.is_ftl),
        flights_shown: troopers.some((trooper) => trooper.flight !== ''),
        airframes_shown: true,
        airframe_label: example('airframe_label'),
        // Counted from the table it sits in when the post is written out, so the context holds nothing for it.
        columns: '',
        troopers,
    };
}

// One run of whitespace in each place, so a long run of spaces inside "{{ ... }}" cannot make the match slow.
export const CODE_TAG = /\{\{\s*(?:([#^/])\s*)?([a-z_]+)\s*(?:\|\s*([a-z]+)\s*)?\}\}/g;

/**
 * Parse a template into a tree, or say what is wrong with it. The message is word for word the server's
 * (`TemplateSyntax::check`, held to it by the shared cases); `at` and `length` say where in the source the problem is,
 * so the editor can point at it: the code at fault, the stray "{{", or the opening of a section never closed.
 *
 * @returns {{ok: true, tree: object[]} | {ok: false, error: string, at: number, length: number}}
 */
export function parse(source) {
    const root = [];
    const stack = [{ name: null, children: root }];
    let last = 0;
    let here = { at: 0, length: 0 };

    const fail = (error, where = here) => ({ ok: false, error, ...where });
    const text = (to) => {
        const chunk = source.slice(last, to);
        if (chunk.includes('{{')) return fail('A "{{" with no matching "}}", or a tag that is not recognised.', { at: last + chunk.indexOf('{{'), length: 2 });
        if (chunk !== '') stack.at(-1).children.push({ type: 'text', value: chunk });

        return null;
    };

    for (const match of source.matchAll(CODE_TAG)) {
        const [whole, name, filter] = [match[0], match[2], match[3]];
        const mark = match[1] ?? '';
        const bad = text(match.index);
        if (bad) return bad;
        last = match.index + whole.length;
        here = { at: match.index, length: whole.length };

        // The list the tag sits inside, if any: its own names may be used there. Lists do not nest.
        const list = stack.find((frame) => LISTS.includes(frame.name))?.name ?? null;
        const inList = (names) => list !== null && names.includes(name) && IN_LIST[list].includes(name);

        if (mark === '/') {
            if (stack.length === 1) return fail(`"{{/${name}}}" closes a section that is not open.`);
            if (stack.at(-1).name !== name) return fail(`"{{/${name}}}" does not match the open section "{{${stack.at(-1).inverted ? '^' : '#'}${stack.at(-1).name}}}".`);
            stack.pop();
            continue;
        }

        if (filter !== undefined && mark !== '') return fail(`A section "{{${mark}${name}}}" takes no filter.`);

        if (mark === '#' || mark === '^') {
            const known = LISTS.includes(name) || TOP_STRINGS.includes(name) || TOP_FLAGS.includes(name) || inList([...ROW_STRINGS, ...ROW_FLAGS, ...EVENT_STRINGS]);
            if (!known) return fail(unknownName(name, list));
            if (LISTS.includes(name) && list === name) return fail(`"{{#${name}}}" cannot be nested inside itself.`);
            if (LISTS.includes(name) && list !== null) return fail(`"{{#${name}}}" cannot go inside "{{#${list}}}".`);

            const node = { type: 'section', name, inverted: mark === '^', children: [] };
            stack.at(-1).children.push(node);
            stack.push({ name, inverted: node.inverted, children: node.children, where: here });
            continue;
        }

        if (LISTS.includes(name) && !TOP_STRINGS.includes(name)) return fail(`"${name}" cannot be printed; use {{#${name}}}...{{/${name}}} to repeat for each ${EACH[name]}.`);
        if (ROW_FLAGS.includes(name) || TOP_FLAGS.includes(name)) return fail(`"${name}" is a yes-or-no value, so use {{#${name}}}...{{/${name}}} rather than printing it.`);
        if (!(TOP_STRINGS.includes(name) || inList([...ROW_STRINGS, ...EVENT_STRINGS]))) return fail(unknownName(name, list));
        if (filter !== undefined && !FILTERS.includes(filter)) return fail(`Unknown filter "${filter}"; use ${FILTERS.join(' or ')}.`);

        stack.at(-1).children.push({ type: 'value', name, filter });
    }

    const tail = text(source.length);
    if (tail) return tail;
    if (stack.length > 1) return fail(`The section "{{#${stack.at(-1).name}}}" is never closed.`, stack.at(-1).where);

    return { ok: true, tree: root };
}

// A name of a list's own used outside that list is named as such; anything else is unknown.
function unknownName(name, list) {
    const owner = Object.keys(IN_LIST).find((key) => IN_LIST[key].includes(name));
    if (owner !== undefined && owner !== list) return `"${name}" can only be used inside {{#${owner}}}.`;

    return `Unknown name "${name}".`;
}

/**
 * A value as the forum will show it: a "[" gets a zero-width space after it so it cannot open a tag, and a "]" is
 * written as a fullwidth "\uFF3D" so a value inside a tag option (`[URL={{name}}]`) cannot end the option early. A "{"
 * gets a zero-width space too, so a value inside an [XTABLE] cell cannot open or close a row or cell ({/td}).
 */
// The private-use characters the renderer marks {{group_bar}} and the preview's [XTABLE] cells with: no value may carry
// one. (\uE000 and \uE001 are the preview's no-nickname note, which is a value.)
const MARKS = /[\uE002-\uE01F]/g;

export function inert(value) {
    return String(value).replace(MARKS, '').replaceAll('[', '[\u200B').replaceAll(']', '\uFF3D').replaceAll('{', '{\u200B');
}

// The counts reach a template as text ("0"), so a zero count is not set either. A list (the chain of command) is set
// when it has a line.
function truthy(value) {
    return (Array.isArray(value) && value.length > 0) || value === true || (typeof value === 'string' && value !== '' && value !== '0') || (typeof value === 'number' && value !== 0);
}

function cased(text, filter) {
    if (filter === 'upper') return text.toUpperCase();
    if (filter === 'lower') return text.toLowerCase();

    return text;
}

function print(value, filter) {
    if (Array.isArray(value)) return chainText(value, filter);

    return cased(inert(value ?? ''), filter);
}

/**
 * The week's events as `{{events}}` prints them, and its classes as `{{classes}}` does: one line each, the start in Zulu, a colon, then the name linked to the
 * event's page on the calendar (`21NOV26 1900Z (SAT): [url=https://7cav.us/events/1064/]SQUAD | Squad Saturday[/url]`).
 * The words are inert like every other value and take the filter; the address is the server's and is left as it is, and
 * an event without a usable one prints its name unlinked. Nothing for a week with none.
 */
export function eventsText(events, filter) {
    return (events ?? [])
        .map(({ event_name = '', event_start = '', event_url = '' }) => {
            const name = cased(inert(event_name), filter);
            const linked = event_name && LINK.test(event_url) ? `[url=${event_url}]${name}[/url]` : name;

            return [cased(inert(event_start), filter), linked].filter(Boolean).join(': ');
        })
        .join('\n');
}

/**
 * `{{name_link}}`: the username as `{{name}}` prints it, linked to the trooper's milpac page (`[url=...]Jay.JH[/url]`).
 * The name is inert and takes the filter; the address is the server's and is left as it is, and a trooper without a
 * usable one gets their name unlinked.
 */
export function nameLink(name, url, filter) {
    const text = cased(inert(name ?? ''), filter);

    return text && typeof url === 'string' && LINK.test(url) ? `[url=${url}]${text}[/url]` : text;
}

/**
 * `{{rank_insignia}}` (17DEC26): the rank as its insignia, `[img width="11px" height="auto"]address[/img]`, so a post
 * can show insignia instead of rank words without a section of its own. With no usable insignia it prints the short
 * rank, inert and with the filter, as `{{rank_short}}` does. The width is used only when it is a plain pixel size.
 */
export function rankInsignia(icon, width, rankShort, filter) {
    if (typeof icon === 'string' && LINK.test(icon)) {
        const sized = typeof width === 'string' && /^\d+px$/.test(width) ? ` width="${width}" height="auto"` : '';

        return `[img${sized}]${icon}[/img]`;
    }

    return cased(inert(rankShort ?? ''), filter);
}

/**
 * `{{patch}}`: the section's patch as `[img]address[/img]`, or nothing when it has none. The address is the server's
 * (`SectionPatch`), checked to be one the post may carry; a filter does not apply to it.
 */
export function patchImage(url) {
    return typeof url === 'string' && OWN_IMAGE.test(url) ? `[img]${url}[/img]` : '';
}

// The patch address is the portal's own route: https in production, http on a local test server. Nothing in it may end
// the [img] tag or the line.
const OWN_IMAGE = /^https?:\/\/[^\s[\]"]+$/;

/**
 * Stands in for an empty `{{nickname}}` in a preview only (07DEC26): the preview draws it as a red note with a link to
 * where the nickname is set ({@link BbcodePreview}). The post that is copied never carries it: it prints nothing there.
 * A private-use character, so no template or name can type it.
 */
export const NO_NICKNAME = '\uE000\uE001';

/** The context a preview renders with: as the post's, with an empty nickname shown as {@link NO_NICKNAME}. */
export function previewContext(context) {
    return context.nickname ? context : { ...context, nickname: NO_NICKNAME };
}

// A milpac link the post may carry: an https address with nothing in it that could end the [url=...] option or the line.
const LINK = /^https:\/\/[^\s[\]"]+$/;

/**
 * The chain of command as `{{coc}}` prints it (`ChainOfCommand::lines()` on the server): one line per billet,
 * `Role: [url=milpac]Rank Name[/url]`, or `Role: Vacant` when nobody holds it, an acting lead followed by "(acting)".
 * The words are inert like every other value and take the filter; the address is the server's and is left as it is.
 */
export function chainText(lines, filter) {
    const text = (words) => cased(inert(words), filter);

    return lines
        .map(({ role, holders = [], acting = false }) => {
            const names = holders.map(({ rank, name, url }) => {
                const who = text([rank, name].filter(Boolean).join(' '));

                return typeof url === 'string' && LINK.test(url) ? `[url=${url}]${who}[/url]` : who;
            });

            return `${text(role)}: ${names.length === 0 ? text('Vacant') : names.join(', ')}${acting && names.length > 0 ? text(' (acting)') : ''}`;
        })
        .join('\n');
}

/**
 * `{{sp_attendance}}` (18DEC26): everyone who attended the practice, one per line as short rank and name (`SGT Jay.JH`),
 * in the order {@link rollcallContext} gives them (senior rank first). The words are inert like every other value and
 * take the filter. Nothing when nobody attended.
 */
export function attendanceText(people, filter) {
    return (Array.isArray(people) ? people : [])
        .map(({ rank = '', name = '' }) => cased(inert([rank, name].filter(Boolean).join(' ')), filter))
        .filter(Boolean)
        .join('\n');
}

// The heading `{{coc_levels}}` puts above each level's billets, as the server's `IcsMessage::LEVEL_HEADINGS`.
const LEVEL_HEADINGS = { section: 'Section Leadership', platoon: 'Platoon Leadership', company: 'Company Leadership', battalion: 'Battalion Leadership' };

/**
 * The chain of command as `{{coc_levels}}` prints it: the lines of {@link chainText}, grouped by level, each level under
 * a bold heading of its own (`[b]Section Leadership:[/b]`), no underline. A line with no level (`ChainOfCommand::lines()`
 * gives every line one) stays under the heading before it. The heading takes the filter like the words below it.
 */
export function chainLevelsText(lines, filter) {
    const out = [];
    let level = null;

    for (const line of lines ?? []) {
        if (line.level && line.level !== level && Object.hasOwn(LEVEL_HEADINGS, line.level)) {
            out.push(`[b]${cased(`${LEVEL_HEADINGS[line.level]}:`, filter)}[/b]`);
            level = line.level;
        }

        out.push(chainText([line], filter));
    }

    return out.join('\n');
}

/** How wide a skill badge (`{{qualification}}`) shows when its [IMG] tag gives no width: the milpac images are large. */
export const QUALIFICATION_WIDTH = '60px';

// An [img] tag with no options at the end of what is printed so far, as it is written before `{{qualification}}`.
const BARE_IMAGE_OPEN = /\[(img)\]$/i;
const IMAGE_CLOSE = /^\[\/img\]/i;

function renderNodes(nodes, scopes) {
    let out = '';
    const find = (name) => scopes.map((scope) => scope[name]).find((value) => value !== undefined);

    for (const [index, node] of nodes.entries()) {
        if (node.type === 'text') {
            out += node.value;
        } else if (node.type === 'value') {
            const value = find(node.name);
            // `[img]{{qualification}}[/img]` sizes the badge as the forum would not: a width of its own wins.
            const next = nodes[index + 1];
            if (node.name === 'qualification' && next?.type === 'text' && IMAGE_CLOSE.test(next.value)) {
                out = out.replace(BARE_IMAGE_OPEN, `[$1 width="${QUALIFICATION_WIDTH}" height="auto"]`);
            }
            if (node.name === 'events' || node.name === 'classes' || node.name === 'events_and_classes') out += eventsText(value, node.filter);
            else if (node.name === 'coc_levels') out += chainLevelsText(value, node.filter);
            else if (node.name === 'sp_attendance') out += attendanceText(value, node.filter);
            else if (node.name === 'name_link') out += nameLink(value, find('milpac_url'), node.filter);
            else if (node.name === 'rank_insignia') out += rankInsignia(find('rank_icon'), find('rank_icon_width'), value, node.filter);
            else if (node.name === 'patch') out += patchImage(value);
            else if (node.name === 'columns') out += COLUMNS_MARK;
            // Made here, of a name in the company's alphabet: a mark the post is finished from ({@link fillColumns}).
            else if (node.name === 'group_bar') out += typeof value === 'string' && value.startsWith(BAR_OPEN) ? value : '';
            else if (node.name === 'week' && node.filter !== undefined) out += String(value ?? '').split(WEEK_JOIN).map((date) => print(date, node.filter)).join(WEEK_JOIN);
            else out += print(value, node.filter);
        } else if (LISTS.includes(node.name)) {
            const rows = find(node.name) ?? [];
            if (node.inverted) {
                if (rows.length === 0) out += renderNodes(node.children, scopes);
            } else {
                rows.forEach((row) => {
                    out += renderNodes(node.children, [row, ...scopes]);
                });
            }
        } else if (truthy(find(node.name)) !== node.inverted) {
            out += renderNodes(node.children, scopes);
        }
    }

    return out;
}

// A toggle renders again with the same template, so the last parse is kept rather than redone.
let lastParse = { source: null, result: null };

function parseOnce(source) {
    if (lastParse.source !== source) lastParse = { source, result: parse(source) };

    return lastParse.result;
}

/**
 * Render a template with the week's data.
 *
 * @param {string} source the template body
 * @param {object} context `{ unit, unit_name, week, ..., troopers: [row], events: [event], classes: [event] }`, as {@link rollcallContext} builds it
 * @returns {{ok: true, text: string} | {ok: false, error: string}}
 */
export function render(source, context) {
    const parsed = parseOnce(source);
    if (!parsed.ok) return parsed;

    return { ok: true, text: fillColumns(renderNodes(parsed.tree, [context])).replace(EMPTY_IMAGE, '') };
}

// {{columns}} (17DEC26, a DCS lead's flight break rows): what it prints depends on the table around it, which is only
// known once the whole post is written out, so it leaves this mark and {@link fillColumns} puts the number in. The mark
// is a private-use character no forum post or milpac name carries.
const COLUMNS_MARK = '\uE000columns\uE000';
const TABLE_BLOCK = /\[(x?table)(?:[= ][^\]]*)?\]([\s\S]*?)\[\/\1\]/gi;
const PARTS = {
    // The forum's own [TABLE]: [TR], then [TD] or [TH], perhaps with options (`[td colspan="2"]`).
    table: { row: /(\[tr\])/i, cell: /\[(td|th)((?:[= ][^\]\r\n]*)?)\]/gi },
    // The [XTABLE] add-on: {tr}, then {td} or {th}, perhaps with options (`{td=colspan:2|center}`).
    xtable: { row: /(\{tr(?:=[^{}\r\n]*)?\})/i, cell: /\{(td|th)((?:=[^{}\r\n]*)?)\}/gi },
};
const SPAN = /colspan\s*[:=]\s*["']?(\d{1,2})/i;

// How many columns each cell of a row takes: its own colspan, or one; null for a cell that spans the table.
const spans = (row, cell) => [...row.matchAll(cell)].map((match) => (match[2].includes(COLUMNS_MARK) ? null : Number(match[2].match(SPAN)?.[1] ?? 1)));
const widthOf = (cells) => cells.reduce((sum, span) => sum + (span ?? 1), 0);

/**
 * Put the number of columns where {{columns}} was written, table by table: the widest row that does not span the table
 * itself, so a row added under a condition counts only when it is shown. In an [XTABLE] the number goes in as written
 * (`{td=colspan:5}`). The forum's plain [TABLE] cannot merge cells, so a cell written `[td colspan="{{columns}}"]` loses
 * the option and is followed by empty cells to the end of its row. Outside a table it prints nothing.
 *
 * @param {string} text the post, written out
 * @returns {string}
 */
export function fillColumns(text) {
    if (!text.includes(COLUMNS_MARK) && !text.includes(BAR_OPEN)) return text;

    const filled = text.replace(TABLE_BLOCK, (whole, kind, inner) => {
        if (!inner.includes(COLUMNS_MARK) && !inner.includes(BAR_OPEN)) return whole;
        const { row, cell } = PARTS[kind.toLowerCase()];
        const parts = inner.split(row);
        // parts: what comes before the first row, then each row's opening tag and its content in turn.
        const rows = parts.filter((_part, index) => index % 2 === 0 && index > 0).map((part) => spans(part, cell));
        const plain = rows.filter((cells) => cells.length > 0 && !cells.includes(null));
        const columns = Math.max(1, ...(plain.length ? plain : rows).map(widthOf));
        const open = whole.slice(0, whole.length - inner.length - `[/${kind}]`.length);
        const close = whole.slice(whole.length - `[/${kind}]`.length);

        if (kind.toLowerCase() === 'xtable') return open + barRows(inner.replaceAll(COLUMNS_MARK, String(columns)), columns, true) + close;

        const body = parts
            .map((part, index) => {
                if (index % 2 === 1 || index === 0 || !part.includes(COLUMNS_MARK)) return part;
                const spanning = [...part.matchAll(cell)].find((match) => match[2].includes(COLUMNS_MARK));
                if (!spanning) return part;
                const missing = Math.max(0, columns - widthOf(spans(part, cell)));
                const name = spanning[1];
                const after = spanning.index + spanning[0].length;
                const closing = part.slice(after).search(new RegExp(`\\[/${name}\\]`, 'i'));
                const end = closing === -1 ? part.length : after + closing + name.length + 3;
                const padded = part.slice(0, end) + `[${name}][/${name}]`.repeat(missing) + part.slice(end);

                return padded.replace(cell, (tag, cellName, option) => (option.includes(COLUMNS_MARK) ? `[${cellName}${unspanned(option)}]` : tag));
            })
            .join('');

        return open + barRows(body, columns, false) + close;
    });

    return barRows(filled.replaceAll(COLUMNS_MARK, ''), 0, false);
}

// {{group_bar}} (18DEC26, A/ACD's roll call): a mark holding the group's number and name, which becomes a row once the
// table's width is known.
const BAR_OPEN = '\uE010bar:';
const BAR = /\uE010bar:(\d+):([^\uE010]*)\uE010/g;
// The forum's own text colours, one per group in turn: green, blue, orange, red, purple, teal.
const BAR_COLOURS = ['rgb(97, 189, 109)', 'rgb(61, 142, 185)', 'rgb(251, 160, 38)', 'rgb(209, 72, 65)', 'rgb(147, 101, 184)', 'rgb(26, 188, 156)'];
// The dark band of a bar, where the forum can draw one: an [XTABLE] cell's bcolor.
const BAR_BAND = '#2a2a2a';

/**
 * The mark {{group_bar}} prints for a group ({name, index}): {@link fillColumns} makes it a row.
 *
 * @param {{name: string, index: number}} group
 * @returns {string}
 */
export function groupBar(group) {
    return `${BAR_OPEN}${group.index}:${inert(group.name)}\uE010`;
}

// Each bar mark as a row of `columns` cells in an [XTABLE] (one cell spanning them, on the dark band) or a plain [TABLE]
// (the name, then empty cells), or as a bold line outside a table (`columns` 0).
function barRows(text, columns, xtable) {
    return text.replace(BAR, (_mark, index, name) => {
        const label = `[B][COLOR=${BAR_COLOURS[Number(index) % BAR_COLOURS.length]}]${name}[/COLOR][/B]`;
        if (columns === 0) return `${label}\n`;

        return xtable ? `{tr}{td=colspan:${columns}|bcolor:${BAR_BAND}}${label}{/td}{/tr}` : `[tr][td]${label}[/td]${'[td][/td]'.repeat(columns - 1)}[/tr]`;
    });
}

// A plain [TABLE] cell's options without the colspan the forum would not read.
function unspanned(option) {
    return option.replace(new RegExp(`\\s*colspan\\s*=\\s*["']?${COLUMNS_MARK}["']?`, 'gi'), '').replaceAll(COLUMNS_MARK, '');
}

// An image tag left with no address, its options aside (`[img][/img]`, `[IMG width="11px"] [/IMG]`): a code such as
// `{{rc_image}}` that was empty. The forum would show a broken image or the bare tags, so the post carries nothing there.
const EMPTY_IMAGE = /\[img(?:[= ][^\]]*)?\]\s*\[\/img\]/gi;
