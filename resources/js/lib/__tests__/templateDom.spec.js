import { describe, expect, it } from 'vitest';
import cases from '../../../../tests/Fixtures/bbcode-templates.json';
import { buildDoc } from '../templateDoc';
import { cellOptions, columnCells, crossesStructure, drawDoc, percentWidths, withCellWidth, hasForeignMarkup, hasLoneEdge, pointAt, readDom, sectionLabel, toVisibleEdges, valueLabel } from '../templateDom';
import { STARTER } from './templateStarter';

// The visual mode is a page element the leader types into, drawn from the template and read back from what is on the
// page (#704). Visual → Source → Visual may only be safe if drawing a template and reading it back, untouched, gives the
// same template byte for byte, for every shape a template can take.

function surface(template) {
    const root = document.createElement('div');
    root.setAttribute('contenteditable', 'true');
    root.append(drawDoc(buildDoc(template), document));
    document.body.replaceChildren(root);

    return root;
}

const EVERY = [
    ...cases.valid.map((c) => [c.name, c.template]),
    ...cases.invalid.map((c) => [c.name, c.template]),
    ['the starter', STARTER],
    ['a section and a tag that cross', '{{#unit}}[B]x{{/unit}} y[/B]'],
    ['a table holding loose text', '[TABLE]hello[TR][TD]a[/TD][/TR][/TABLE]'],
    ['an unsafe colour', '[COLOR=javascript:alert(1)]x[/COLOR]'],
    ['Windows line ends', '[CENTER]\r\n[B]x[/B]\r\n[/CENTER]\r\n'],
    ['a list', '[LIST]\n[*]one\n[*]two\n[/LIST]'],
    ['a link and a size', '[URL=https://7cav.us]home[/URL] [SIZE=5]big[/SIZE] [COLOR=#ff0000]red[/COLOR]'],
    ['an empty template', ''],
    ['spaces and tabs', '  a\t b  \n  '],
];

