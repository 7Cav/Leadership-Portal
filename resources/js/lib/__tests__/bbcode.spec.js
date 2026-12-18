import { describe, expect, it } from 'vitest';
import cases from '../../../../tests/Fixtures/bbcode-templates.json';
import { DESCRIBED, EVENT_STRINGS, FILTERS, LABELLED, chainLevelsText, chainText, rankInsignia, codeLabel, eventsText, fillColumns, groupBar, LISTS, ROW_FLAGS, ROW_STRINGS, TOP_FLAGS, TOP_STRINGS, inert, parse, render, sampleContext, templateLegend } from '../bbcode';

// Story 3.10. The grammar cases are shared with the server's TemplateSyntax (tests/Fixtures/bbcode-templates.json), so the
// browser and the server accept and refuse the same templates with the same messages.

const row = (overrides = {}) => ({
    n: '1',
    rank: 'Sergeant',
    rank_short: 'SGT',
    rank_icon: 'https://7cav.us/data/roster_ranks/0/12.jpg',
    rank_icon_width: '8px',
    name: 'Jay.JH',
    display_name: 'SGT Jay.JH',
    rc: 'Yes',
    sp: 'Yes',
    sp_present: true,
    sp_missed: false,
    sp_excused: false,
    sp_makeup: false,
    sp_attached: false,
    sp_loa: false,
    sp_unmarked: false,
    rc_yes: true,
    rc_no: false,
    rc_makeup_requested: false,
    rc_excused: false,
    rc_unsigned: false,
    ...overrides,
});

const context = (overrides = {}) => ({
    unit: '1/E/2-7',
    unit_name: 'Jaegers',
    week: '16May26 to 22May26',
    week_start: '16May26',
    week_end: '22May26',
    count: '1',
    signed: '1',
    attended: '1',
    troopers: [row()],
    ...overrides,
});

describe('the legend of template codes', () => {
    it('describes every name the parser accepts and nothing else, so the legend cannot drift', () => {
        // `events` is both a value and a list, described once.
        expect([...DESCRIBED].sort()).toEqual([...new Set([...TOP_STRINGS, ...TOP_FLAGS, ...LISTS, ...ROW_STRINGS, ...ROW_FLAGS, ...EVENT_STRINGS, ...FILTERS])].sort());
    });

    it('gives every name a short label for the visual editor, and no name more than one', () => {
        expect([...LABELLED].sort()).toEqual([...DESCRIBED].sort());
        expect(codeLabel('name')).toBe('Trooper name');
        expect(codeLabel('rc')).toBe('Roll call mark');
        expect(codeLabel('constructor')).toBe('constructor');
        for (const entry of templateLegend().flatMap((group) => group.entries).filter((entry) => !entry.soon)) expect(entry.label, entry.name).toBe(codeLabel(entry.name));
    });

    it('groups the codes as the parser reads them, each with a meaning and an example', () => {
        const legend = templateLegend().map((group) => ({ ...group, entries: group.entries.filter((entry) => !entry.soon) }));

        expect(legend.map((group) => [group.key, group.entries.map((entry) => entry.name)])).toEqual([
            ['values', TOP_STRINGS],
            ['topFlags', TOP_FLAGS],
            ['lists', LISTS],
            ['rowValues', ROW_STRINGS],
            ['rowFlags', ROW_FLAGS],
            ['eventValues', EVENT_STRINGS],
            ['filters', FILTERS],
        ]);
        for (const entry of legend.flatMap((group) => group.entries)) {
            expect(entry.meaning, entry.name).not.toBe('');
            expect(entry.example, entry.name).not.toBe('');
        }
    });

    it('lists {{patch}} as a working value, described, with nothing marked Coming soon', () => {
        const values = templateLegend().find((group) => group.key === 'values').entries;
        const patch = values.find((entry) => entry.name === 'patch');

        expect(patch).toMatchObject({ code: '{{patch}}', label: 'Unit patch' });
        expect(patch.meaning).toMatch(/200 pixels high.*nearest unit above/);
        expect(values.filter((entry) => entry.soon)).toEqual([]);
        expect(parse('{{patch}}').ok).toBe(true);
    });

    it('prints {{patch}} as an image of the server\'s address, and nothing without one', () => {
        expect(render('{{patch}}', context({ patch: 'https://portal.example/patches/12.png' }))).toEqual({ ok: true, text: '[img]https://portal.example/patches/12.png[/img]' });
        expect(render('A{{patch}}B', context({ patch: '' }))).toEqual({ ok: true, text: 'AB' });
        expect(render('{{patch}}', context({ patch: 'https://x/a.png[/img][url=evil]' }))).toEqual({ ok: true, text: '' });
        // A local test server serves the portal over http; the patch is still printed there (07DEC26).
        expect(render('{{patch}}', context({ patch: 'http://localhost:8000/patch/12.png' }))).toEqual({ ok: true, text: '[img]http://localhost:8000/patch/12.png[/img]' });
        expect(render('{{patch}}', context({ patch: 'javascript:alert(1)' }))).toEqual({ ok: true, text: '' });
    });

    it('prints nothing for an image tag whose address is empty, rather than an empty [img][/img]', () => {
        const row = (over) => context({ troopers: [{ ...context().troopers[0], ...over }] });

        expect(render('{{#troopers}}A[img]{{rc_image}}[/img]B{{/troopers}}', row({ rc_image: '' }))).toEqual({ ok: true, text: 'AB' });
        expect(render('{{#troopers}}[IMG width="{{rank_icon_width}}" height="auto"]{{sp_image}}[/IMG]{{/troopers}}', row({ sp_image: '' }))).toEqual({ ok: true, text: '' });
        expect(render('[img] [/img]', context())).toEqual({ ok: true, text: '' });
        expect(render('{{#troopers}}[img]{{rc_image}}[/img]{{/troopers}}', row({ rc_image: 'https://portal.example/rc/1.png' }))).toEqual({ ok: true, text: '[img]https://portal.example/rc/1.png[/img]' });
    });

    it('writes each code as a template would, and every example that is a template parses', () => {
        const codes = Object.fromEntries(templateLegend().flatMap((group) => group.entries.map((entry) => [entry.name, entry])));

        expect(codes.unit.code).toBe('{{unit}}');
        expect(codes.troopers.code).toBe('{{#troopers}}...{{/troopers}}');
        expect(codes.rank_icon.code).toBe('{{rank_icon}}');
        expect(codes.rank_icon_width.code).toBe('{{rank_icon_width}}');
        expect(codes.rank_icon_width.example).toBe('[IMG width="{{rank_icon_width}}" height="auto"]{{rank_icon}}[/IMG]');
        expect(codes.sp_present.code).toBe('{{#sp_present}}...{{/sp_present}}');
        expect(codes.upper.code).toBe('{{value|upper}}');

        const inRow = new Set([...ROW_STRINGS, ...ROW_FLAGS]);
        for (const { name, example } of Object.values(codes).filter((entry) => entry.example.includes('{{'))) {
            expect(parse(inRow.has(name) ? `{{#troopers}}${example}{{/troopers}}` : example), name).toMatchObject({ ok: true });
        }
    });

    it('splits a section into the open and close tags the editor puts around a selection, and keeps any other code whole', () => {
        const codes = Object.fromEntries(templateLegend().flatMap((group) => group.entries.map((entry) => [entry.name, entry])));

        expect(codes.troopers).toMatchObject({ open: '{{#troopers}}', close: '{{/troopers}}' });
        expect(codes.sp_present).toMatchObject({ open: '{{#sp_present}}', close: '{{/sp_present}}' });
        expect(codes.unit).toMatchObject({ open: '{{unit}}', close: '' });
        expect(codes.rank_icon).toMatchObject({ open: '{{rank_icon}}', close: '' });
        expect(codes.upper).toMatchObject({ open: '{{value|upper}}', close: '' });
    });
});

