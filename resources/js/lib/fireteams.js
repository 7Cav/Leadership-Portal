import { rankOf } from './rollcall';
import { rankIndex } from './roster';

// The order a section is listed in, on the rollcall screen and in its forum post (the owner's order, 2026-10-16): the
// Section Leader first, then the Assistant Section Leader, then fireteam leaders (FTLs) above everyone else, each group
// by rank seniority (roster.js `RANK_ORDER`), then last name. FTLs are unofficial: the section's leaders mark them, and
// choose whether the post shows them at all (`show`, off until they turn it on) and where (`order`): `leaders_first`
// puts every FTL above the rest, `by_fireteam` puts each fireteam's leader directly above its members, with troopers in
// no fireteam last. Where the company allows it, the SL and ASL may lead a fireteam too. The company may enforce these
// choices; the server sends the values that apply.
//
// A trooper's `role` is `sl`, `asl`, `ftl` or null, `leadsFireteam` whether they lead a fireteam (an FTL, or an SL or
// ASL the company lets lead one), `fireteam` the letter of the fireteam they lead (0 = Alpha), and `fireteamLeaderId`
// the leader of the fireteam they are in, all from the server (`App\Rollcall\SectionFireteams`). With FTLs not shown,
// an FTL is listed with everyone else and no fireteam is named.
//
// A section that groups by flights (`flights`, 17DEC26: a DCS section unless told otherwise) has no fireteams. Each
// trooper may hold a seat instead, `flight` and `seat`, written "1-2"; seat 1 leads its flight, and a flight needs no
// lead. With flights shown, `leaders_first` lists the SL, the ASL, the flight leads by flight, then everyone else;
// `by_fireteam` ("by flight") lists the SL and ASL who have no seat, then every seat in order (1-1, 1-2, ... 2-1), then
// everyone with no seat.

export const ROLE_LABELS = { sl: 'SL', asl: 'ASL', ftl: 'FTL' };

const COMMAND_TITLES = { sl: 'Section Leader', asl: 'Assistant Section Leader' };

// Each fireteam keeps the letter it was given (`fireteam`, from the server), so a new fireteam or a promotion renames
// nobody; a leader with no letter takes the free ones in post order. B/ACD (Baker Company, a WW2 unit) uses the WW2
// alphabet; the server says which (`fireteams.alphabet`).
export const ALPHABETS = {
    nato: ['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot', 'Golf', 'Hotel', 'India', 'Juliett', 'Kilo', 'Lima', 'Mike', 'November', 'Oscar', 'Papa', 'Quebec', 'Romeo', 'Sierra', 'Tango', 'Uniform', 'Victor', 'Whiskey', 'X-ray', 'Yankee', 'Zulu'],
    ww2: ['Able', 'Baker', 'Charlie', 'Dog', 'Easy', 'Fox', 'George', 'How', 'Item', 'Jig', 'King', 'Love', 'Mike', 'Nan', 'Oboe', 'Peter', 'Queen', 'Roger', 'Sugar', 'Tare', 'Uncle', 'Victor', 'William', 'X-ray', 'Yoke', 'Zebra'],
};

const GROUP = { sl: 0, asl: 1, ftl: 2 };

const kept = (trooper) => (Number.isInteger(trooper.fireteam) ? trooper.fireteam : null);

/** Whether the trooper leads a fireteam, shown or not. */
export function leadsFireteam(trooper) {
    return trooper.leadsFireteam ?? trooper.role === 'ftl';
}

/** The role a trooper is listed by: the SL and ASL always, an FTL only while FTLs are shown. */
export function shownRole(trooper, show) {
    if (trooper.role === 'sl' || trooper.role === 'asl') return trooper.role;

    return show && trooper.role === 'ftl' ? 'ftl' : null;
}

// A forum username is "Lastname.I": the last name is what comes before the last dot, the initial what comes after
// ("Van.Rooyen.J" is Van.Rooyen, J). The portal stores no real names. A trooper with no username has no name to sort by.
function nameKey(trooper) {
    if (!trooper.name) return null;
    const name = trooper.name.toLowerCase();
    const dot = name.lastIndexOf('.');

    return dot > 0 ? [name.slice(0, dot), name.slice(dot + 1)] : [name, ''];
}

