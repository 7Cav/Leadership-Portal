import { groupBar, previewContext, render, WEEK_JOIN } from './bbcode';
import { bySeniority, fireteamLetters, fireteamNames, flightRoleLabel, leadsFireteam, leadsFlight, letterName, orderTroopers, roleLabel, seated, seatLabel } from './fireteams';
import { forumDate } from './forumDate';
import { insigniaWidth } from './rankInsignia';
import { displayName, fullName, practiceOf, qualificationOf, rankIconOf, rankOf, signatureOf } from './rollcall';

// The forum post keeps its own date form, `03Oct26` with the month in title case, so a posted roll call reads the same
// as before the portal moved to capital months on screen (#568). Only the post: everything on screen uses `forumDate()`.
function postDate(value) {
    const date = forumDate(value);

    return date.slice(0, 3) + date.slice(3, 5).toLowerCase() + date.slice(5);
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

// When a calendar event starts, as the post writes it: `17NOV26 2300Z (TUE)`, capital months like the week.
function eventStart(value) {
    if (!value) return '';
    const at = new Date(value);
    const clock = `${String(at.getUTCHours()).padStart(2, '0')}${String(at.getUTCMinutes()).padStart(2, '0')}`;

    return `${forumDate(at)} ${clock}Z (${WEEKDAYS[at.getUTCDay()].toUpperCase()})`;
}

/**
 * Everyone who attended the practice, for `{{sp_attendance}}` (18DEC26): the section's troopers whose practice mark is
 * Attended (a make-up done elsewhere is not attendance here) and the guests recorded at it (`RollcallGuests`: troopers
 * from other sections and staff), senior rank first, then by name ({@link bySeniority}). A guest who is also on the
 * section's list is listed once.
 */
function practiceAttendees(troopers, guests) {
    const present = troopers.filter((trooper) => practiceOf(trooper) === 'present').map((trooper) => ({ id: trooper.id, rank: rankOf(trooper), name: displayName(trooper) }));
    const visitors = (Array.isArray(guests) ? guests : [])
        .filter((guest) => Number.isInteger(guest?.trooperId))
        .map((guest) => ({ id: guest.trooperId, rank: guest.rank ?? null, name: guest.name ?? null }));

    return [...present, ...visitors]
        .filter((person, index, all) => all.findIndex((other) => other.id === person.id) === index)
        .sort(bySeniority)
        .map((person) => ({ rank: person.rank ?? '', name: person.name ?? '' }));
}

// The calendar items whose kind (`operation`, `class`, `ftx` or null, `WeekEvents`) `keep` accepts, as a template prints them.
function calendarItems(events, keep) {
    return (events ?? []).filter((event) => keep(event.kind ?? null)).map((event) => ({ event_name: event.name ?? '', event_start: eventStart(event.start), event_url: event.url ?? '' }));
}

// The calendar items in the order they start; an item with no start keeps its place after those with one.
function byStart(events) {
    const at = (event) => (event.start ? new Date(event.start).getTime() : Number.POSITIVE_INFINITY);

    return [...(events ?? [])].sort((a, b) => at(a) - at(b));
}

// When the week's practice starts, as the post writes a moment (`Wed 07Oct26 2300Z`, #703): empty with no practice.
function postDateTime(value) {
    if (!value) return '';
    const at = new Date(value);
    const clock = `${String(at.getUTCHours()).padStart(2, '0')}${String(at.getUTCMinutes()).padStart(2, '0')}`;

    return `${WEEKDAYS[at.getUTCDay()]} ${postDate(at)} ${clock}Z`;
}

// The rollcall forum post (Stories 3.10, 3.11). The post is whatever the section's company has as its active template
// (3.5, resolved by the server on every render, 3.6, AD-17) filled with the week's marks. There is no built-in copy to
// fall back to: a company with no template shows what is missing instead of a post nobody wrote. The portal never
// posts it (AD-20); the leader copies it into the week's rollcall thread.

// One trooper's live result image: the address the server sent for the kind (`ResultImageUrls`, ending in a slash) with
// their id. Empty without an address or an id, which leaves the post no [img] tag (`render()`).
function resultImage(base, id) {
    return typeof base === 'string' && base.endsWith('/') && Number.isInteger(id) ? `${base}${id}.png` : '';
}

const RC_WORDS = { will_attend: 'Yes', cannot_attend: 'No', makeup_requested: 'MU', excused: 'EX', loa: 'LOA' };
const SP_WORDS = { present: 'Yes', missed: 'No', excused: 'EX', makeup: 'MU', loa: 'LOA' };

// The fireteam or flight a trooper is listed in, as {name, index}, or null: by their seat while flights are shown, by
// the fireteam they lead or are in while fireteams are.
function groupsOf(ordered, fireteams, names, flightsShown) {
    const alphabet = fireteams.alphabet ?? 'nato';
    if (fireteams.flights) {
        return (trooper) => (flightsShown && seated(trooper) ? { name: letterName(trooper.flight - 1, alphabet), index: trooper.flight - 1 } : null);
    }
    if (names.size === 0) return () => null;
    const letters = fireteamLetters(ordered);
    const leaderOf = (trooper) => (leadsFireteam(trooper) && names.has(trooper.id) ? trooper.id : trooper.fireteamLeaderId);

    return (trooper) => {
        const leader = leaderOf(trooper);

        return names.has(leader) ? { name: names.get(leader), index: letters.get(leader) } : null;
    };
}

const startsGroup = (group, before) => Boolean(group) && group.index !== before?.index;

/**
 * The values a template can print, from the section, the week and each trooper's current marks. The troopers are
 * listed SL, ASL, then fireteam leaders when the section shows them, then everyone else, each by rank
 * ({@link orderTroopers}), so `{{n}}` numbers them in that order. Shown fireteams are named by letter
 * ({@link fireteamNames}), and `fireteams_shown` is set only when the section shows FTLs and has at least one. A
 * section that flies prints each trooper's seat instead (`{{flight}}`, "1-2"), while it shows flights; `flight_start`
 * marks the first trooper of each flight, for a break line above it, and `flights_shown` is set when it has a seat taken.
 * Then `{{n}}` is the seat too ("-" for a trooper without one) and `fireteams_shown` is set, so a Role column written for
 * fireteams lists the flight leads: a template need not change for a section that flies.
 *
 * @param {{section: object, week: object, troopers: object[], fireteams?: {show: boolean, order: string, alphabet: string}, resultImages?: {rc: string, sp: string, patch: string}, training?: {date: ?string, topic: ?string}, chainOfCommand?: {role: string, holders: {rank: string, name: string, url: string}[], acting: boolean, level?: string}[], events?: {name: string, start: string}[], airframes?: ?{label: string}, guests?: {trooperId: number, name: ?string, rank: ?string}[]}} input
 *   the props the rollcall page received, with the working marks
 */
export function rollcallContext({ section, week, troopers, fireteams = {}, resultImages = {}, training = {}, chainOfCommand = [], events = [], airframes = null, guests = [] }) {
    const ordered = orderTroopers(troopers, fireteams);
    const names = fireteams.flights ? new Map() : fireteamNames(ordered, fireteams);
    const showFlights = Boolean(fireteams.flights && fireteams.show);
    const seatOf = (trooper) => (showFlights && seated(trooper) ? trooper : null);
    // A section that shows its flights numbers its rows by seat (18DEC26: a template written for fireteams numbers a
    // flying section "1-1, 1-2, 2-1" with no change), and lists its flight leads where it would list its FTLs.
    const flightsShown = showFlights && ordered.some(seated);
    // The group each trooper is listed in (18DEC26, A/ACD's coloured bars): their fireteam while fireteams are shown,
    // their flight while flights are, named in the company's alphabet (flight 1 is Alpha, as A/ACD names them) and
    // numbered from 0 for its colour. Only listed by fireteam or by flight do the groups run together, so only then does
    // a group start: {{#group_start}} and {{group_bar}}.
    const groupOf = groupsOf(ordered, fireteams, names, flightsShown);
    const together = fireteams.order === 'by_fireteam';
    const rows = ordered.map((trooper, index) => {
        const seat = seatOf(trooper);
        const previous = index > 0 ? seatOf(ordered[index - 1]) : null;
        // As they count: leave as LOA, and the automatic Excused of a first week where nobody recorded otherwise.
        const sp = practiceOf(trooper);
        // A trooper on leave who has not signed reads LOA on the roll call too, as on the practice; one who signed anyway
        // keeps their answer.
        const signed = signatureOf(trooper);
        const rc = sp === 'loa' && (!signed || signed === 'unsigned') ? 'loa' : signed;
        const icon = rankIconOf(trooper);
        const badge = qualificationOf(trooper);
        const airframe = typeof trooper.airframe === 'string' ? trooper.airframe : '';

        return {
            n: flightsShown ? (seat ? seatLabel(seat) : '-') : String(index + 1),
            role: fireteams.flights ? flightRoleLabel(trooper, showFlights) : roleLabel(trooper, names),
            is_sl: trooper.role === 'sl',
            is_asl: trooper.role === 'asl',
            is_ftl: names.has(trooper.id),
            // Their flight seat ("1-2") in a section that flies and shows its flights (17DEC26), the flight's number,
            // whether they lead it (seat 1), and whether they are the first listed in their flight.
            flight: seat ? seatLabel(seat) : '',
            flight_number: seat ? String(seat.flight) : '',
            is_flight_lead: Boolean(seat && leadsFlight(seat)),
            flight_start: Boolean(seat && seat.flight !== previous?.flight),
            group: groupOf(trooper)?.name ?? '',
            group_start: together && startsGroup(groupOf(trooper), index > 0 ? groupOf(ordered[index - 1]) : null),
            group_bar: together && startsGroup(groupOf(trooper), index > 0 ? groupOf(ordered[index - 1]) : null) ? groupBar(groupOf(trooper)) : '',
            rank: trooper.rank ?? '',
            rank_short: rankOf(trooper) ?? '',
            rank_icon: icon,
            // The width that gives this insignia the same weight as every other rank's, for [IMG width="..."].
            rank_icon_width: icon ? `${insigniaWidth(icon)}px` : '',
            // The insignia as an image, or the short rank in words when Cav has none (`rankInsignia()`, 17DEC26).
            rank_insignia: rankOf(trooper) ?? '',
            // The highest skill badge their MOS counts, earned in the section's game (`SectionQualifications`).
            qualification: badge.image,
            qualification_name: badge.name,
            // The airframe or vehicle picked for them from the section's approved list (`SectionAirframes`), one value under two names.
            airframe,
            vehicle: airframe,
            // Their aviator callsign in the section's AO (`TrooperCallsigns`); the story behind it never reaches this page.
            wings_callsign: typeof trooper.wingsCallsign === 'string' ? trooper.wingsCallsign : '',
            name: displayName(trooper),
            // The same name, which `{{name_link}}` links to `milpac_url` as it prints (`nameLink()`).
            name_link: displayName(trooper),
            display_name: fullName(trooper),
            // Their milpac page (`Trooper::milpacUrl()`), linked by `{{name_link}}` or used in a link the template makes; empty if it is not an https address.
            milpac_url: typeof trooper.milpacUrl === 'string' && /^https:\/\/[^\s[\]"]+$/.test(trooper.milpacUrl) ? trooper.milpacUrl : '',
            rc: RC_WORDS[rc] ?? '',
            sp: SP_WORDS[sp] ?? '',
            sp_present: sp === 'present',
            sp_missed: sp === 'missed',
            sp_excused: sp === 'excused',
            sp_makeup: sp === 'makeup',
            // Attached merged into Make-up complete (2026-10-30): never set, kept so an older template still renders.
            sp_attached: false,
            sp_loa: sp === 'loa',
            sp_unmarked: sp === null,
            rc_yes: rc === 'will_attend',
            rc_no: rc === 'cannot_attend',
            rc_makeup_requested: rc === 'makeup_requested',
            rc_excused: rc === 'excused',
            rc_loa: rc === 'loa',
            rc_unsigned: !RC_WORDS[rc],
            // This trooper's live Signed RC and Attended SP images (#641), drawn by the server from their marks as they
            // are when the forum fetches them.
            rc_image: resultImage(resultImages.rc, trooper.id),
            sp_image: resultImage(resultImages.sp, trooper.id),
        };
    });

    return {
        unit: section.designation,
        unit_name: section.name,
        // The nickname an Admin set on Org structure: the section's own, else its platoon's (`RollcallRoster::section()`).
        nickname: section.label ?? '',
        week: `${postDate(week.start)}${WEEK_JOIN}${postDate(week.closes)}`,
        week_start: postDate(week.start),
        week_end: postDate(week.closes),
        // This week's practice start and training topic (#703): the topic is the weekly report's training subject.
        training_date: postDateTime(training.date),
        training_topic: training.topic?.trim() ?? '',
        // The section's chain of command up to its battalion (`ChainOfCommand::lines()`), printed by `{{coc}}`.
        coc: chainOfCommand ?? [],
        // The same lines, which `{{coc_levels}}` prints grouped by level under a heading each (17DEC26).
        coc_levels: chainOfCommand ?? [],
        // The week's events on the 7Cav calendar for the section's game (#751, `WeekEvents`), printed by `{{events}}`
        // or laid out one by one in `{{#events}}`: none when the section has no game or the calendar could not be read.
        // Classes (filed in the game's Classes calendar) are printed apart by `{{classes}}` (14DEC26), so a post can list
        // the week's events and its classes under their own headings.
        events: calendarItems(events, (kind) => kind !== 'class'),
        classes: calendarItems(events, (kind) => kind === 'class'),
        // Both together for a post that does not keep classes apart (17DEC26), in the order they start.
        events_and_classes: calendarItems(byStart(events), () => true),
        count: String(rows.length),
        signed: String(rows.filter((row) => row.rc_yes).length),
        attended: String(rows.filter((row) => row.sp_present || row.sp_makeup).length),
        // Everyone at this practice by rank (18DEC26): the section's troopers marked Attended and its guests.
        sp_attendance: practiceAttendees(troopers, guests),
        // The section's patch (#757), its own or the nearest above it, which `{{patch}}` prints as an image.
        patch: resultImages.patch ?? '',
        fireteams_shown: names.size > 0 || flightsShown,
        flights_shown: flightsShown,
        // The section's approved airframes or vehicles (17DEC26): whether it has a list, and the word that list uses.
        airframes_shown: Boolean(airframes),
        airframe_label: airframes?.label ?? '',
        columns: '',
        troopers: rows,
    };
}

/**
 * The forum post for the page's current marks.
 *
 * `ready` carries the BBCode and the version it came from; `none` says why no template applies; `invalid` is a stored
 * template that no longer renders (one saved before its grammar was checked), with the reason.
 *
 * @param {{state: string, name: ?string, source: ?string, version: ?number, body: ?string}|null} template the `template` prop (ResolvedTemplate::toArray)
 * @returns {{state: 'ready', text: string, version: number} | {state: 'none' | 'invalid', message: string}}
 */
export function rollcallPost(template, input) {
    if (template?.state === 'no_owning_company') {
        return { state: 'none', message: 'This section does not sit under a company, so there is no roll call template for it.' };
    }

    if (template?.state !== 'resolved' || typeof template.body !== 'string') {
        return { state: 'none', message: 'This section has no roll call template, not even the regiment default. An Admin can check Settings, Templates.' };
    }

    const context = rollcallContext(input);
    // nosemgrep: javascript.express.security.audit.res-render-injection.res-render-injection -- `render` is our BBCode renderer (./bbcode), not Express's res.render; it loads no file.
    const out = render(template.body, context);
    const fixer = template.source === 'default' ? 'An Admin' : "The company's command";

    // `preview` is the same post for the preview tab only: an empty nickname there is a red note (`BbcodePreview`).
    // `text`, the post that is copied, prints nothing for it.
    return out.ok
        // nosemgrep: javascript.express.security.audit.res-render-injection.res-render-injection -- the same BBCode render as above.
        ? { state: 'ready', text: out.text, preview: render(template.body, previewContext(context)).text ?? out.text, version: template.version }
        : { state: 'invalid', message: `The template ${template.name ?? ''} (version ${template.version}) does not render: ${out.error} ${fixer} can fix it in Settings, Templates.`.replace('  ', ' ') };
}