describe('the sample section for the template preview', () => {
    it('gives every value and flag the template language has, the first trooper being the legend example', () => {
        const sample = sampleContext();
        const codes = Object.fromEntries(templateLegend().flatMap((group) => group.entries.map((entry) => [entry.name, entry.example])));

        expect(Object.keys(sample).sort()).toEqual([...new Set([...TOP_STRINGS, ...TOP_FLAGS, ...LISTS])].sort());
        for (const name of ['unit', 'unit_name', 'week', 'week_start', 'week_end']) expect(sample[name], name).toBe(codes[name]);
        for (const trooper of sample.troopers) expect(Object.keys(trooper).sort()).toEqual([...ROW_STRINGS, ...ROW_FLAGS].sort());
        expect(sample.troopers[0]).toMatchObject({ n: '1', rank: codes.rank, rank_short: codes.rank_short, name: codes.name, rc: codes.rc, sp: codes.sp });
    });

    it('counts its totals from its rows, and gives every row its rank insignia', () => {
        const sample = sampleContext();

        expect(sample.count).toBe(String(sample.troopers.length));
        expect(sample.signed).toBe(String(sample.troopers.filter((row) => row.rc_yes).length));
        expect(sample.attended).toBe(String(sample.troopers.filter((row) => row.sp_present || row.sp_makeup).length));
        for (const row of sample.troopers) expect(row.rank_icon).toMatch(/^https:\/\/7cav\.us\/data\/roster_ranks\/0\/\d+\.jpg\?\d+$/);
        // Sized so every rank looks the same: a sergeant's chevrons, a corporal's, a specialist's badge, a PFC's, a private's.
        expect(sample.troopers.map((row) => row.rank_icon_width)).toEqual(['11px', '13px', '13px', '13px', '17px', '17px']);
    });

    it('shows every status of 2026-10-30 in its rows, and never the retired attached', () => {
        const sample = sampleContext();
        const flag = (name) => sample.troopers.some((row) => row[name]);

        for (const name of ['sp_present', 'sp_missed', 'sp_excused', 'sp_makeup', 'sp_loa', 'sp_unmarked', 'rc_yes', 'rc_no', 'rc_makeup_requested', 'rc_excused', 'rc_unsigned']) {
            expect(flag(name), name).toBe(true);
        }
        expect(flag('sp_attached')).toBe(false);
    });

    it('describes the retired sp_attached as no longer set, and the new flags in the new words', () => {
        const meaning = Object.fromEntries(templateLegend().flatMap((group) => group.entries.map((entry) => [entry.name, entry.meaning])));

        expect(meaning.sp_attached).toContain('No longer set');
        expect(meaning.sp_makeup).toContain('Make-up complete');
        expect(meaning.rc_no).toContain('will not attend');
        expect(meaning.rc_makeup_requested).toContain('make-up requested');
        expect(meaning.sp_excused).toContain('Excused');
    });
});