const compareText = (x, y) => (x < y ? -1 : x > y ? 1 : 0);

function byName(a, b) {
    const [x, y] = [nameKey(a), nameKey(b)];
    if (!x || !y) return Number(!x) - Number(!y) || (a.cavId ?? 0) - (b.cavId ?? 0);

    return compareText(x[0], y[0]) || compareText(x[1], y[1]);
}

/**
 * Senior rank first (a rank not in the list sorts below every known one), then last name A to Z, then initial, then id
 * so the order is fixed. A trooper with no username comes after the named ones of their rank.
 */
export function bySeniority(a, b) {
    return rankIndex(rankOf(b)) - rankIndex(rankOf(a)) || byName(a, b) || a.id - b.id;
}

/**
 * The section's troopers in the order the post lists them. Returns a new array; the troopers are not copied.
 *
 * @param {object[]} troopers the rollcall rows
 * @param {{show?: boolean, order?: 'leaders_first'|'by_fireteam'}} fireteams how the section shows fireteams
 */
export function orderTroopers(troopers, { show = false, order = 'leaders_first', flights = false } = {}) {
    if (flights) return orderByFlight(troopers, { show, order });

    const group = (trooper) => GROUP[shownRole(trooper, show)] ?? 3;
    const byRank = [...troopers].sort((a, b) => group(a) - group(b) || bySeniority(a, b));
    if (!show) return byRank;

    // Shown FTLs go by their fireteam's letter, Alpha first ({@link fireteamLetters}, from the order by rank).
    const letters = fireteamLetters(byRank);
    const letter = (trooper) => (group(trooper) === 2 ? (letters.get(trooper.id) ?? 99) : 0);
    const sorted = byRank.sort((a, b) => group(a) - group(b) || letter(a) - letter(b) || bySeniority(a, b));

    if (order !== 'by_fireteam') return sorted;

    // Each leader in turn (SL, ASL, then the FTLs), the members of the fireteam they lead right under them.
    const rest = sorted.filter((trooper) => group(trooper) === 3);
    const leaders = sorted.filter((trooper) => group(trooper) < 3);
    const leading = new Set(leaders.filter(leadsFireteam).map((trooper) => trooper.id));

    return [
        ...leaders.flatMap((leader) => [leader, ...(leading.has(leader.id) ? rest.filter((trooper) => trooper.fireteamLeaderId === leader.id) : [])]),
        ...rest.filter((trooper) => !leading.has(trooper.fireteamLeaderId)),
    ];
}

/**
 * The letter of each fireteam, keyed by its leader's id (0 = Alpha): the one the leader keeps, else the free letters
 * in the order the leaders appear in `ordered`. A letter two leaders claim goes to the first.
 *
 * @param {object[]} ordered the troopers as {@link orderTroopers} lists them
 * @returns {Map<number, number>}
 */
export function fireteamLetters(ordered) {
    const leaders = ordered.filter(leadsFireteam);
    const letters = new Map();
    const taken = new Set();
    for (const leader of leaders) {
        const letter = kept(leader);
        if (letter !== null && !taken.has(letter)) {
            letters.set(leader.id, letter);
            taken.add(letter);
        }
    }
    let next = 0;
    for (const leader of leaders.filter((trooper) => !letters.has(trooper.id))) {
        while (taken.has(next)) next++;
        letters.set(leader.id, next);
        taken.add(next);
    }

    return letters;
}

/** The letter a new fireteam would take: the first one no fireteam has (0 = Alpha). */
export function nextFireteamLetter(troopers) {
    const taken = new Set(fireteamLetters(troopers).values());
    let next = 0;
    while (taken.has(next)) next++;

    return next;
}

/** The name of letter `index` in the company's alphabet ("Charlie" for 2), or "Fireteam 27" past the last letter. */
export function letterName(index, alphabet = 'nato') {
    return (ALPHABETS[alphabet] ?? ALPHABETS.nato)[index] ?? `Fireteam ${index + 1}`;
}