describe('the visual surface', () => {
    it.each(EVERY)('reads back exactly the template it was drawn from: %s', (_name, template) => {
        expect(readDom(surface(template)).source).toBe(template);
    });

    it('draws formatting as formatting, not as code', () => {
        const root = surface('[B]bold[/B] [I]it[/I] [U]u[/U] [COLOR=red]c[/COLOR] [CENTER]mid[/CENTER]');

        expect(root.querySelector('strong').textContent).toBe('bold');
        expect(root.querySelector('em').textContent).toBe('it');
        expect(root.querySelector('u').textContent).toBe('u');
        expect(root.querySelector('span[data-open="[COLOR=red]"]').style.color).toBe('red');
        expect(root.querySelector('div[data-open="[CENTER]"]').style.textAlign).toBe('center');
        expect(root.textContent).not.toContain('[B]');
    });

    it('draws a code as a chip that cannot be edited, named for what it prints, with an accessible name', () => {
        const chip = surface('{{#troopers}}{{name}}{{/troopers}}').querySelector('[data-raw="{{name}}"]');

        expect(chip.getAttribute('contenteditable')).toBe('false');
        expect(chip.textContent).toBe('Trooper name');
        expect(chip.getAttribute('role')).toBe('img');
        expect(chip.getAttribute('aria-label')).toBe('Trooper name, template code {{name}}');
    });

    it('marks a code the language does not have, and names it as written', () => {
        const root = surface('{{#troopers}}{{nme}} {{name}}{{/troopers}}');

        expect(root.querySelector('[data-raw="{{nme}}"]').classList.contains('tpl-unknown')).toBe(true);
        expect(root.querySelector('[data-raw="{{nme}}"]').textContent).toBe('nme');
        expect(root.querySelector('[data-raw="{{name}}"]').classList.contains('tpl-unknown')).toBe(false);
    });

    it("names the week's events and their loop for what they print (#751)", () => {
        expect(valueLabel('events')).toBe('Events');
        expect(valueLabel('event_start')).toBe('Event start');
        expect(sectionLabel('events', false)).toBe('Each event');
        expect(sectionLabel('events', true)).toBe('No events');
        expect(surface('{{#events}}{{event_name}}{{/events}}').querySelector('[data-raw="{{event_name}}"]').textContent).toBe('Event name');
    });

    it('names a filtered code for what it prints', () => {
        expect(surface('{{week|upper}}').querySelector('[data-raw]').textContent).toBe('Week in capitals');
    });

    it('draws the trooper loop in a table as one block of rows, labelled as repeating', () => {
        const root = surface(STARTER);
        const loop = root.querySelector('tbody[data-section="troopers"]');

        expect(loop).not.toBeNull();
        expect(loop.querySelector('[data-edge="open"]').textContent).toContain('Repeats for each trooper');
        expect(loop.querySelectorAll('tr[data-open="[tr]"]')).toHaveLength(1);
        expect(root.querySelector('tbody[data-section="troopers"][data-inverted]').querySelector('[data-edge="open"]').textContent).toContain('When the section has no troopers');
    });

    it('marks cells shown only under a condition with that condition', () => {
        const root = surface(STARTER);

        expect(root.querySelector('th[data-condition]').getAttribute('data-condition')).toBe('Only if Fireteams shown');
    });

    it('draws a section inside text as a chip at each end around what it shows', () => {
        const root = surface('a {{#rank_icon}}x{{/rank_icon}} b');
        const [open, close] = root.querySelectorAll('[data-edge]');

        expect(open.textContent).toBe('If Rank insignia');
        expect(close.textContent).toBe('End');
        expect(close.getAttribute('aria-label')).toBe('End of If Rank insignia, template code {{/rank_icon}}');
    });

    it('draws a divider line as a line that cannot be edited, and drops it whole when it is deleted', () => {
        const root = surface('a\n[hr][/hr]\nb');
        const line = root.querySelector('hr');

        expect(line.getAttribute('contenteditable')).toBe('false');
        expect(line.getAttribute('role')).toBe('separator');
        expect(readDom(root).source).toBe('a\n[hr][/hr]\nb');
        line.remove();
        expect(readDom(root).source).toBe('a\n\nb');
    });

    it('draws what does not nest cleanly as code chips', () => {
        const root = surface('{{#unit}}[B]x{{/unit}} y[/B]');

        expect([...root.querySelectorAll('.tpl-raw')].map((chip) => chip.textContent)).toEqual(['[B]', '[/B]']);
    });
});