describe('the grammar, against the cases shared with the server', () => {
    it.each(cases.valid.map((c) => [c.name, c.template]))('accepts: %s', (_name, template) => {
        expect(parse(template)).toMatchObject({ ok: true });
    });

    it.each(cases.invalid.map((c) => [c.name, c.template, c.error, c.message]))('refuses: %s', (_name, template, error, message) => {
        const result = parse(template);

        expect(result.ok).toBe(false);
        expect(result.error).toContain(error);
        // Word for word what the server says when it refuses the save, so the editor can say it before the save.
        expect(result.error).toBe(message);
    });

    it('says where in the template the problem is, as an offset and a length', () => {
        expect(parse('ok {{colour}} x')).toMatchObject({ ok: false, at: 3, length: 10 });
        expect(parse('[B]{{unit[/B]')).toMatchObject({ ok: false, at: 3, length: 2 });
        expect(parse('ok {{')).toMatchObject({ ok: false, at: 3, length: 2 });
        expect(parse('x{{/troopers}}')).toMatchObject({ ok: false, at: 1, length: 13 });
        // An unclosed section points at where it opens.
        expect(parse('a {{#troopers}}{{name}}')).toMatchObject({ ok: false, at: 2, length: 13 });
        expect(parse('{{#troopers}}{{#sp_present}}x{{/troopers}}{{/sp_present}}')).toMatchObject({ ok: false, at: 29, length: 13 });
    });

    it('lists the same names as the server, one per case, so the two lists cannot drift', () => {
        const valid = cases.valid.map((c) => c.template).join('\n');

        for (const name of [...TOP_STRINGS, ...TOP_FLAGS, ...ROW_STRINGS, ...ROW_FLAGS, ...EVENT_STRINGS]) expect(valid).toContain(name);
        expect(LISTS).toEqual(['troopers', 'events', 'classes', 'events_and_classes']);
        expect(FILTERS).toEqual(['upper', 'lower']);
    });
});