/**
 * Each shown fireteam's name, keyed by its leader's id ({@link fireteamLetters} in the company's alphabet). Empty while
 * FTLs are hidden.
 *
 * @param {object[]} ordered the troopers as {@link orderTroopers} lists them
 * @param {{show?: boolean, alphabet?: 'nato'|'ww2'}} fireteams
 * @returns {Map<number, string>}
 */
export function fireteamNames(ordered, { show = false, alphabet = 'nato' } = {}) {
    if (!show) return new Map();

    return new Map([...fireteamLetters(ordered)].map(([id, index]) => [id, letterName(index, alphabet)]));
}

/**
 * How the post names a trooper's role: "Section Leader", "Assistant Section Leader", "FTL Alpha", or for an SL or ASL
 * who leads a shown fireteam "Section Leader (FTL Alpha)". Empty for everyone else.
 *
 * @param {Map<number, string>} names from {@link fireteamNames}
 */
export function roleLabel(trooper, names) {
    const team = names.get(trooper.id);
    const title = COMMAND_TITLES[trooper.role];
    if (title) return team ? `${title} (FTL ${team})` : title;

    return team ? `FTL ${team}` : '';
}

/** Whether the trooper holds a flight seat. */
export function seated(trooper) {
    return Number.isInteger(trooper.flight) && Number.isInteger(trooper.seat);
}

/** Whether the trooper leads their flight: they sit in its seat 1. */
export function leadsFlight(trooper) {
    return seated(trooper) && trooper.seat === 1;
}

/** How a seat is written: "1-2" for flight 1, seat 2. Empty for a trooper with no seat. */
export function seatLabel(trooper) {
    return seated(trooper) ? `${trooper.flight}-${trooper.seat}` : '';
}

const bySeat = (a, b) => a.flight - b.flight || a.seat - b.seat;

function orderByFlight(troopers, { show, order }) {
    const group = (trooper) => GROUP[trooper.role === 'sl' || trooper.role === 'asl' ? trooper.role : null] ?? 3;
    const byRank = [...troopers].sort((a, b) => group(a) - group(b) || bySeniority(a, b));
    if (!show) return byRank;

    if (order !== 'by_fireteam') {
        const tier = (trooper) => (group(trooper) < 3 ? group(trooper) : leadsFlight(trooper) ? 2 : 3);

        return byRank.sort((a, b) => tier(a) - tier(b) || (tier(a) === 2 ? bySeat(a, b) : 0) || bySeniority(a, b));
    }

    const seats = byRank.filter(seated).sort(bySeat);

    return [
        ...byRank.filter((trooper) => !seated(trooper) && group(trooper) < 3),
        ...seats,
        ...byRank.filter((trooper) => !seated(trooper) && group(trooper) === 3),
    ];
}

/**
 * The flights a section has now, in number order: `{ flight, seats }`, where `seats[0]` is the trooper in seat 1 (the
 * lead) and so on, `null` for an empty seat. A flight shows while at least one seat is filled.
 *
 * @param {object[]} troopers
 * @param {number} seatsPerFlight
 * @returns {{flight: number, seats: (object|null)[]}[]}
 */
export function flightList(troopers, seatsPerFlight = 4) {
    const byFlight = new Map();
    for (const trooper of troopers.filter(seated)) {
        if (!byFlight.has(trooper.flight)) byFlight.set(trooper.flight, Array(seatsPerFlight).fill(null));
        byFlight.get(trooper.flight)[trooper.seat - 1] = trooper;
    }

    return [...byFlight].sort(([a], [b]) => a - b).map(([flight, seats]) => ({ flight, seats }));
}

/** The number a new flight would take: the first one no trooper sits in. */
export function nextFlight(troopers) {
    const taken = new Set(troopers.filter(seated).map((trooper) => trooper.flight));
    let next = 1;
    while (taken.has(next)) next++;

    return next;
}

/**
 * How the post names a trooper's role in a section that flies: "Section Leader", "Assistant Section Leader",
 * "Flight Lead" for seat 1 while flights are shown, or "Section Leader (Flight Lead)". Empty for everyone else.
 */
export function flightRoleLabel(trooper, show) {
    const title = COMMAND_TITLES[trooper.role];
    const lead = show && leadsFlight(trooper);
    if (title) return lead ? `${title} (Flight Lead)` : title;

    return lead ? 'Flight Lead' : '';
}