describe('reading back what the leader changed', () => {
    it('reads typed text into the template, codes and tags around it untouched', () => {
        const root = surface('[B]Roll call[/B] {{unit}}');
        root.querySelector('strong').firstChild.data = 'Roll call accountability';

        expect(readDom(root).source).toBe('[B]Roll call accountability[/B] {{unit}}');
    });

    it('drops a deleted chip whole, so a code is never half there', () => {
        const root = surface('a {{unit}} b');
        root.querySelector('[data-raw]').remove();

        expect(readDom(root).source).toBe('a  b');
    });

    it('drops both ends of a section when either end is deleted, and keeps what it showed', () => {
        const root = surface('a {{#rank_icon}}x{{/rank_icon}} b');
        root.querySelector('[data-edge="open"]').remove();

        expect(readDom(root).source).toBe('a x b');
    });

    it('keeps the text of formatting the browser added and drops its markup', () => {
        const root = surface('ab');
        const bold = document.createElement('b');
        bold.textContent = 'cd';
        root.append(bold);

        expect(readDom(root).source).toBe('abcd');
    });

    it('reads a new line the browser started as a line end', () => {
        const root = surface('ab');
        const line = document.createElement('div');
        line.textContent = 'ef';
        root.append(line);

        expect(readDom(root).source).toBe('ab\nef');
    });

    it('ignores the line break a browser leaves as a placeholder where a line was emptied, as Chromium does', () => {
        const root = surface('[CENTER][/CENTER]');
        root.prepend(document.createElement('br'));
        root.append(document.createElement('br'));

        expect(readDom(root).source).toBe('[CENTER][/CENTER]');
    });

    it('knows a selection that reaches over a condition\'s end or from one cell into another, which typing would break', () => {
        const root = surface('a {{#rank_icon}}x{{/rank_icon}} b [TABLE][TR][TD]one[/TD][TD]two[/TD][/TR][/TABLE] [B]bold[/B] c');
        const range = (startNode, startOffset, endNode, endOffset) => {
            const made = document.createRange();
            made.setStart(startNode, startOffset);
            made.setEnd(endNode, endOffset);

            return made;
        };
        const [one, two] = [...root.querySelectorAll('td')].map((cell) => cell.firstChild);
        const bold = root.querySelector('strong').firstChild;

        expect(crossesStructure(range(root.firstChild, 0, root.querySelector('[data-pair]').childNodes[1], 1))).toBe(true);
        expect(crossesStructure(range(one, 1, two, 1))).toBe(true);
        expect(crossesStructure(range(one, 0, one, 2))).toBe(false);
        expect(crossesStructure(range(bold, 1, root.lastChild, 2))).toBe(false);
    });

    it('reads selecting everything in a template that ends in a table as taking all of it, as a browser selects it', () => {
        const root = surface(STARTER);
        const lastCell = [...root.querySelectorAll('td')].at(-1).lastChild;
        const all = document.createRange();
        all.setStart(root.firstChild.firstChild ?? root.firstChild, 0);
        all.setEnd(lastCell, lastCell.data.length);

        expect(crossesStructure(all, root)).toBe(false);
        expect(readDom(root, [toVisibleEdges(all, root)].flatMap((range) => [{ node: range.startContainer, offset: range.startOffset }, { node: range.endContainer, offset: range.endOffset }])).offsets).toEqual([0, STARTER.length]);

        const caret = document.createRange();
        caret.setStart(lastCell, lastCell.data.length);
        expect(toVisibleEdges(caret, root).collapsed).toBe(true);
    });

    it('lets a selection take a whole condition, a whole loop or everything', () => {
        const root = surface(`a {{#rank_icon}}x{{/rank_icon}} b\n${STARTER}\nend`);
        const pair = root.querySelector('[data-pair]');
        const whole = document.createRange();
        whole.selectNodeContents(root);
        const condition = document.createRange();
        condition.setStartBefore(pair);
        condition.setEndAfter(pair);

        expect(crossesStructure(whole)).toBe(false);
        expect(crossesStructure(condition)).toBe(false);
    });

    it('knows when the browser has added formatting of its own, which the template does not have', () => {
        const root = surface('[B]a[/B] {{unit}} [TABLE][TR][TD]x[/TD][/TR][/TABLE] {{#troopers}}y{{/troopers}}');
        expect(hasForeignMarkup(root)).toBe(false);
        const bold = document.createElement('b');
        bold.textContent = 'typed';
        root.append(bold);

        expect(hasForeignMarkup(root)).toBe(true);
    });

    it('knows when a section has lost one of its ends, so the surface can be drawn again without the other', () => {
        const root = surface('a {{#rank_icon}}x{{/rank_icon}} b');
        expect(hasLoneEdge(root)).toBe(false);
        root.querySelector('[data-edge="close"]').remove();

        expect(hasLoneEdge(root)).toBe(true);
    });
});