describe('render', () => {
    it('prints values and leaves everything else exactly as written, BBCode included', () => {
        const out = render('[CENTER][B]{{unit}} ROLL CALL | {{week}}[/B][/CENTER]', context());

        expect(out).toEqual({ ok: true, text: '[CENTER][B]1/E/2-7 ROLL CALL | 16May26 to 22May26[/B][/CENTER]' });
    });

    it('repeats a trooper block once per trooper, in order, with the row values', () => {
        const out = render('{{#troopers}}[TR][TD]{{n}}[/TD][TD]{{rank}} {{name}}[/TD][TD]{{rc}}[/TD][/TR]\n{{/troopers}}', context({
            troopers: [row(), row({ n: '2', rank: 'Specialist', name: 'Milkovic.D', rc: 'No' })],
        }));

        expect(out.text).toBe('[TR][TD]1[/TD][TD]Sergeant Jay.JH[/TD][TD]Yes[/TD][/TR]\n[TR][TD]2[/TD][TD]Specialist Milkovic.D[/TD][TD]No[/TD][/TR]\n');
    });

    it('still reaches the top-level values from inside the loop', () => {
        expect(render('{{#troopers}}{{unit}}:{{name}};{{/troopers}}', context()).text).toBe('1/E/2-7:Jay.JH;');
    });

    it('prints the summary counts', () => {
        expect(render('{{count}} troopers, {{signed}} signed, {{attended}} attended', context({ count: '8', signed: '3', attended: '7' })).text).toBe('8 troopers, 3 signed, 7 attended');
    });

    it('reads a count of zero as not set, so {{^attended}} can say nobody attended', () => {
        const template = '{{#attended}}{{attended}} attended{{/attended}}{{^attended}}Nobody attended{{/attended}}';

        expect(render(template, context({ attended: '0' })).text).toBe('Nobody attended');
        expect(render(template, context({ attended: '3' })).text).toBe('3 attended');
        expect(render(template, context({ attended: '10' })).text).toBe('10 attended');
    });

    it('renders each status the way the template defines it: attended, not attended, make-up complete, excused and LOA', () => {
        const template = '{{#troopers}}{{name}}={{#sp_present}}✓{{/sp_present}}{{#sp_missed}}✗{{/sp_missed}}{{#sp_makeup}}MU{{/sp_makeup}}{{#sp_excused}}EX{{/sp_excused}}{{#sp_loa}}LOA{{/sp_loa}}{{#sp_unmarked}}-{{/sp_unmarked}};{{/troopers}}';
        const flags = (name) => ({ sp_present: false, sp_missed: false, sp_makeup: false, sp_excused: false, sp_attached: false, sp_loa: false, sp_unmarked: false, [name]: true });

        const out = render(template, context({
            troopers: [
                row({ name: 'A', ...flags('sp_present') }),
                row({ name: 'B', ...flags('sp_missed') }),
                row({ name: 'C', ...flags('sp_makeup') }),
                row({ name: 'D', ...flags('sp_excused') }),
                row({ name: 'E', ...flags('sp_loa') }),
                row({ name: 'F', ...flags('sp_unmarked') }),
            ],
        }));

        expect(out.text).toBe('A=✓;B=✗;C=MU;D=EX;E=LOA;F=-;');
    });

    it('renders the signature three ways, including an inverted flag', () => {
        const out = render('{{#troopers}}{{#rc_yes}}Y{{/rc_yes}}{{#rc_no}}N{{/rc_no}}{{#rc_unsigned}}-{{/rc_unsigned}}{{^rc_yes}}!{{/rc_yes}},{{/troopers}}', context({
            troopers: [row({ rc_yes: true }), row({ rc_yes: false, rc_no: true }), row({ rc_yes: false, rc_unsigned: true })],
        }));

        expect(out.text).toBe('Y,N!,-!,');
    });

    it('renders an empty roster as the skeleton, with the template\'s empty-section text', () => {
        const template = '[B]{{unit}}[/B]\n{{#troopers}}{{name}}\n{{/troopers}}{{^troopers}}No troopers this week.{{/troopers}}';

        expect(render(template, context({ troopers: [], count: '0' })).text).toBe('[B]1/E/2-7[/B]\nNo troopers this week.');
        expect(render(template, context()).text).toBe('[B]1/E/2-7[/B]\nJay.JH\n');
    });

    it('renders an empty roster without crashing when the template has no empty-section text', () => {
        expect(render('[TABLE]{{#troopers}}[TR]{{name}}[/TR]{{/troopers}}[/TABLE]', context({ troopers: [] })).text).toBe('[TABLE][/TABLE]');
    });

    it('prints the rank icon into an [IMG] tag, and nothing at all when a trooper has none', () => {
        const template = '{{#troopers}}{{#rank_icon}}[IMG]{{rank_icon}}[/IMG] {{/rank_icon}}{{name}};{{/troopers}}';

        expect(render(template, context({ troopers: [row(), row({ name: 'Adams.P', rank_icon: '' })] })).text).toBe(
            '[IMG]https://7cav.us/data/roster_ranks/0/12.jpg[/IMG] Jay.JH;Adams.P;',
        );
    });

    it('prints the rank icon width into the [IMG] tag the forum sizes it by', () => {
        const template = '{{#troopers}}{{#rank_icon}}[IMG width="{{rank_icon_width}}" height="auto"]{{rank_icon}}[/IMG] {{/rank_icon}}{{name}};{{/troopers}}';

        expect(render(template, context({ troopers: [row(), row({ name: 'Adams.P', rank_icon: '', rank_icon_width: '' })] })).text).toBe(
            '[IMG width="8px" height="auto"]https://7cav.us/data/roster_ranks/0/12.jpg[/IMG] Jay.JH;Adams.P;',
        );
    });

    it('applies filters', () => {
        expect(render('{{week|upper}} {{unit|lower}} {{#troopers}}{{name | upper}}{{/troopers}}', context()).text).toBe('16MAY26 to 22MAY26 1/e/2-7 JAY.JH');
    });

    it('writes the week as two dates joined by "to", which no filter changes and no dash replaces', () => {
        expect(render('{{week}}|{{week|upper}}|{{week|lower}}', context()).text).toBe('16May26 to 22May26|16MAY26 to 22MAY26|16may26 to 22may26');
        expect(render('{{week|upper}}', context()).text).not.toMatch(/[–—-]/);
    });

    it('reports a malformed template instead of emitting broken BBCode', () => {
        expect(render('{{#troopers}}{{name}}', context())).toEqual({ ok: false, error: 'The section "{{#troopers}}" is never closed.', at: 0, length: 13 });
    });

    it('treats a section on an empty string or false as not set, and on a non-empty string as set', () => {
        expect(render('{{#troopers}}{{#rc}}yes{{/rc}}{{^rc}}no{{/rc}}{{/troopers}}', context({ troopers: [row({ rc: '' })] })).text).toBe('no');
        expect(render('{{#troopers}}{{#rc}}yes{{/rc}}{{/troopers}}', context({ troopers: [row({ rc: 'Yes' })] })).text).toBe('yes');
    });

    it('is deterministic: the same template and data give the same text every time', () => {
        const template = '{{#troopers}}{{n}}{{name}}{{/troopers}}{{week}}';

        expect(render(template, context()).text).toBe(render(template, context()).text);
    });

    it('prints nothing for a value the context does not carry, rather than "undefined"', () => {
        expect(render('[{{unit}}]', {}).text).toBe('[]');
    });
});

describe('an adversarial template', () => {
    it('is parsed in linear time: a long run of spaces inside a tag is not slow', () => {
        const started = performance.now();
        const result = parse('{{' + ' '.repeat(19000) + '!');
        const elapsed = performance.now() - started;

        expect(result.ok).toBe(false);
        expect(elapsed).toBeLessThan(150);
    });

    it('is not slow for thousands of tags either', () => {
        const template = '{{#troopers}}' + '{{name}}'.repeat(2400) + '{{/troopers}}';
        const started = performance.now();

        expect(parse(template).ok).toBe(true);
        expect(performance.now() - started).toBeLessThan(150);
    });

    it('treats a name that merely looks like an object property as unknown', () => {
        expect(parse('{{__proto__}}')).toEqual({ ok: false, error: 'Unknown name "__proto__".', at: 0, length: 13 });
        expect(parse('{{#troopers}}{{constructor}}{{/troopers}}').ok).toBe(false);
    });

    it('renders the same template again without parsing it again', () => {
        const first = render('[{{unit}}]', context());
        const second = render('[{{unit}}]', context({ unit: 'other' }));

        expect(first.text).toBe('[1/E/2-7]');
        expect(second.text).toBe('[other]');
    });
});

