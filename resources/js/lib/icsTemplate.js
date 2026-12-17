import { SAMPLE_CHAIN, chainLevelsText, chainText, codeLabel, inert, patchImage } from './bbcode';

// The ICS message's template language (06DEC26): the text a section sends a trooper who has just arrived, in three
// kinds (a new trooper, a re-enlistment, an incoming transfer), written under Settings > Templates > ICS with the same
// editor as the roll call. It is simpler than the roll call's: a fixed set of codes, `{{display_name}}` and the like,
// each printing one value, and no sections or filters. The server (`App\Rollcall\IcsMessage`) checks a save and fills
// the codes in on the ICS page; this is its twin for the editor, with the codes the server sends, so both take the same
// codes and refuse the rest in the same words.

// As the server's `IcsMessage::CODE`: a code is letters, digits and underscores between double braces.
const CODE = /\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g;

const list = (names) => names.map((name) => `{{${name}}}`).join(', ');

/**
 * What is wrong with `source` as the server would say it, or that it is fine: an unknown code is refused, naming every
 * one and the codes there are. `at` and `length` point at the first unknown code.
 *
 * @param {string} source
 * @param {Record<string, string>} codes `{ code: what it prints }`, as the server sends them
 * @returns {{ok: true} | {ok: false, error: string, at: number, length: number}}
 */
export function parseIcs(source, codes) {
    const known = Object.keys(codes);
    const unknown = [];
    let first = null;

    for (const match of source.matchAll(CODE)) {
        if (known.includes(match[1])) continue;
        if (!unknown.includes(match[1])) unknown.push(match[1]);
        first ??= { at: match.index, length: match[0].length };
    }

    if (unknown.length === 0) return { ok: true };

    const named = unknown.length === 1 ? `There is no code {{${unknown[0]}}}` : `There are no codes ${list(unknown)}`;

    return { ok: false, error: `${named}. Use one of: ${list(known)}.`, ...first };
}

/**
 * The message with each code filled in from `values`, made inert as the server does so a value cannot open a tag. A code
 * with no value is left as written. `{{coc}}` and `{{coc_levels}}` (the chain's lines) and `{{patch}}` (an address) print as the roll call
 * prints them, as the server's `IcsMessage::sectionValues()` does.
 *
 * @returns {{ok: true, text: string} | {ok: false, error: string}}
 */
export function renderIcs(source, codes, values) {
    const parsed = parseIcs(source, codes);
    if (!parsed.ok) return parsed;

    const print = (name) => {
        if (name === 'coc') return Array.isArray(values.coc) ? chainText(values.coc) : '';
        if (name === 'coc_levels') return Array.isArray(values.coc_levels) ? chainLevelsText(values.coc_levels) : '';
        if (name === 'patch') return patchImage(values.patch);

        return inert(values[name]);
    };

    return { ok: true, text: source.replace(CODE, (whole, name) => (Object.hasOwn(values, name) ? print(name) : whole)) };
}

/**
 * A made-up trooper and section for the preview, as the ICS page would fill them in. `type` is the ICS kind, so only a
 * transfer says where the trooper came from.
 */
export function icsSample(type) {
    return {
        display_name: 'PVT Reyes.M',
        name: 'Reyes.M',
        rank: 'Private',
        rank_short: 'PVT',
        unit: '1/1/A/1-7',
        unit_name: '1st Section',
        nickname: 'Jaegers',
        sender: 'SGT Vasquez.R',
        from_unit: type === 'ics_transfer' ? '2/2/B/1-7' : '',
        sptime: 'Thursdays 0200Z',
        airframe: 'F-15E',
        vehicle: 'F-15E',
        coc: SAMPLE_CHAIN,
        coc_levels: SAMPLE_CHAIN,
        // A real section's patch is the portal's; the sample shows a stand-in, so the preview shows where it goes.
        patch: 'https://example.com/patches/sample.png',
    };
}

/**
 * The codes as the editor's picker and the page's list read them: one group, each code with its label, what it prints
 * and what is put in when it is clicked.
 */
export function icsLegend(codes) {
    return [
        {
            key: 'values',
            title: 'Values',
            where: 'Anywhere in the message',
            entries: Object.entries(codes).map(([name, meaning]) => ({
                name,
                label: codeLabel(name),
                code: `{{${name}}}`,
                open: `{{${name}}}`,
                close: '',
                meaning: meaning.replace(/\.$/, ''),
                example: '',
            })),
        },
    ];
}

/** What the template editor needs to edit an ICS message: its codes, how to check it, and that it has no tables. */
export function icsGrammar(codes) {
    return { kind: 'ics', legend: icsLegend(codes), parse: (source) => parseIcs(source, codes) };
}