describe('the cursor', () => {
    it('gives the place in the template of a point on the page', () => {
        const root = surface('[B]ab[/B]{{unit}}cd');
        const bold = root.querySelector('strong').firstChild;
        const tail = root.lastChild;

        expect(readDom(root, [{ node: bold, offset: 1 }]).offsets).toEqual([4]);
        expect(readDom(root, [{ node: tail, offset: 2 }]).offsets).toEqual([19]);
        expect(readDom(root, [{ node: root, offset: 1 }]).offsets).toEqual([9]);
        // A point inside a chip is just before it.
        expect(readDom(root, [{ node: root.querySelector('[data-raw]').firstChild, offset: 3 }]).offsets).toEqual([9]);
    });

    it('says it cannot place a point it never reached, rather than guess the end', () => {
        const root = surface('a {{#rank_icon}}x{{/rank_icon}}');
        const open = root.querySelector('[data-edge="open"]');
        root.querySelector('[data-edge="close"]').remove();

        expect(readDom(root, [{ node: open, offset: 0 }]).offsets).toEqual([null]);
    });

    it('never puts the cursor between the rows or cells of a table, where typing would leave the table', () => {
        const source = '[TABLE][TR][TD]a[/TD][TD][/TD][/TR][/TABLE]';
        const root = surface(source);
        const point = pointAt(root, source.indexOf('[TD][/TD]'));

        expect(['TABLE', 'TBODY', 'TR']).not.toContain(point.node.nodeName);
        expect(readDom(root, [point]).offsets[0]).not.toBeNull();
    });

    it('finds the point on the page for a place in the template, inside the text it falls in', () => {
        const root = surface('[B]ab[/B]{{unit}}cd');

        expect(pointAt(root, 4)).toEqual({ node: root.querySelector('strong').firstChild, offset: 1 });
        expect(pointAt(root, 18)).toEqual({ node: root.lastChild, offset: 1 });
    });

    it('puts a place inside a tag or a code at the nearest edge of it', () => {
        const root = surface('[B]ab[/B]{{unit}}cd');

        expect(pointAt(root, 1)).toEqual({ node: root, offset: 0 });
        expect(pointAt(root, 12)).toEqual({ node: root, offset: 1 });
        expect(pointAt(root, 15)).toEqual({ node: root.lastChild, offset: 0 });
    });

    it('gives back every place it is given, in the same order', () => {
        const source = '[B]ab[/B]{{unit}}cd x {{#troopers}}{{name}}{{/troopers}}';
        const root = surface(source);
        const places = [0, 3, 4, 5, 9, 17, 18, 19, 22, 35, 43, source.length];

        for (const place of places) {
            const point = pointAt(root, place);
            expect(readDom(root, [point]).offsets[0], `place ${place}`).toBe(place);
        }
    });
});

describe('a row shown only for some troopers inside the trooper loop (17DEC26)', () => {
    it('draws its rows in the table, not as a table of its own, and reads back as written', () => {
        const template = '[TABLE][TR][TH]a[/TH][TH]b[/TH][/TR]{{#troopers}}{{#flight_start}}[TR][TD colspan="{{columns}}"]Flight[/TD][/TR]{{/flight_start}}[TR][TD]1[/TD][TD]2[/TD][/TR]{{/troopers}}[/TABLE]';
        const root = surface(template);
        const inner = root.querySelector('tbody.tpl-loop tbody.tpl-loop');

        expect(inner.dataset.section).toBe('flight_start');
        expect(inner.style.display).toBe('contents');
        expect(root.querySelector('tbody.tpl-loop').style.display).toBe('');
        expect(readDom(root).source).toBe(template);
    });
});

describe('{{group_bar}} between the rows of a table (18DEC26)', () => {
    it('keeps the table a table, draws the bar as a row of its own, and reads back as written', () => {
        const template = '[TABLE][TR][TH]a[/TH][TH]b[/TH][/TR]{{#troopers}}{{group_bar}}[TR][TD]1[/TD][TD]2[/TD][/TR]{{/troopers}}[/TABLE]';
        const root = surface(template);
        const bar = root.querySelector('table.tpl-table tr.tpl-row-code');

        expect(bar.dataset.raw).toBe('{{group_bar}}');
        expect(bar.textContent).toBe('Group bar');
        expect(readDom(root).source).toBe(template);
    });
});