describe('a value cannot become BBCode', () => {
    it('writes an opening bracket with a zero-width space after it and a closing one fullwidth, so a forum will not read a tag', () => {
        expect(inert('[b]x[/b]')).toBe('[\u200Bb\uFF3Dx[\u200B/b\uFF3D');
        expect(inert('plain')).toBe('plain');
        expect(inert('a {/td}{td} b')).toBe('a {\u200B/td}{\u200Btd} b');
    });

    it('applies it to every printed value, so a username or billet can never open or close a tag', () => {
        const out = render('{{#troopers}}[TD]{{name}}[/TD]{{display_name}}{{/troopers}}', context({ troopers: [row({ name: '[/TD][B]evil', display_name: '[URL=x]click[/URL]' })] }));

        expect(out.text).toBe('[TD][\u200B/TD\uFF3D[\u200BB\uFF3Devil[/TD][\u200BURL=x\uFF3Dclick[\u200B/URL\uFF3D');
        // The only brackets left bare are the template's own [TD] and [/TD].
        expect(out.text.match(/\[(?!\u200B)/g)).toHaveLength(2);
        expect(out.text.match(/\]/g)).toHaveLength(2);
    });

    it('keeps a value inside a tag option from ending the option early', () => {
        const out = render('{{#troopers}}[URL={{name}}]profile[/URL]{{/troopers}}', context({ troopers: [row({ name: 'x]evil' })] }));

        expect(out.text).toBe('[URL=x\uFF3Devil]profile[/URL]');
        expect(out.text.indexOf(']')).toBe(out.text.indexOf(']profile'));
    });

    it('does not alter the template\'s own BBCode', () => {
        expect(render('[B]{{unit}}[/B]', context()).text).toBe('[B]1/E/2-7[/B]');
    });

    it('does not run a name that merely looks like code', () => {
        const out = render('{{#troopers}}{{name}}{{/troopers}}', context({ troopers: [row({ name: '{{unit}}' })] }));

        // Printed as the text it is (each "{" with a zero-width space after it, so it cannot open an [XTABLE] cell either).
        expect(out.text).toBe('{\u200B{\u200Bunit}}');
        expect(out.text.replaceAll('\u200B', '')).toBe('{{unit}}');
    });
});

describe('the chain of command, {{coc}}', () => {
    const holder = (rank, name, id) => [{ rank, name, url: `https://7cav.us/rosters/profile?uniqueid=${id}` }];
    const CHAIN = [
        { role: 'Assistant Section Leader', holders: [], acting: false },
        { role: 'Section Leader', holders: holder('Specialist', 'Shakif.A', 1), acting: false },
        { role: 'Platoon Leader', holders: holder('First Lieutenant', 'Laui.M', 2), acting: true },
        { role: 'Company Executive Officer', holders: [], acting: false },
    ];

    it('prints one line per billet, each holder linked to their milpac, an empty billet as plain Vacant, an acting lead marked', () => {
        expect(render('{{coc}}', { coc: CHAIN }).text).toBe(
            [
                'Assistant Section Leader: Vacant',
                'Section Leader: [url=https://7cav.us/rosters/profile?uniqueid=1]Specialist Shakif.A[/url]',
                'Platoon Leader: [url=https://7cav.us/rosters/profile?uniqueid=2]First Lieutenant Laui.M[/url] (acting)',
                'Company Executive Officer: Vacant',
            ].join('\n'),
        );
    });

    it('cases the words with a filter but never the address', () => {
        expect(render('{{coc|upper}}', { coc: CHAIN.slice(1, 2) }).text).toBe('SECTION LEADER: [url=https://7cav.us/rosters/profile?uniqueid=1]SPECIALIST SHAKIF.A[/url]');
    });

    it('keeps a name inert and prints an address that could break the tag without a link', () => {
        const chain = [{ role: 'Section Leader', holders: [{ rank: 'Sergeant', name: '[B]x', url: 'https://example.com/a]b' }], acting: false }];

        expect(render('{{coc}}', { coc: chain }).text).toBe('Section Leader: Sergeant [\u200BB\uFF3Dx');
        expect(chainText([{ role: 'Section Leader', holders: [{ rank: 'Sergeant', name: 'Jay.JH', url: 'javascript:alert(1)' }] }])).toBe('Section Leader: Sergeant Jay.JH');
    });

    it('is set as a section when the section has a chain, and empty when it has none', () => {
        expect(render('{{#coc}}CoC{{/coc}}{{^coc}}None{{/coc}}', { coc: CHAIN }).text).toBe('CoC');
        expect(render('{{#coc}}CoC{{/coc}}{{^coc}}None{{/coc}}[{{coc}}]', { coc: [] }).text).toBe('None[]');
    });

    it('has a label for the visual editor and a chain in the sample section', () => {
        expect(codeLabel('coc')).toBe('Chain of command');
        expect(render('{{coc}}', sampleContext()).text.split('\n')).toHaveLength(10);
        expect(render('{{coc}}', sampleContext()).text).toContain('Platoon Leader: [url=https://example.com/milpac/3]First Lieutenant Laui.M[/url] (acting)');
    });
});

