import { describe, expect, it } from 'vitest';
import { icsGrammar, icsLegend, icsSample, parseIcs, renderIcs } from '../icsTemplate';
import { codeLabel } from '../bbcode';

// The ICS message's codes as the server sends them (`IcsMessage::CODES`), shortened.
const CODES = { display_name: 'Short rank and username', unit: "The section's callsign", sender: 'You, the leader sending it', from_unit: 'Where they came from' };

describe('the ICS template language', () => {
    it('takes the known codes, with or without spaces inside the braces', () => {
        expect(parseIcs('Hello {{display_name}}, {{ unit }}.\n{{sender}}', CODES)).toEqual({ ok: true });
    });

    it("refuses an unknown code in the server's words, pointing at the first", () => {
        expect(parseIcs('Hi {{week}} and {{week}}', CODES)).toEqual({
            ok: false,
            error: 'There is no code {{week}}. Use one of: {{display_name}}, {{unit}}, {{sender}}, {{from_unit}}.',
            at: 3,
            length: 8,
        });
        expect(parseIcs('{{a}} {{b}}', CODES).error).toBe('There are no codes {{a}}, {{b}}. Use one of: {{display_name}}, {{unit}}, {{sender}}, {{from_unit}}.');
    });

    it('fills each code in, made inert so a value cannot open a tag', () => {
        expect(renderIcs('[b]{{display_name}}[/b] from {{from_unit}}', CODES, { display_name: 'PVT [b]Reyes.M', from_unit: '' })).toEqual({
            ok: true,
            text: '[b]PVT [​b］Reyes.M[/b] from ',
        });
    });

    it('prints the practice slot, the chain of command and the patch as the roll call does', () => {
        const codes = { ...CODES, sptime: 'Practice slot', coc: 'Chain', patch: 'Patch' };
        const values = {
            sptime: 'Thursdays 0200Z',
            coc: [
                { role: 'Section Leader', holders: [{ rank: 'Sergeant', name: 'Jay.JH', url: 'https://7cav.us/rosters/profile?uniqueid=1' }], acting: false },
                { role: 'Platoon Leader', holders: [], acting: false },
            ],
            patch: 'https://portal.example/patches/12.png',
        };

        expect(renderIcs('{{patch}}\nPractice: {{sptime}}\n{{coc}}', codes, values).text).toBe(
            '[img]https://portal.example/patches/12.png[/img]\nPractice: Thursdays 0200Z\nSection Leader: [url=https://7cav.us/rosters/profile?uniqueid=1]Sergeant Jay.JH[/url]\nPlatoon Leader: Vacant',
        );
        expect(renderIcs('{{patch}}{{sptime}}', codes, { patch: '', sptime: '' }).text).toBe('');
        expect(renderIcs('{{patch}}', codes, { patch: 'javascript:alert(1)' }).text).toBe('');
    });

    it('prints the chain of command by level for {{coc_levels}}, as the roll call does', () => {
        const codes = { ...CODES, coc_levels: 'Chain by level' };
        const coc_levels = [{ role: 'Section Leader', holders: [], acting: false, level: 'section' }];

        expect(renderIcs('{{coc_levels}}', codes, { coc_levels }).text).toBe('[b]Section Leadership:[/b]\nSection Leader: Vacant');
        expect(renderIcs('{{coc_levels}}', codes, icsSample('ics_new_trooper')).text).toMatch(/^\[b\]Section Leadership:\[\/b\]\nAssistant Section Leader: Vacant\n/);
    });

    it('fills every sample code, so a template using any of them previews', () => {
        const sample = icsSample('ics_new_trooper');

        expect(sample.sptime).toBe('Thursdays 0200Z');
        expect(renderIcs('{{patch}}{{coc}}', { patch: 'p', coc: 'c' }, sample).text).toMatch(/^\[img\]https:\/\/example\.com\/patches\/sample\.png\[\/img\]Assistant Section Leader: Vacant\n/);
        expect(codeLabel('sptime')).toBe('Practice slot');
    });

    it('says where a transferring sample trooper came from, and nothing for the other kinds', () => {
        expect(icsSample('ics_transfer').from_unit).toBe('2/2/B/1-7');
        expect(icsSample('ics_new_trooper').from_unit).toBe('');
    });

    it('lists the codes for the picker with their labels, and gives the editor a grammar', () => {
        const [group] = icsLegend(CODES);

        expect(group.entries.map((entry) => [entry.label, entry.code])).toEqual([
            ['Rank and name', '{{display_name}}'],
            ['Callsign', '{{unit}}'],
            ['Sender', '{{sender}}'],
            ['Came from', '{{from_unit}}'],
        ]);
        expect(codeLabel('from_unit')).toBe('Came from');
        expect(icsGrammar(CODES).kind).toBe('ics');
        expect(icsGrammar(CODES).parse('{{nope}}').ok).toBe(false);
    });
});