describe('column widths (18DEC26)', () => {
    const TABLE = '[TABLE]\n[TR][TH width="30%"]#[/TH][TH]Name[/TH]{{#fireteams_shown}}[TH colspan="1"]Role[/TH]{{/fireteams_shown}}[/TR]\n{{#troopers}}[TR][TD]{{n}}[/TD][TD]{{name}}[/TD]{{#fireteams_shown}}[TD]{{role}}[/TD]{{/fireteams_shown}}[/TR]\n{{/troopers}}[/TABLE]';

    it('draws a cell at the width its tag gives, and reads the template back unchanged', () => {
        const root = surface(TABLE);

        expect(root.querySelector('th').style.width).toBe('30%');
        expect(root.querySelectorAll('th')[1].style.width).toBe('');
        expect(readDom(root).source).toBe(TABLE);
    });

    it("finds a table's columns in its first row, a cell shown under a condition among them", () => {
        const cells = columnCells(surface(TABLE).querySelector('table'));

        expect(cells.map((cell) => cell.textContent.replace(/^Only.*?(?=Role)/, ''))).toEqual(['#', 'Name', 'Role']);
    });

    it('skips the label of a loop that opens the table', () => {
        const root = surface('[TABLE]{{#troopers}}[TR][TD]{{n}}[/TD][TD]{{name}}[/TD][/TR]{{/troopers}}[/TABLE]');

        expect(columnCells(root.querySelector('table')).map((cell) => cell.dataset.open)).toEqual(['[TD]', '[TD]']);
    });

    it.each([
        ['[th]', '20%', '[th width="20%"]'],
        ['[TD width="10%"]', '25.5%', '[TD width="25.5%"]'],
        ['[td colspan="{{columns}}"]', '50%', '[td width="50%" colspan="{{columns}}"]'],
        ['[td width=10% colspan="2"]', '', '[td colspan="2"]'],
        ['[th]', '', '[th]'],
        ['[td=colspan:2]', '20%', '[td=colspan:2]'],
    ])('writes %s with width "%s" as %s', (open, width, written) => {
        expect(withCellWidth(open, width)).toBe(written);
    });

    it("reads a cell's options", () => {
        expect(cellOptions('[td width="5%"]')).toBe(' width="5%"');
        expect(cellOptions('[td]')).toBe('');
    });

    it('turns pixel widths into percentages of the table', () => {
        expect(percentWidths([100, 300, 200 / 3], 600)).toEqual(['16.67%', '50%', '11.11%']);
    });
});

describe('a forum [XTABLE] (18DEC26)', () => {
    const XTABLE =
        '[XTABLE]\n{tr}{th}#{/th}{th}Name{/th}{/tr}\n{{#troopers}}{{group_bar}}{{#flight_start}}{tr}{td=colspan:{{columns}}|bcolor:#333333|center}Flight{/td}{/tr}{{/flight_start}}{tr}{td}{{n}}{/td}{td=right}{{name}}{/td}{/tr}\n{{/troopers}}[/XTABLE]';

    it('draws it as a table, the trooper loop as a block of rows, and reads back as written', () => {
        const root = surface(XTABLE);
        const table = root.querySelector('table.tpl-table');

        expect(table.dataset.open).toBe('[XTABLE]');
        expect(root.querySelector('tbody.tpl-loop .tpl-loop-label').textContent).toBe('Repeats for each trooper');
        expect(root.querySelector('tr.tpl-row-code').dataset.raw).toBe('{{group_bar}}');
        expect(root.querySelectorAll('.tpl-raw')).toHaveLength(0);
        expect(readDom(root).source).toBe(XTABLE);
    });

    it("shows a cell's span, background and alignment as the forum draws them", () => {
        const root = surface(XTABLE);
        const band = root.querySelector('td[data-band]');

        expect(band.colSpan).toBe(99);
        expect(band.style.backgroundColor).toBe('#333333');
        expect(band.style.textAlign).toBe('center');
        expect([...root.querySelectorAll('td')].find((cell) => cell.dataset.open === '{td=right}').style.textAlign).toBe('right');
    });

    it('lays {thead} and {tbody} out in their rows\' place and reads them back', () => {
        const source = '[XTABLE=skin1]{thead}{tr}{th}#{/th}{/tr}{/thead}{tbody}\n{{#troopers}}{tr}{td}{{n}}{/td}{/tr}\n{{/troopers}}{/tbody}[/XTABLE]';
        const root = surface(source);
        const groups = [...root.querySelectorAll('.tpl-row-group')];

        expect(groups.map((group) => group.dataset.open)).toEqual(['{thead}', '{tbody}']);
        expect(groups.every((group) => group.style.display === 'contents')).toBe(true);
        expect(root.querySelector('tbody.tpl-loop').style.display).toBe('');
        expect(readDom(root).source).toBe(source);
    });

    it('offers no column widths to drag: the forum does not size an [XTABLE] column', () => {
        expect(columnCells(surface(XTABLE).querySelector('table'))).toEqual([]);
    });
});