describe('the chain of command by level, {{coc_levels}} (17DEC26)', () => {
    const holder = (rank, name, id) => [{ rank, name, url: `https://7cav.us/rosters/profile?uniqueid=${id}` }];
    const CHAIN = [
        { role: 'Assistant Section Leader', holders: [], acting: false, level: 'section' },
        { role: 'Section Leader', holders: holder('Specialist', 'Lindalen.S', 1), acting: false, level: 'section' },
        { role: 'Platoon Sergeant', holders: [], acting: false, level: 'platoon' },
        { role: 'Platoon Leader', holders: holder('First Lieutenant', 'Harvey.D', 2), acting: true, level: 'platoon' },
        { role: 'Battalion Commanding Officer', holders: holder('Lieutenant Colonel', 'Ronen.R', 3), acting: false, level: 'battalion' },
    ];

    it('prints each level under a bold heading of its own, no underline, with the same billet lines as {{coc}}', () => {
        expect(render('{{coc_levels}}', { coc_levels: CHAIN }).text).toBe(
            [
                '[b]Section Leadership:[/b]',
                'Assistant Section Leader: Vacant',
                'Section Leader: [url=https://7cav.us/rosters/profile?uniqueid=1]Specialist Lindalen.S[/url]',
                '[b]Platoon Leadership:[/b]',
                'Platoon Sergeant: Vacant',
                'Platoon Leader: [url=https://7cav.us/rosters/profile?uniqueid=2]First Lieutenant Harvey.D[/url] (acting)',
                '[b]Battalion Leadership:[/b]',
                'Battalion Commanding Officer: [url=https://7cav.us/rosters/profile?uniqueid=3]Lieutenant Colonel Ronen.R[/url]',
            ].join('\n'),
        );
        expect(render('{{coc_levels}}', { coc_levels: CHAIN }).text).not.toMatch(/\[u\]/i);
    });

    it('cases the headings with a filter too, and prints nothing for a section with no chain', () => {
        expect(render('{{coc_levels|upper}}', { coc_levels: CHAIN.slice(1, 2) }).text).toBe('[b]SECTION LEADERSHIP:[/b]\nSECTION LEADER: [url=https://7cav.us/rosters/profile?uniqueid=1]SPECIALIST LINDALEN.S[/url]');
        expect(render('{{#coc_levels}}CoC{{/coc_levels}}{{^coc_levels}}None{{/coc_levels}}[{{coc_levels}}]', { coc_levels: [] }).text).toBe('None[]');
    });

    it('keeps a line with no level under the heading before it', () => {
        expect(chainLevelsText([{ role: 'Section Leader', holders: [], acting: false }])).toBe('Section Leader: Vacant');
    });

    it('has a label and a grouped chain in the sample section', () => {
        expect(codeLabel('coc_levels')).toBe('Chain of command by level');
        const lines = render('{{coc_levels}}', sampleContext()).text.split('\n');
        expect(lines.filter((line) => line.startsWith('[b]'))).toEqual(['[b]Section Leadership:[/b]', '[b]Platoon Leadership:[/b]', '[b]Company Leadership:[/b]', '[b]Battalion Leadership:[/b]']);
        expect(lines).toHaveLength(14);
    });
});

