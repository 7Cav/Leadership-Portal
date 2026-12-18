import { describe, expect, it } from 'vitest';
import { NO_NICKNAME } from '../bbcode';
import { rollcallContext, rollcallPost } from '../rollcallBbcode';

const t = (id, name, rollcall, status, rankShort = 'PFC') => ({ id, cavId: 1000 + id, rank: 'Long Rank Title', rankShort, name, displayName: `${rankShort} ${name ?? `#${1000 + id}`}`, rollcall, status, source: null, priorStatus: null });
const SECTION = { id: 5, designation: '2/1/A/1-7', name: '2nd Section', platoon: '1/A/1-7' };
const WEEK = { start: '2026-10-03T00:00:00+00:00', closes: '2026-10-09T23:59:00+00:00' };
const TROOPERS = [
    t(1, 'Vasquez.R', 'will_attend', 'present', 'SGT'),
    t(2, 'Okafor.T', 'cannot_attend', 'missed'),
    t(3, 'Kowalczyk.P', 'cannot_attend', 'makeup'),
    t(4, 'Reyes.M', 'makeup_requested', 'excused', 'PVT'),
    t(5, 'Doyle.A', 'unsigned', null, 'PVT'),
    t(6, 'Tanaka.H', 'unsigned', 'loa'),
];
const input = (troopers = TROOPERS) => ({ section: SECTION, week: WEEK, troopers });
const resolved = (body, version = 3) => ({ state: 'resolved', companyId: 1, versionId: 30, version, body });

describe('rollcallContext (3.11)', () => {
    const context = rollcallContext(input());

    it('describes the section and the week in forum convention', () => {
        expect(context).toMatchObject({ unit: '2/1/A/1-7', unit_name: '2nd Section', week: '03Oct26 to 09Oct26', week_start: '03Oct26', week_end: '09Oct26' });
    });

    it("prints the section's nickname, its own or its platoon's as the server resolved it, and nothing without one (C/ACD feedback)", () => {
        expect(context.nickname).toBe('');
        const named = rollcallPost(resolved('{{unit}}{{#nickname}} "{{nickname}}"{{/nickname}}'), { ...input(), section: { ...SECTION, label: 'Jaegers' } });

        expect(named).toMatchObject({ state: 'ready', text: '2/1/A/1-7 "Jaegers"' });
        expect(rollcallPost(resolved('{{unit}}{{#nickname}} "{{nickname}}"{{/nickname}}'), input())).toMatchObject({ text: '2/1/A/1-7' });
    });

    it('marks an empty nickname in the preview only; the copied post prints nothing there (07DEC26)', () => {
        const post = rollcallPost(resolved('{{unit}} {{nickname}}'), input());

        expect(post.text).toBe('2/1/A/1-7 ');
        expect(post.preview).toBe(`2/1/A/1-7 ${NO_NICKNAME}`);
        expect(rollcallPost(resolved('{{nickname}}'), { ...input(), section: { ...SECTION, label: 'Jaegers' } })).toMatchObject({ text: 'Jaegers', preview: 'Jaegers' });
    });

    it("links each trooper to their milpac page, and leaves out an address that is not a plain https one (C/ACD feedback)", () => {
        const troopers = [
            { ...t(1, 'Vasquez.R', 'will_attend', 'present', 'SGT'), milpacUrl: 'https://7cav.us/rosters/profile/1001/' },
            { ...t(2, 'Okafor.T', 'unsigned', null), milpacUrl: 'javascript:alert(1)' },
            { ...t(3, 'Reyes.M', 'unsigned', null), milpacUrl: 'https://7cav.us/x]y' },
        ];
        const out = rollcallPost(resolved('{{#troopers}}{{#milpac_url}}[url={{milpac_url}}]{{/milpac_url}}{{display_name}}{{#milpac_url}}[/url]{{/milpac_url}}\n{{/troopers}}'), input(troopers));

        expect(out.text).toContain('[url=https://7cav.us/rosters/profile/1001/]SGT Vasquez.R[/url]');
        expect(out.text).toContain('\nPFC Okafor.T\n');
        expect(out.text).not.toContain('javascript');
        expect(out.text).not.toContain('x]y');
    });

    it('links each name to the milpac page with {{name_link}}, and leaves a name without a safe address unlinked', () => {
        const troopers = [
            { ...t(1, 'Vasquez.R', 'unsigned', null, 'SGT'), milpacUrl: 'https://7cav.us/rosters/profile/1001/' },
            { ...t(2, 'Okafor.T', 'unsigned', null), milpacUrl: 'javascript:alert(1)' },
            { ...t(3, 'Reyes.M', 'unsigned', null), milpacUrl: null },
        ];
        const out = rollcallPost(resolved('{{#troopers}}{{rank_short}} {{name_link}}\n{{/troopers}}'), input(troopers));

        expect(out.text).toContain('SGT [url=https://7cav.us/rosters/profile/1001/]Vasquez.R[/url]\n');
        expect(out.text).toContain('PFC Okafor.T\n');
        expect(out.text).toContain(' Reyes.M\n');
        expect(out.text).not.toContain('javascript');
    });

    it('prints the training date in the post date form and the topic as set, empty when the week has neither (#703)', () => {
        const training = rollcallContext({ ...input(), training: { date: '2026-10-07T23:00:00Z', topic: 'Land navigation: map and compass' } });

        expect(training).toMatchObject({ training_date: 'Wed 07Oct26 2300Z', training_topic: 'Land navigation: map and compass' });
        expect(context).toMatchObject({ training_date: '', training_topic: '' });
        expect(rollcallContext({ ...input(), training: { date: null, topic: '  ' } })).toMatchObject({ training_date: '', training_topic: '' });
    });

    it('numbers the troopers by rank, senior first, then name, and takes names from the synced username', () => {
        expect(context.troopers.map((row) => [row.n, row.name])).toEqual([['1', 'Vasquez.R'], ['2', 'Kowalczyk.P'], ['3', 'Okafor.T'], ['4', 'Tanaka.H'], ['5', 'Doyle.A'], ['6', 'Reyes.M']]);
        expect(context.troopers[0]).toMatchObject({ rank: 'Long Rank Title', rank_short: 'SGT', display_name: 'SGT Vasquez.R' });
    });

    it('turns each practice status into its flag and word, LOA from the leave rather than a choice', () => {
        const by = Object.fromEntries(context.troopers.map((row) => [row.name, row]));

        expect(by['Vasquez.R']).toMatchObject({ sp: 'Yes', sp_present: true, sp_unmarked: false });
        expect(by['Okafor.T']).toMatchObject({ sp: 'No', sp_missed: true });
        expect(by['Kowalczyk.P']).toMatchObject({ sp: 'MU', sp_makeup: true });
        expect(by['Reyes.M']).toMatchObject({ sp: 'EX', sp_excused: true, sp_attached: false });
        expect(by['Doyle.A']).toMatchObject({ sp: '', sp_unmarked: true });
        expect(by['Tanaka.H']).toMatchObject({ sp: 'LOA', sp_loa: true });
    });

    it('writes LOA for a trooper whose leave covers the week, even with no stored mark or with one (3.4)', () => {
        const rows = rollcallContext(input([
            { ...t(7, 'Ito.K', 'unsigned', null), loa: { state: 'covered' } },
            { ...t(8, 'Diaz.L', 'will_attend', 'present'), loa: { state: 'covered' } },
            { ...t(9, 'Park.J', 'unsigned', null), loa: { state: 'needs_review' } },
        ])).troopers;
        // The post orders the rows itself (same rank, then by last name), so they are read by name.
        const by = Object.fromEntries(rows.map((row) => [row.name, row]));

        expect(by['Ito.K']).toMatchObject({ sp: 'LOA', sp_loa: true, sp_unmarked: false });
        expect(by['Diaz.L']).toMatchObject({ sp: 'LOA', sp_loa: true, sp_present: false, rc: 'Yes' });
        expect(by['Park.J']).toMatchObject({ sp: '', sp_loa: false, sp_unmarked: true });
    });

    it('writes LOA on the roll call for a trooper on leave who has not signed, and keeps the answer of one who did', () => {
        const rows = rollcallContext(input([
            { ...t(7, 'Ito.K', 'unsigned', null), loa: { state: 'covered' } },
            { ...t(8, 'Diaz.L', 'cannot_attend', null), loa: { state: 'covered' } },
            t(9, 'Park.J', 'unsigned', null),
        ])).troopers;
        const by = Object.fromEntries(rows.map((row) => [row.name, row]));

        expect(by['Ito.K']).toMatchObject({ rc: 'LOA', rc_loa: true, rc_unsigned: false });
        expect(by['Diaz.L']).toMatchObject({ rc: 'No', rc_no: true, rc_loa: false });
        expect(by['Park.J']).toMatchObject({ rc: '', rc_loa: false, rc_unsigned: true });
    });

    it('does not count a trooper on leave as attended, even with a present mark on the page, so the post shows no tick (3.4)', () => {
        const troopers = [
            t(1, 'Vasquez.R', 'will_attend', 'present'),
            { ...t(2, 'Adams.P', 'unsigned', 'present'), loa: { state: 'covered' } },
        ];
        const out = rollcallPost(resolved('{{#troopers}}{{name}} {{#sp_present}}✓{{/sp_present}}{{#sp_loa}}LOA{{/sp_loa}}\n{{/troopers}}attended {{attended}}'), input(troopers));

        expect(rollcallContext(input(troopers)).attended).toBe('1');
        // Same rank, so by last name: Adams before Vasquez.
        expect(out.text).toBe('Adams.P LOA\nVasquez.R ✓\nattended 1');
    });

    it('renders the training date and topic in the copied post, and a section over either shows only when it is set (#703)', () => {
        const body = '[B]{{unit}} ROLL CALL[/B]\nTraining: {{training_date}} · Topic: {{training_topic}}{{^training_topic}}\nNo topic yet{{/training_topic}}';
        const set = rollcallPost(resolved(body), { ...input(), training: { date: '2026-10-07T23:00:00Z', topic: 'Land navigation' } });
        const unset = rollcallPost(resolved(body), input());

        expect(set.text).toBe('[B]2/1/A/1-7 ROLL CALL[/B]\nTraining: Wed 07Oct26 2300Z · Topic: Land navigation');
        expect(unset.text).toBe('[B]2/1/A/1-7 ROLL CALL[/B]\nTraining:  · Topic: \nNo topic yet');
    });

    it('turns each signature into its flag and word', () => {
        const by = Object.fromEntries(context.troopers.map((row) => [row.name, row]));

        expect(by['Vasquez.R']).toMatchObject({ rc: 'Yes', rc_yes: true, rc_unsigned: false });
        expect(by['Okafor.T']).toMatchObject({ rc: 'No', rc_no: true });
        expect(by['Doyle.A']).toMatchObject({ rc: '', rc_unsigned: true });
        expect(by['Reyes.M']).toMatchObject({ rc: 'MU', rc_makeup_requested: true, rc_unsigned: false, rc_yes: false });
    });

    it('counts who signed as will attend and who attended, a make-up complete included', () => {
        expect(context).toMatchObject({ count: '6', signed: '1', attended: '2' });
    });

    it('lists everyone at the practice for {{sp_attendance}} by rank: troopers marked Attended and the guests, no make-ups done elsewhere (18DEC26)', () => {
        const troopers = [
            t(1, 'Vasquez.R', 'will_attend', 'present', 'CPL'),
            t(2, 'Okafor.T', 'cannot_attend', 'missed'),
            t(3, 'Kowalczyk.P', 'cannot_attend', 'makeup', 'SGT'),
            t(4, 'Abbott.J', 'will_attend', 'present', 'PVT'),
            t(5, 'Brandt.K', 'will_attend', 'present', 'PVT'),
            { ...t(6, 'Tanaka.H', 'will_attend', 'present'), loa: { covers: true, state: 'covered' } },
        ];
        const guests = [
            { trooperId: 40, name: 'Hale.S', displayName: 'SSG Hale.S', rank: 'SSG', section: '1/1/A/1-7', source: 'capture' },
            { trooperId: 41, name: 'Mo[b]y.D', displayName: 'PFC Mo[b]y.D', rank: 'PFC', section: '3/1/A/1-7', source: 'manual' },
            { trooperId: 1, name: 'Vasquez.R', displayName: 'CPL Vasquez.R', rank: 'CPL', section: '2/1/A/1-7', source: 'staff' },
        ];
        const body = '{{#sp_attendance}}[b]Attended SP[/b]\n{{sp_attendance}}{{/sp_attendance}}{{^sp_attendance}}Nobody attended.{{/sp_attendance}}';
        const out = rollcallPost(resolved(body), { ...input(troopers), guests });

        expect(out.text).toBe('[b]Attended SP[/b]\nSSG Hale.S\nCPL Vasquez.R\nPFC Mo[\u200Bb\uFF3Dy.D\nPVT Abbott.J\nPVT Brandt.K');
        expect(rollcallPost(resolved('{{sp_attendance|upper}}'), input(troopers)).text).toBe('CPL VASQUEZ.R\nPVT ABBOTT.J\nPVT BRANDT.K');
        expect(rollcallPost(resolved(body), input([t(2, 'Okafor.T', 'cannot_attend', 'missed')])).text).toBe('Nobody attended.');
    });

    it("prints each trooper's own live Signed RC and Attended SP image addresses, and nothing when the server sent none (#641)", () => {
        const resultImages = { rc: 'https://portal.7cav.us/rollcall-images/tok/2026-10-03/rc/', sp: 'https://portal.7cav.us/rollcall-images/tok/2026-10-03/sp/' };
        const two = [TROOPERS[0], TROOPERS[1]];
        const body = resolved('{{#troopers}}{{name}} [IMG]{{rc_image}}[/IMG] [IMG]{{sp_image}}[/IMG]\n{{/troopers}}');

        expect(rollcallPost(body, { ...input(two), resultImages }).text).toBe(
            `Vasquez.R [IMG]${resultImages.rc}1.png[/IMG] [IMG]${resultImages.sp}1.png[/IMG]\n` + `Okafor.T [IMG]${resultImages.rc}2.png[/IMG] [IMG]${resultImages.sp}2.png[/IMG]\n`,
        );
        expect(rollcallPost(body, input(two)).text).toBe('Vasquez.R  \nOkafor.T  \n');
        expect(rollcallPost(resolved('{{#troopers}}{{#rc_image}}image{{/rc_image}}{{^rc_image}}none{{/rc_image}}{{/troopers}}'), input([TROOPERS[0]])).text).toBe('none');
    });

    it('prints an automatic Excused on the halves nobody recorded, and what a leader recorded on the rest (2026-10-30)', () => {
        const rows = rollcallContext(input([
            { ...t(7, 'Ito.K', 'unsigned', null), excused: 'transfer' },
            { ...t(8, 'Diaz.L', 'will_attend', 'present'), excused: 'recruit' },
            { ...t(9, 'Park.J', 'excused', 'excused') },
        ])).troopers;
        const by = Object.fromEntries(rows.map((row) => [row.name, row]));

        expect(by['Ito.K']).toMatchObject({ rc: 'EX', rc_excused: true, rc_unsigned: false, sp: 'EX', sp_excused: true, sp_unmarked: false });
        expect(by['Diaz.L']).toMatchObject({ rc: 'Yes', rc_excused: false, sp: 'Yes', sp_excused: false });
        expect(by['Park.J']).toMatchObject({ rc: 'EX', rc_excused: true, sp: 'EX', sp_excused: true });
    });

    it('fills the starter row with the new marks: make-up requested and excused', () => {
        const starter = '{{#troopers}}{{name}}:{{#rc_yes}}✓{{/rc_yes}}{{#rc_no}}✗{{/rc_no}}{{#rc_makeup_requested}}MU{{/rc_makeup_requested}}{{#rc_excused}}EX{{/rc_excused}}{{#rc_unsigned}}-{{/rc_unsigned}}|{{#sp_present}}✓{{/sp_present}}{{#sp_missed}}✗{{/sp_missed}}{{#sp_excused}}EX{{/sp_excused}}{{#sp_makeup}}MU{{/sp_makeup}}{{#sp_loa}}LOA{{/sp_loa}}{{#sp_unmarked}}-{{/sp_unmarked}}\n{{/troopers}}';
        const out = rollcallPost(resolved(starter), input([
            t(1, 'Adams.P', 'makeup_requested', 'makeup'),
            t(2, 'Baker.Q', 'cannot_attend', 'excused'),
        ]));

        expect(out.text).toBe('Adams.P:MU|MU\nBaker.Q:✗|EX\n');
    });

    it('gives each trooper their skill badge for {{qualification}} and {{qualification_name}}, the image only when it is on 7cav.us', () => {
        const row = (qualification) => rollcallContext(input([{ ...t(1, 'Forrest.D', 'unsigned', null), qualification }])).troopers[0];
        const wings = 'https://7cav.us/data/roster_awards/0/12.jpg?1741376797';

        expect(row({ name: 'Army Aviator Badge', imageUrl: wings })).toMatchObject({ qualification: wings, qualification_name: 'Army Aviator Badge' });
        expect(row({ name: 'Army Aviator Badge', imageUrl: 'https://example.com/wings.png' })).toMatchObject({ qualification: '', qualification_name: 'Army Aviator Badge' });
        expect(row({ name: 'Cavalry Spurs', imageUrl: null })).toMatchObject({ qualification: '', qualification_name: 'Cavalry Spurs' });
        expect(row(null)).toMatchObject({ qualification: '', qualification_name: '' });
        expect(row(undefined)).toMatchObject({ qualification: '', qualification_name: '' });

        const post = rollcallPost(
            resolved('{{#troopers}}{{#qualification}}[IMG]{{qualification}}[/IMG]{{/qualification}}{{^qualification}}-{{/qualification}} {{name}}\n{{/troopers}}'),
            input([{ ...t(1, 'Forrest.D', 'unsigned', null), qualification: { name: 'Army Aviator Badge', imageUrl: wings } }, t(2, 'Abbasi.M', 'unsigned', null)]),
        );
        expect(post.text).toContain(`[IMG width="60px" height="auto"]${wings}[/IMG] Forrest.D`);
        expect(post.text).toContain('- Abbasi.M');
    });

    it('prints the airframe picked for each trooper as {{airframe}} and {{vehicle}}, and the column only where the section has a list (17DEC26)', () => {
        const template = resolved('{{#airframes_shown}}[TH]{{airframe_label}}[/TH]\n{{/airframes_shown}}{{#troopers}}{{name}}{{#airframes_shown}} {{#airframe}}{{airframe}}{{/airframe}}{{^airframe}}-{{/airframe}}/{{vehicle}}{{/airframes_shown}}\n{{/troopers}}');
        const troopers = [{ ...t(1, 'Lindalen.S', 'unsigned', null), airframe: 'F-15E' }, t(2, 'Skinner.C', 'unsigned', null)];

        expect(rollcallPost(template, { ...input(troopers), airframes: { kind: 'airframe', label: 'Airframe', options: ['F-15E'] } }).text).toBe('[TH]Airframe[/TH]\nLindalen.S F-15E/F-15E\nSkinner.C -/\n');
        expect(rollcallPost(template, input(troopers)).text).toBe('Lindalen.S\nSkinner.C\n');
        expect(rollcallContext({ ...input(troopers), airframes: { kind: 'vehicle', label: 'Vehicle', options: [] } })).toMatchObject({ airframes_shown: true, airframe_label: 'Vehicle' });
        // A name is printed inert, so it can never open a BBCode tag.
        expect(rollcallPost(resolved('{{#troopers}}{{airframe}}{{/troopers}}'), input([{ ...t(1, 'Lindalen.S', 'unsigned', null), airframe: '[b]F-15E' }])).text).not.toContain('[b]');
    });

    it('prints each trooper\'s aviator callsign as {{wings_callsign}}, inert, and empty without one (17DEC26)', () => {
        const template = resolved('{{#troopers}}{{name}} {{#wings_callsign}}{{wings_callsign}}{{/wings_callsign}}{{^wings_callsign}}-{{/wings_callsign}}\n{{/troopers}}');
        const troopers = [{ ...t(1, 'Lindalen.S', 'unsigned', null), wingsCallsign: 'Viper' }, t(2, 'Skinner.C', 'unsigned', null)];

        expect(rollcallPost(template, input(troopers)).text).toBe('Lindalen.S Viper\nSkinner.C -\n');
        expect(rollcallPost(resolved('{{#troopers}}{{wings_callsign}}{{/troopers}}'), input([{ ...t(1, 'Lindalen.S', 'unsigned', null), wingsCallsign: '[b]Viper' }])).text).not.toContain('[b]');
    });

    it('shows the skill badge 60px wide when its [IMG] gives no width, and keeps a width the template gives', () => {
        const wings = 'https://7cav.us/data/roster_awards/0/12.jpg?1741376797';
        const troopers = [{ ...t(1, 'Forrest.D', 'unsigned', null), qualification: { name: 'Army Aviator Badge', imageUrl: wings } }, t(2, 'Abbasi.M', 'unsigned', null)];
        const post = (template) => rollcallPost(resolved(`{{#troopers}}${template}|\n{{/troopers}}`), input(troopers)).text;

        // The trooper without a badge gets nothing, as before: the empty image is left out.
        expect(post('[img]{{qualification}}[/img]').split('\n').sort()).toEqual(['', `[img width="60px" height="auto"]${wings}[/img]|`, '|']);
        expect(post('[IMG]{{qualification}}[/IMG]')).toContain(`[IMG width="60px" height="auto"]${wings}[/IMG]`);
        expect(post('[img width="40px" height="auto"]{{qualification}}[/img]')).toContain(`[img width="40px" height="auto"]${wings}[/img]|`);
        expect(post('[img width="40px" height="auto"]{{qualification}}[/img]')).not.toContain('60px');
        // Another image keeps the size the forum gives it.
        expect(post('[img]{{rank_icon}}[/img]{{qualification_name}}')).not.toContain('60px');
    });

    it('gives each trooper their rank insignia for {{rank_icon}}, only an https URL on 7cav.us, else empty', () => {
        const icon = (rankIcon) => rollcallContext(input([{ ...t(1, 'Vasquez.R', 'unsigned', null), rankIcon }])).troopers[0].rank_icon;

        expect(icon('https://7cav.us/data/roster_ranks/0/12.jpg')).toBe('https://7cav.us/data/roster_ranks/0/12.jpg');
        // The forum serves rank images with a numeric cache-busting query.
        expect(icon('https://7cav.us/data/roster_ranks/0/22.jpg?1741376831')).toBe('https://7cav.us/data/roster_ranks/0/22.jpg?1741376831');
        expect(icon('https://7cav.us/data/roster_ranks/0/22.jpg?x=1')).toBe('');
        // It is written into an [IMG] tag: another host, a closing tag or nothing at all prints nothing.
        expect(icon(null)).toBe('');
        expect(icon(undefined)).toBe('');
        expect(icon('http://7cav.us/data/roster_ranks/0/12.jpg')).toBe('');
        expect(icon('https://example.com/12.jpg')).toBe('');
        expect(icon('https://7cav.us/12.jpg[/IMG][URL=https://example.com]x[/URL]')).toBe('');
    });

    it('gives each trooper the width that shows their insignia at the same weight as every other rank, empty with no insignia', () => {
        const width = (rankIcon) => rollcallContext(input([{ ...t(1, 'Vasquez.R', 'unsigned', null), rankIcon }])).troopers[0].rank_icon_width;
        const rank = (n) => `https://7cav.us/data/roster_ranks/0/${n}.jpg?1741376831`;

        expect(width(rank(10))).toBe('5px'); // First Lieutenant: a solid bar
        expect(width(rank(29))).toBe('5px'); // Chief Warrant Officer 2
        expect(width(rank(18))).toBe('11px'); // Sergeant
        expect(width(rank(12))).toBe('8px'); // Command Sergeant Major
        expect(width(rank(22))).toBe('17px'); // Private
        expect(width(rank(1))).toBe('18px'); // General of the Army: as wide as the square allows
        // An image on 7cav.us that is not a rank insignia it knows: the square's size.
        expect(width('https://7cav.us/data/roster_ranks/0/99.jpg')).toBe('18px');
        expect(width('https://7cav.us/styles/7cav/xenforo/cav_logo.png')).toBe('18px');
        // No insignia, or one refused: no width, so {{#rank_icon_width}} is not set either.
        expect(width(null)).toBe('');
        expect(width('https://example.com/data/roster_ranks/0/18.jpg')).toBe('');
    });

    it('names a trooper whose username has not synced by milpac id', () => {
        expect(rollcallContext(input([t(1, null, 'unsigned', null)])).troopers[0]).toMatchObject({ name: '#1001' });
    });
});

describe('rollcallPost (3.11)', () => {
    it("sizes each insignia in the starter template's [IMG] tag", () => {
        const starter = '{{#troopers}}{{#rank_icon}}[IMG width="{{rank_icon_width}}" height="auto"]{{rank_icon}}[/IMG] {{/rank_icon}}{{name}};{{/troopers}}';
        const troopers = [{ ...t(1, 'Vasquez.R', 'unsigned', null, 'SGT'), rankIcon: 'https://7cav.us/data/roster_ranks/0/10.jpg' }, t(2, 'Okafor.T', 'unsigned', null)];

        expect(rollcallPost(resolved(starter), input(troopers)).text).toBe('[IMG width="5px" height="auto"]https://7cav.us/data/roster_ranks/0/10.jpg[/IMG] Vasquez.R;Okafor.T;');
    });

    it('renders the active template with the current marks and says which version it came from', () => {
        const post = rollcallPost(resolved('[b]{{unit}}[/b] {{signed}}/{{count}}\n{{#troopers}}{{name}}={{#sp_missed}}No{{/sp_missed}}{{^sp_missed}}ok{{/sp_missed}};{{/troopers}}'), input());

        const text = '[b]2/1/A/1-7[/b] 1/6\nVasquez.R=ok;Kowalczyk.P=ok;Okafor.T=No;Tanaka.H=ok;Doyle.A=ok;Reyes.M=ok;';
        expect(post).toEqual({ state: 'ready', version: 3, text, preview: text });
    });

    it('follows the marks: the same template gives a different post after a toggle', () => {
        const template = resolved('{{attended}}');
        const before = rollcallPost(template, input());
        const after = rollcallPost(template, input(TROOPERS.map((row) => (row.id === 2 ? { ...row, status: 'present' } : row))));

        expect([before.text, after.text]).toEqual(['2', '3']);
    });

    it('follows the template: a new version changes the post for the same marks', () => {
        expect(rollcallPost(resolved('one {{unit}}', 1), input()).text).toBe('one 2/1/A/1-7');
        expect(rollcallPost(resolved('two {{unit}}', 2), input())).toMatchObject({ text: 'two 2/1/A/1-7', version: 2 });
    });

    it('keeps forum markup in a name from opening a tag', () => {
        const out = rollcallPost(resolved('{{#troopers}}{{name}}{{/troopers}}'), input([t(1, '[/b][url]x[/url]', 'unsigned', null)]));

        expect(out.text).toBe('[\u200B/b\uFF3D[\u200Burl\uFF3Dx[\u200B/url\uFF3D');
    });

    it('says a company without a template has none, and writes no post of its own', () => {
        const post = rollcallPost({ state: 'no_active_template', companyId: 1, versionId: null, version: null, body: null }, input());

        expect(post).toMatchObject({ state: 'none' });
        expect(post.message).toContain('no roll call template');
    });

    it('says a section that sits under no company has no template to render from', () => {
        expect(rollcallPost({ state: 'no_owning_company', companyId: null, versionId: null, version: null, body: null }, input()).message).toContain('does not sit under a company');
    });

    it('treats a missing template prop as no template', () => {
        expect(rollcallPost(null, input())).toMatchObject({ state: 'none' });
    });

    it('reports a stored template that no longer renders, with the reason, instead of broken BBCode', () => {
        const post = rollcallPost(resolved('{{#troopers}}{{name}}', 4), input());

        expect(post.state).toBe('invalid');
        expect(post.message).toContain('version 4');
        expect(post.message).toContain('never closed');
    });

    it('renders an empty section from the template\'s own empty text', () => {
        expect(rollcallPost(resolved('{{#troopers}}{{name}}{{/troopers}}{{^troopers}}nobody{{/troopers}}'), input([])).text).toBe('nobody');
    });
});

describe('rollcallContext roles and order (the owner, 2026-10-16)', () => {
    const r = (id, name, rankShort, role = null, fireteamLeaderId = null, leadsFireteam = role === 'ftl') => ({
        ...t(id, name, 'will_attend', 'present', rankShort),
        role,
        fireteamLeaderId,
        leadsFireteam,
    });
    const SQUAD = [
        r(1, 'Able.A', 'PVT'),
        r(2, 'Ftl.B', 'CPL', 'ftl'),
        r(3, 'Asl.C', 'CPL', 'asl'),
        r(4, 'Member.D', 'SPC', null, 2),
        r(5, 'Sl.E', 'SGT', 'sl'),
        r(6, 'Senior.F', 'SGT'),
    ];
    const context = (fireteams, troopers = SQUAD) => rollcallContext({ ...input(troopers), fireteams });
    const rows = (fireteams) => context(fireteams).troopers;

    it('lists the SL, then the ASL, then everyone by rank, and names only the SL and ASL while FTLs are hidden', () => {
        expect(rows().map((row) => [row.n, row.name, row.role])).toEqual([
            ['1', 'Sl.E', 'Section Leader'], ['2', 'Asl.C', 'Assistant Section Leader'], ['3', 'Senior.F', ''], ['4', 'Ftl.B', ''], ['5', 'Member.D', ''], ['6', 'Able.A', ''],
        ]);
        expect(rows({ show: false, order: 'by_fireteam' }).map((row) => row.name)).toEqual(rows().map((row) => row.name));
        expect(context().fireteams_shown).toBe(false);
    });

    it('puts every FTL above the rest and names their fireteam, once the section shows them', () => {
        expect(rows({ show: true, order: 'leaders_first' }).map((row) => [row.name, row.role])).toEqual([
            ['Sl.E', 'Section Leader'], ['Asl.C', 'Assistant Section Leader'], ['Ftl.B', 'FTL Alpha'], ['Senior.F', ''], ['Member.D', ''], ['Able.A', ''],
        ]);
        expect(context({ show: true }).fireteams_shown).toBe(true);
    });

    it('puts each FTL directly above their fireteam, troopers in no fireteam last, with the by-fireteam order', () => {
        expect(rows({ show: true, order: 'by_fireteam' }).map((row) => row.name)).toEqual(['Sl.E', 'Asl.C', 'Ftl.B', 'Member.D', 'Senior.F', 'Able.A']);
    });

    it('names each fireteam for its group bar, starting a group at its leader only in the by-fireteam order (18DEC26)', () => {
        const byTeam = rows({ show: true, order: 'by_fireteam' });
        expect(byTeam.map((row) => [row.name, row.group, row.group_start, row.group_bar !== ''])).toEqual([
            ['Sl.E', '', false, false], ['Asl.C', '', false, false], ['Ftl.B', 'Alpha', true, true], ['Member.D', 'Alpha', false, false], ['Senior.F', '', false, false], ['Able.A', '', false, false],
        ]);
        expect(rows({ show: true, order: 'leaders_first' }).some((row) => row.group_start || row.group_bar)).toBe(false);
        expect(rows().every((row) => row.group === '')).toBe(true);
    });

    it("names an SL or ASL who leads a fireteam by both, the SL's fireteam first, in the WW2 alphabet for B/ACD", () => {
        const squad = SQUAD.map((row) => (row.role === 'sl' || row.role === 'asl' ? { ...row, leadsFireteam: true } : row));

        expect(context({ show: true }, squad).troopers.slice(0, 3).map((row) => row.role)).toEqual([
            'Section Leader (FTL Alpha)', 'Assistant Section Leader (FTL Bravo)', 'FTL Charlie',
        ]);
        expect(context({ show: true, alphabet: 'ww2' }, squad).troopers.slice(0, 3).map((row) => row.role)).toEqual([
            'Section Leader (FTL Able)', 'Assistant Section Leader (FTL Baker)', 'FTL Charlie',
        ]);
    });

    it('sets fireteams_shown only when FTLs are shown and the section has one, so a forced-on policy with no FTL prints nothing', () => {
        const noFtl = SQUAD.filter((row) => row.role !== 'ftl');

        expect(context({ show: true }, noFtl).fireteams_shown).toBe(false);
        expect(context({ show: false }).fireteams_shown).toBe(false);
        expect(context({ show: true }).fireteams_shown).toBe(true);
    });

    it('sets the role flags: SL and ASL always, FTL only while shown', () => {
        const by = (fireteams) => Object.fromEntries(rows(fireteams).map((row) => [row.name, [row.is_sl, row.is_asl, row.is_ftl]]));

        expect(by({ show: true })).toMatchObject({ 'Sl.E': [true, false, false], 'Asl.C': [false, true, false], 'Ftl.B': [false, false, true], 'Able.A': [false, false, false] });
        expect(by({ show: false })['Ftl.B']).toEqual([false, false, false]);
    });

    it('prints the roles through a template, numbering the rows in the new order', () => {
        const body = '{{#fireteams_shown}}Teams:{{/fireteams_shown}}{{#troopers}}{{n}}.{{#role}}({{role}}){{/role}}{{name}}{{#is_ftl}}*{{/is_ftl}} {{/troopers}}';
        const out = rollcallPost(resolved(body), { ...input(SQUAD), fireteams: { show: true, order: 'by_fireteam' } });

        expect(out.text).toBe('Teams:1.(Section Leader)Sl.E 2.(Assistant Section Leader)Asl.C 3.(FTL Alpha)Ftl.B* 4.Member.D 5.Senior.F 6.Able.A ');
    });
});

describe('flights in the post (17DEC26)', () => {
    const seat = (row, flight, seatNo, role = null) => ({ ...row, flight, seat: seatNo, role });
    const FLIGHT = [
        seat(t(1, 'Pvt.A', 'will_attend', 'present', 'PVT'), 2, 2),
        seat(t(2, 'Sl.B', 'will_attend', 'present', 'SSG'), 1, 1, 'sl'),
        seat(t(3, 'Wing.D', 'will_attend', 'present', 'CPL'), 1, 2),
        seat(t(4, 'Lead.E', 'will_attend', 'present', 'SPC'), 2, 1),
        seat(t(5, 'Spare.F', 'will_attend', 'present', 'PFC'), null, null),
    ];
    const ctx = (fireteams) => rollcallContext({ ...input(FLIGHT), fireteams: { flights: true, ...fireteams } });

    it('prints each seat, the flight number, the lead and the first of each flight, listed by flight', () => {
        const context = ctx({ show: true, order: 'by_fireteam' });

        expect(context.flights_shown).toBe(true);
        // The Role column a template writes for fireteams lists the flight leads, and the row number is the seat.
        expect(context.fireteams_shown).toBe(true);
        expect(context.troopers.map((row) => [row.name, row.n, row.flight, row.flight_number, row.is_flight_lead, row.flight_start, row.role])).toEqual([
            ['Sl.B', '1-1', '1-1', '1', true, true, 'Section Leader (Flight Lead)'],
            ['Wing.D', '1-2', '1-2', '1', false, false, ''],
            ['Lead.E', '2-1', '2-1', '2', true, true, 'Flight Lead'],
            ['Pvt.A', '2-2', '2-2', '2', false, false, ''],
            ['Spare.F', '-', '', '', false, false, ''],
        ]);
    });

    it('shows flights in a template written for fireteams, with no change to it (18DEC26)', () => {
        const body = '{{#fireteams_shown}}[Role]{{/fireteams_shown}}{{#troopers}}{{n}} {{name}}{{#fireteams_shown}} {{role}}{{/fireteams_shown}};{{/troopers}}';
        const out = rollcallPost(resolved(body), { ...input(FLIGHT), fireteams: { flights: true, show: true, order: 'by_fireteam' } });

        expect(out.text).toBe('[Role]1-1 Sl.B Section Leader (Flight Lead);1-2 Wing.D ;2-1 Lead.E Flight Lead;2-2 Pvt.A ;- Spare.F ;');
    });

    it('numbers the rows from 1 while the flights are hidden or nobody has a seat', () => {
        expect(ctx({ show: false }).troopers.map((row) => row.n)).toEqual(['1', '2', '3', '4', '5']);
        const empty = rollcallContext({ ...input(FLIGHT.map((trooper) => ({ ...trooper, flight: null, seat: null }))), fireteams: { flights: true, show: true, order: 'by_fireteam' } });
        expect(empty.troopers.map((row) => row.n)).toEqual(['1', '2', '3', '4', '5']);
        expect(empty.fireteams_shown).toBe(false);
    });

    it('prints no seat while flights are hidden, or in a section that groups by fireteams', () => {
        const hidden = ctx({ show: false });
        expect(hidden.flights_shown).toBe(false);
        expect(hidden.troopers.every((row) => row.flight === '' && !row.flight_start && !row.is_flight_lead)).toBe(true);

        const fireteams = rollcallContext({ ...input(FLIGHT), fireteams: { show: true, order: 'by_fireteam' } });
        expect(fireteams.flights_shown).toBe(false);
        expect(fireteams.troopers.every((row) => row.flight === '')).toBe(true);
    });

    it('names flight 1 Alpha and flight 2 Bravo for the group bar, a bar above each flight (18DEC26)', () => {
        const body = '[XTABLE]{tr}{th}#{/th}{th}Name{/th}{/tr}{{#troopers}}{{group_bar}}{tr}{td}{{n}}{/td}{td}{{name}}{/td}{/tr}{{/troopers}}[/XTABLE]';
        const out = rollcallPost(resolved(body), { ...input(FLIGHT), fireteams: { flights: true, show: true, order: 'by_fireteam' } });

        expect(ctx({ show: true, order: 'by_fireteam' }).troopers.map((row) => row.group)).toEqual(['Alpha', 'Alpha', 'Bravo', 'Bravo', '']);
        expect(out.text).toBe(
            '[XTABLE]{tr}{th}#{/th}{th}Name{/th}{/tr}{tr}{td=colspan:2|bcolor:#2a2a2a}[B][COLOR=rgb(97, 189, 109)]Alpha[/COLOR][/B]{/td}{/tr}{tr}{td}1-1{/td}{td}Sl.B{/td}{/tr}{tr}{td}1-2{/td}{td}Wing.D{/td}{/tr}' +
                '{tr}{td=colspan:2|bcolor:#2a2a2a}[B][COLOR=rgb(61, 142, 185)]Bravo[/COLOR][/B]{/td}{/tr}{tr}{td}2-1{/td}{td}Lead.E{/td}{/tr}{tr}{td}2-2{/td}{td}Pvt.A{/td}{/tr}{tr}{td}-{/td}{td}Spare.F{/td}{/tr}[/XTABLE]',
        );
    });

    it('breaks the table per flight through a template', () => {
        const body = '{{#troopers}}{{#flight_start}}[Flight {{flight_number}}]{{/flight_start}}{{flight}} {{name}};{{/troopers}}';
        const out = rollcallPost(resolved(body), { ...input(FLIGHT), fireteams: { flights: true, show: true, order: 'by_fireteam' } });

        expect(out.text).toBe('[Flight 1]1-1 Sl.B;1-2 Wing.D;[Flight 2]2-1 Lead.E;2-2 Pvt.A; Spare.F;');
    });
});

describe('the chain of command in the post', () => {
    const CHAIN = [
        { role: 'Section Leader', holders: [{ rank: 'Sergeant', name: 'Vasquez.R', url: 'https://7cav.us/rosters/profile?uniqueid=1001' }], acting: false },
        { role: 'Platoon Leader', holders: [], acting: false },
    ];

    it('takes the chain the server sent, and none when it sent nothing', () => {
        expect(rollcallContext({ ...input(), chainOfCommand: CHAIN }).coc).toEqual(CHAIN);
        expect(rollcallContext(input()).coc).toEqual([]);
    });

    it('prints it where the template puts {{coc}}', () => {
        const out = rollcallPost(resolved('[B]Chain of command[/B]\n{{coc}}'), { ...input(), chainOfCommand: CHAIN });

        expect(out.text).toBe('[B]Chain of command[/B]\nSection Leader: [url=https://7cav.us/rosters/profile?uniqueid=1001]Sergeant Vasquez.R[/url]\nPlatoon Leader: Vacant');
    });
});

describe("the week's calendar events in the post (#751)", () => {
    const EVENTS = [
        { name: 'SQUAD | Squad Saturday @1900Z', start: '2026-10-03T19:00:00Z', url: 'https://7cav.us/events/1064/' },
        { name: 'SQUAD | Warrior Wednesdays 2300 Zulu', start: '2026-10-07T23:00:00Z', url: null },
    ];

    it('takes the events the server sent, each with its name and start as the post writes a moment, and none when it sent nothing', () => {
        expect(rollcallContext({ ...input(), events: EVENTS }).events).toEqual([
            { event_name: 'SQUAD | Squad Saturday @1900Z', event_start: '03OCT26 1900Z (SAT)', event_url: 'https://7cav.us/events/1064/' },
            { event_name: 'SQUAD | Warrior Wednesdays 2300 Zulu', event_start: '07OCT26 2300Z (WED)', event_url: '' },
        ]);
        expect(rollcallContext(input()).events).toEqual([]);
    });

    it('prints them where the template puts {{events}}, and lays them out one by one in {{#events}}', () => {
        expect(rollcallPost(resolved('Events:\n{{events}}'), { ...input(), events: EVENTS }).text).toBe(
            'Events:\n03OCT26 1900Z (SAT): [url=https://7cav.us/events/1064/]SQUAD | Squad Saturday @1900Z[/url]\n07OCT26 2300Z (WED): SQUAD | Warrior Wednesdays 2300 Zulu',
        );
        expect(rollcallPost(resolved('{{#events}}[*]{{event_name}} at {{event_start}}{{/events}}{{^events}}None{{/events}}'), { ...input(), events: [] }).text).toBe('None');
    });

    it('prints classes apart: {{classes}} has those filed as classes, {{events}} the rest, FTXs and untyped ones included (14DEC26)', () => {
        const week = [
            { name: '[HLLV] Operation Tunnel Trap Tuesday', start: '2026-12-15T23:00:00Z', url: 'https://7cav.us/events/1/', kind: 'operation' },
            { name: 'VCTS | Basic Leadership Course [BLC]', start: '2026-12-16T02:00:00Z', url: 'https://7cav.us/events/2/', kind: 'class' },
            { name: '2-7 Battalion FTX', start: '2026-12-18T02:00:00Z', url: 'https://7cav.us/events/3/', kind: 'ftx' },
            { name: '[HLLV] Tagged only', start: '2026-12-18T20:00:00Z', url: null, kind: null },
        ];
        const context = rollcallContext({ ...input(), events: week });

        expect(context.events.map((event) => event.event_name)).toEqual(['[HLLV] Operation Tunnel Trap Tuesday', '2-7 Battalion FTX', '[HLLV] Tagged only']);
        expect(context.classes).toEqual([{ event_name: 'VCTS | Basic Leadership Course [BLC]', event_start: '16DEC26 0200Z (WED)', event_url: 'https://7cav.us/events/2/' }]);
        expect(rollcallPost(resolved('Classes this week\n{{classes}}'), { ...input(), events: week }).text).toBe(
            'Classes this week\n16DEC26 0200Z (WED): [url=https://7cav.us/events/2/]VCTS | Basic Leadership Course [\u200BBLC\uFF3D[/url]',
        );
        expect(rollcallContext(input()).classes).toEqual([]);
    });

    it('prints events and classes together in start order with {{events_and_classes}} (17DEC26)', () => {
        const week = [
            { name: '2-7 Battalion FTX', start: '2026-12-18T02:00:00Z', url: 'https://7cav.us/events/3/', kind: 'ftx' },
            { name: '[HLLV] Operation Tunnel Trap Tuesday', start: '2026-12-15T23:00:00Z', url: 'https://7cav.us/events/1/', kind: 'operation' },
            { name: 'VCTS | Basic Leadership Course', start: '2026-12-16T02:00:00Z', url: 'https://7cav.us/events/2/', kind: 'class' },
        ];
        const context = rollcallContext({ ...input(), events: week });

        expect(context.events_and_classes.map((event) => event.event_name)).toEqual(['[HLLV] Operation Tunnel Trap Tuesday', 'VCTS | Basic Leadership Course', '2-7 Battalion FTX']);
        expect(rollcallPost(resolved('This week\n{{events_and_classes}}'), { ...input(), events: week }).text).toBe(
            [
                'This week',
                '15DEC26 2300Z (TUE): [url=https://7cav.us/events/1/][HLLV\uFF3D Operation Tunnel Trap Tuesday[/url]'.replace('[HLLV', '[\u200BHLLV'),
                '16DEC26 0200Z (WED): [url=https://7cav.us/events/2/]VCTS | Basic Leadership Course[/url]',
                '18DEC26 0200Z (FRI): [url=https://7cav.us/events/3/]2-7 Battalion FTX[/url]',
            ].join('\n'),
        );
        expect(rollcallPost(resolved('{{#events_and_classes}}[*]{{event_name}}{{/events_and_classes}}{{^events_and_classes}}None{{/events_and_classes}}'), input()).text).toBe('None');
    });

    it('hands {{coc_levels}} the same chain as {{coc}}', () => {
        const chainOfCommand = [{ role: 'Section Leader', holders: [], acting: false, level: 'section' }];

        expect(rollcallPost(resolved('{{coc_levels}}'), { ...input(), chainOfCommand }).text).toBe('[b]Section Leadership:[/b]\nSection Leader: Vacant');
    });
});

describe('late signatures stay out of the post (0.9.0)', () => {
    it('writes the same post and context whether or not a signature was late', () => {
        const late = TROOPERS.map((trooper) => ({ ...trooper, rollcallSource: 'reply', lateSignedAt: '2026-10-11T03:12:00+00:00' }));
        const body = '{{#troopers}}{{name}} {{rc}} {{sp}}\n{{/troopers}}{{signed}} of {{count}}';

        expect(rollcallContext(input(late))).toEqual(rollcallContext(input()));
        expect(rollcallPost(resolved(body), input(late))).toEqual(rollcallPost(resolved(body), input()));
        expect(JSON.stringify(rollcallPost(resolved(body), input(late)))).not.toMatch(/late/i);
    });
});