describe('the rank as insignia, {{rank_insignia}} (17DEC26)', () => {
    const icon = 'https://7cav.us/data/roster_ranks/0/18.jpg?1741376797';

    it('prints the insignia as a sized image, and the short rank in words when there is none', () => {
        const troopers = [
            { rank_short: 'SGT', rank_icon: icon, rank_icon_width: '11px', rank_insignia: 'SGT', name: 'Jay.JH' },
            { rank_short: 'PVT', rank_icon: '', rank_icon_width: '', rank_insignia: 'PVT', name: 'Okafor.B' },
        ];

        expect(render('{{#troopers}}[td]{{rank_insignia}}[/td][td]{{name}}[/td]\n{{/troopers}}', { troopers }).text).toBe(
            `[td][img width="11px" height="auto"]${icon}[/img][/td][td]Jay.JH[/td]\n[td]PVT[/td][td]Okafor.B[/td]\n`,
        );
    });

    it('never prints an address or width that could break the tag', () => {
        expect(rankInsignia('javascript:alert(1)', '11px', 'SGT')).toBe('SGT');
        expect(rankInsignia(icon, '11px" onerror="x', 'SGT')).toBe(`[img]${icon}[/img]`);
        expect(rankInsignia('', '', '[b]x', 'upper')).toBe('[\u200BB\uFF3DX');
    });

    it('has a label and fills the sample rows', () => {
        expect(codeLabel('rank_insignia')).toBe('Rank as insignia');
        expect(render('{{#troopers}}{{rank_insignia}}{{/troopers}}', sampleContext()).text).toMatch(/^\[img width="\d+px" height="auto"\]https:\/\/7cav\.us\//);
    });
});

describe("the week's calendar events (#751)", () => {
    const events = [
        { event_name: 'SQUAD | Squad Saturday @1900Z', event_start: '16MAY26 1900Z (SAT)', event_url: 'https://7cav.us/events/1064/' },
        { event_name: '[HLL] Operation [Red]', event_start: '19MAY26 2300Z (TUE)', event_url: 'javascript:alert(1)' },
    ];

    it('prints every event on its own line, start then name linked to its calendar page, as {{events}}; an unusable address is left out', () => {
        expect(render('{{events}}', context({ events })).text).toBe('16MAY26 1900Z (SAT): [url=https://7cav.us/events/1064/]SQUAD | Squad Saturday @1900Z[/url]\n19MAY26 2300Z (TUE): [\u200BHLL\uFF3D Operation [\u200BRed\uFF3D');
        expect(render('{{events|upper}}', context({ events: events.slice(0, 1) })).text).toBe('16MAY26 1900Z (SAT): [url=https://7cav.us/events/1064/]SQUAD | SQUAD SATURDAY @1900Z[/url]');
    });

    it('prints nothing for a week with none, or a page that sent none', () => {
        expect(render('[{{events}}]', context({ events: [] })).text).toBe('[]');
        expect(render('[{{events}}]', context()).text).toBe('[]');
        expect(eventsText(undefined)).toBe('');
    });

    it('repeats a block once per event with its name and start, and shows {{^events}} for an empty week', () => {
        const template = '[LIST]{{#events}}[*]{{event_start}}: [url={{event_url}}]{{event_name}}[/url] ({{unit}}){{/events}}[/LIST]{{^events}}No events.{{/events}}';

        expect(render(template, context({ events: events.slice(0, 1) })).text).toBe('[LIST][*]16MAY26 1900Z (SAT): [url=https://7cav.us/events/1064/]SQUAD | Squad Saturday @1900Z[/url] (1/E/2-7)[/LIST]');
        expect(render(template, context({ events: [] })).text).toBe('[LIST][/LIST]No events.');
    });

    it('keeps the event values to the events loop and the trooper values out of it', () => {
        expect(parse('{{event_name}}')).toMatchObject({ ok: false, error: '"event_name" can only be used inside {{#events}}.' });
        expect(parse('{{#events}}{{name}}{{/events}}')).toMatchObject({ ok: false, error: '"name" can only be used inside {{#troopers}}.' });
        expect(parse('{{#troopers}}{{#events}}x{{/events}}{{/troopers}}')).toMatchObject({ ok: false, error: '"{{#events}}" cannot go inside "{{#troopers}}".' });
        expect(parse('{{#troopers}}{{events}}{{/troopers}}')).toMatchObject({ ok: true });
    });

    it('lists the codes in the legend: the value, the list and the event values, with labels for the editor', () => {
        const legend = templateLegend();
        const group = (key) => legend.find((entry) => entry.key === key).entries.map((entry) => entry.code);

        expect(group('values')).toContain('{{events}}');
        expect(group('lists')).toEqual(['{{#troopers}}...{{/troopers}}', '{{#events}}...{{/events}}', '{{#classes}}...{{/classes}}', '{{#events_and_classes}}...{{/events_and_classes}}']);
        expect(group('eventValues')).toEqual(['{{event_name}}', '{{event_start}}', '{{event_url}}']);
        expect(codeLabel('events')).toBe('Events');
        expect(codeLabel('event_start')).toBe('Event start');
    });

    it('prints the classes apart as {{classes}}, and repeats {{#classes}} with the event values (14DEC26)', () => {
        const classes = [{ event_name: 'VCTS | Basic Leadership Course [BLC]', event_start: '16DEC26 0200Z (WED)', event_url: 'https://7cav.us/events/5001/' }];

        expect(render('Events this week\n{{events}}\n\nClasses this week\n{{classes}}', context({ events: events.slice(0, 1), classes })).text).toBe(
            'Events this week\n16MAY26 1900Z (SAT): [url=https://7cav.us/events/1064/]SQUAD | Squad Saturday @1900Z[/url]\n\nClasses this week\n16DEC26 0200Z (WED): [url=https://7cav.us/events/5001/]VCTS | Basic Leadership Course [\u200BBLC\uFF3D[/url]',
        );
        expect(render('{{#classes}}[*]{{event_name}}{{/classes}}{{^classes}}No classes.{{/classes}}', context({ classes: [] })).text).toBe('No classes.');
        expect(parse('{{#classes}}{{event_start}}{{/classes}}')).toMatchObject({ ok: true });
        expect(codeLabel('classes')).toBe('Classes');
        expect(render('{{classes}}', sampleContext()).text).toContain('Basic Leadership Course');
    });

    it('fills the template preview with sample events', () => {
        const sample = sampleContext();

        expect(sample.events.length).toBeGreaterThan(0);
        for (const event of sample.events) expect(Object.keys(event).sort()).toEqual([...EVENT_STRINGS].sort());
    });
});

describe('{{columns}}, the width of the table it is written in (17DEC26)', () => {
    const flights = (template, shown = true) => {
        const sample = sampleContext();

        return render(template, { ...sample, flights_shown: shown }).text;
    };

    it('spans an [XTABLE] break row across every column shown, counted again when a column is left out', () => {
        const template = '[XTABLE]{tr}{th}#{/th}{th}Name{/th}{{#flights_shown}}{th}Flight{/th}{{/flights_shown}}{/tr}{tr}{td=colspan:{{columns}}|center}Flight 1{/td}{/tr}{tr}{td}1{/td}{td}Jay{/td}{{#flights_shown}}{td}1-1{/td}{{/flights_shown}}{/tr}[/XTABLE]';

        expect(flights(template)).toContain('{td=colspan:3|center}Flight 1{/td}');
        expect(flights(template, false)).toContain('{td=colspan:2|center}Flight 1{/td}');
    });

    it('fills a plain [TABLE] break row with empty cells, the colspan the forum cannot read taken off', () => {
        const template = '[TABLE][TR][TH]#[/TH][TH]Name[/TH][TH]Flight[/TH][/TR][TR][TD colspan="{{columns}}"]Flight [B]1[/B][/TD][/TR][TR][TD]1[/TD][TD]Jay[/TD][TD]1-1[/TD][/TR][/TABLE]';

        expect(flights(template)).toBe('[TABLE][TR][TH]#[/TH][TH]Name[/TH][TH]Flight[/TH][/TR][TR][TD]Flight [B]1[/B][/TD][TD][/TD][TD][/TD][/TR][TR][TD]1[/TD][TD]Jay[/TD][TD]1-1[/TD][/TR][/TABLE]');
    });

    it("counts each table on its own, a cell's own colspan as that many, and prints nothing outside a table", () => {
        const out = flights('{{columns}}[XTABLE]{tr}{td=colspan:2}a{/td}{td}b{/td}{/tr}{tr}{td=colspan:{{columns}}}c{/td}{/tr}[/XTABLE][XTABLE]{tr}{td}a{/td}{/tr}{tr}{td=colspan:{{columns}}}c{/td}{/tr}[/XTABLE]');

        expect(out).toBe('[XTABLE]{tr}{td=colspan:2}a{/td}{td}b{/td}{/tr}{tr}{td=colspan:3}c{/td}{/tr}[/XTABLE][XTABLE]{tr}{td}a{/td}{/tr}{tr}{td=colspan:1}c{/td}{/tr}[/XTABLE]');
        expect(fillColumns('no code here')).toBe('no code here');
    });

    it('is not something a trooper name can write', () => {
        const sample = sampleContext();
        const text = render('[XTABLE]{{#troopers}}{tr}{td}{{name}}{/td}{/tr}{{/troopers}}[/XTABLE]', { ...sample, troopers: [{ ...sample.troopers[0], name: 'x{{columns}}\uE000columns\uE000' }] }).text;

        expect(text).not.toMatch(/\{td\}x1/);
    });
});

describe('{{group_bar}}, a coloured bar above each fireteam or flight (18DEC26)', () => {
    const rows = [
        { n: '1-1', name: 'Carson.J', group: 'Alpha', group_start: true, group_bar: groupBar({ name: 'Alpha', index: 0 }) },
        { n: '1-2', name: 'Baxter.CJ', group: 'Alpha', group_start: false, group_bar: '' },
        { n: '2-1', name: 'Monzon.E', group: 'Bravo', group_start: true, group_bar: groupBar({ name: 'Bravo', index: 1 }) },
    ];
    const post = (template) => render(template, { ...sampleContext(), troopers: rows.map((row) => ({ ...sampleContext().troopers[0], ...row })) }).text;

    it('spans an [XTABLE] on a dark band, each group in its own colour', () => {
        expect(post('[XTABLE]{tr}{th}#{/th}{th}Name{/th}{th}RC{/th}{/tr}{{#troopers}}{{group_bar}}{tr}{td}{{n}}{/td}{td}{{name}}{/td}{td}-{/td}{/tr}{{/troopers}}[/XTABLE]')).toBe(
            '[XTABLE]{tr}{th}#{/th}{th}Name{/th}{th}RC{/th}{/tr}' +
                '{tr}{td=colspan:3|bcolor:#2a2a2a}[B][COLOR=rgb(97, 189, 109)]Alpha[/COLOR][/B]{/td}{/tr}{tr}{td}1-1{/td}{td}Carson.J{/td}{td}-{/td}{/tr}{tr}{td}1-2{/td}{td}Baxter.CJ{/td}{td}-{/td}{/tr}' +
                '{tr}{td=colspan:3|bcolor:#2a2a2a}[B][COLOR=rgb(61, 142, 185)]Bravo[/COLOR][/B]{/td}{/tr}{tr}{td}2-1{/td}{td}Monzon.E{/td}{td}-{/td}{/tr}[/XTABLE]',
        );
    });

    it('fills a plain [TABLE] bar with empty cells, and prints a bold line outside a table', () => {
        expect(post('[TABLE][TR][TH]#[/TH][TH]Name[/TH][/TR]{{#troopers}}{{group_bar}}[TR][TD]{{n}}[/TD][TD]{{name}}[/TD][/TR]{{/troopers}}[/TABLE]')).toContain('[tr][td][B][COLOR=rgb(97, 189, 109)]Alpha[/COLOR][/B][/td][td][/td][/tr][TR][TD]1-1[/TD]');
        expect(post('{{#troopers}}{{group_bar}}{{name}}\n{{/troopers}}')).toBe('[B][COLOR=rgb(97, 189, 109)]Alpha[/COLOR][/B]\nCarson.J\nBaxter.CJ\n[B][COLOR=rgb(61, 142, 185)]Bravo[/COLOR][/B]\nMonzon.E\n');
    });

    it('cannot be written by a name, nor by a value that is not the mark', () => {
        const forged = `x${groupBar({ name: 'Evil', index: 0 })}`;
        const text = render('{{#troopers}}{{name}}|{{group_bar}}{{/troopers}}', { ...sampleContext(), troopers: [{ ...sampleContext().troopers[0], name: forged, group_bar: 'plain text' }] }).text;

        expect(text).toBe('xbar:0:Evil|');
    });
});
