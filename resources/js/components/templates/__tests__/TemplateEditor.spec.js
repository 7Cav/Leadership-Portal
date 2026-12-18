import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { h, nextTick } from 'vue';
import cases from '../../../../../tests/Fixtures/bbcode-templates.json';
import TemplateEditor from '../TemplateEditor.vue';
import { SidebarProvider, useSidebar } from '@/components/ui/sidebar';
import { readDom } from '@/lib/templateDom';
import { icsGrammar } from '@/lib/icsTemplate';
import { EMOJI_GROUPS } from '@/lib/forumEmoji';
import { STARTER } from '@/lib/__tests__/templateStarter';
import { toFieldOffset } from '@/lib/templateEdits';

// The rollcall template editor (#704): a visual mode, a Source tab, a toolbar that works in both, and the syntax checked
// as the leader types.

const EVERY = [...cases.valid.map((c) => [c.name, c.template]), ...cases.invalid.map((c) => [c.name, c.template]), ['the starter', STARTER]];

let wrapper = null;

function editor(body, props = {}) {
    wrapper = mount(TemplateEditor, {
        props: {
            modelValue: body,
            maxLength: 20000,
            'onUpdate:modelValue': (value) => wrapper.setProps({ modelValue: value }),
            ...props,
        },
        attachTo: document.body,
    });

    return wrapper;
}

const surface = () => wrapper.get('[data-testid="template-visual"]').element;
const source = () => wrapper.get('[data-testid="template-body"]').element;
const changes = () => wrapper.emitted('update:modelValue') ?? [];

async function openMode(name) {
    await wrapper.get(`[data-testid="template-mode-${name}"]`).trigger('mousedown', { button: 0 });
    await flushPromises();
}

// Selects text in the visual surface by offsets in the template, as the leader would with the mouse.
async function selectVisual(start, end = start) {
    wrapper.findComponent({ name: 'TemplateVisualSurface' }).vm.select(start, end);
    document.dispatchEvent(new Event('selectionchange'));
    await nextTick();
}

beforeEach(() => {
    window.localStorage.removeItem('templates.editor-mode');
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
});

describe('opening a template', () => {
    it('opens in the visual mode, with codes as chips and formatting as formatting', () => {
        editor('[B]{{unit}} ROLL CALL[/B]');

        expect(wrapper.get('[data-testid="template-mode-visual"]').attributes('data-state')).toBe('active');
        expect(surface().querySelector('strong')).not.toBeNull();
        expect(surface().querySelector('[data-raw="{{unit}}"]').textContent).toBe('Callsign');
        expect(surface().textContent).not.toContain('[B]');
    });

    it.each(EVERY)('changes nothing when nothing is edited: %s', async (_name, template) => {
        editor(template);
        await flushPromises();

        expect(changes()).toHaveLength(0);
        expect(readDom(surface()).source).toBe(template);
    });

    it.each(EVERY)('leaves the template unchanged going Visual, Source, Visual: %s', async (_name, template) => {
        editor(template);
        await openMode('source');
        expect(source().value).toBe(template);
        await openMode('visual');

        expect(changes()).toHaveLength(0);
        expect(readDom(surface()).source).toBe(template);
    });

    it('remembers the mode a leader last used', async () => {
        editor('x');
        await openMode('source');
        wrapper.unmount();

        editor('x');

        expect(wrapper.get('[data-testid="template-mode-source"]').attributes('data-state')).toBe('active');
    });
});

describe('editing in the visual mode', () => {
    it('reads what the leader types back into the template', async () => {
        editor('[B]Roll call[/B] {{unit}}');
        surface().querySelector('strong').firstChild.data = 'Roll call accountability';
        surface().dispatchEvent(new Event('input'));
        await nextTick();

        expect(changes().at(-1)).toEqual(['[B]Roll call accountability[/B] {{unit}}']);
    });

    it('drops a deleted code whole', async () => {
        editor('a {{unit}} b');
        surface().querySelector('[data-raw]').remove();
        surface().dispatchEvent(new Event('input'));
        await nextTick();

        expect(changes().at(-1)).toEqual(['a  b']);
    });

    it('puts a line end in for Enter, as text and not as markup', async () => {
        editor('ab');
        await selectVisual(1);
        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
        await nextTick();

        expect(changes().at(-1)).toEqual(['a\nb']);
    });

    it('pastes plain text only', async () => {
        editor('ab');
        await selectVisual(1);
        const paste = new Event('paste', { bubbles: true, cancelable: true });
        paste.clipboardData = { getData: (type) => (type === 'text/plain' ? 'XY' : '<b>XY</b>') };
        surface().dispatchEvent(paste);
        await nextTick();

        expect(changes().at(-1)).toEqual(['aXYb']);
    });

    it('takes a change back with Ctrl+Z, and puts it back with Ctrl+Shift+Z', async () => {
        editor('a bold b');
        await selectVisual(2, 6);
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('a [b]bold[/b] b');

        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'z', ctrlKey: true, bubbles: true, cancelable: true }));
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('a bold b');

        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'z', ctrlKey: true, shiftKey: true, bubbles: true, cancelable: true }));
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('a [b]bold[/b] b');
    });
});

describe('the toolbar', () => {
    it('makes the selection bold in the visual mode, and draws it bold', async () => {
        editor('a bold b');
        await selectVisual(2, 6);
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('a [b]bold[/b] b');
        expect(surface().querySelector('strong').textContent).toBe('bold');
    });

    it('makes the selection bold in the Source tab too', async () => {
        editor('a bold b');
        await openMode('source');
        source().focus();
        source().setSelectionRange(2, 6);
        source().dispatchEvent(new Event('select'));
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('a [b]bold[/b] b');
    });

    it('takes Ctrl+B, Ctrl+I and Ctrl+U as the buttons', async () => {
        editor('word');
        await selectVisual(0, 4);
        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'i', ctrlKey: true, bubbles: true, cancelable: true }));
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('[i]word[/i]');
    });

    it('makes Ctrl+B bold without also folding the sidebar away (18DEC26)', async () => {
        let sidebar;
        const Probe = { setup: () => ((sidebar = useSidebar()), () => null) };
        const page = mount({ render: () => h(SidebarProvider, null, () => [h(Probe), h(TemplateEditor, { modelValue: 'word', maxLength: 20000 })]) }, { attachTo: document.body });
        const field = page.get('[data-testid="template-visual"]').element;
        field.focus();
        const range = document.createRange();
        range.selectNodeContents(field);
        document.getSelection().removeAllRanges();
        document.getSelection().addRange(range);
        field.dispatchEvent(new KeyboardEvent('keydown', { key: 'b', ctrlKey: true, bubbles: true, cancelable: true }));
        await flushPromises();

        expect(sidebar.open.value).toBe(true);
        expect(page.findComponent(TemplateEditor).emitted('update:modelValue')?.at(-1)).toEqual(['[b]word[/b]']);
        document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'b', ctrlKey: true, bubbles: true, cancelable: true }));
        expect(sidebar.open.value).toBe(false);
        page.unmount();
    });

    it('says why, and changes nothing, when formatting would cross into another cell', async () => {
        editor('[TABLE][TR][TD]a[/TD][TD]b[/TD][/TR][/TABLE]');
        await selectVisual(15, 25);
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();

        expect(changes()).toHaveLength(0);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toContain('cannot cross');
    });

    it('sets a size and a colour from their menus', async () => {
        editor('big');
        await selectVisual(0, 3);
        await wrapper.get('[data-testid="tool-size"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="tool-size-5"]').click();
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('[size=5]big[/size]');

        await selectVisual(8, 11);
        await wrapper.get('[data-testid="tool-color"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="tool-color-red"]').click();
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('[size=5][color=#c0392b]big[/color][/size]');
    });

    it('adds a column to the trooper table from a cell, in the header and the trooper row', async () => {
        const body = '[TABLE][TR][TH]#[/TH][TH]Name[/TH][/TR]{{#troopers}}[TR][TD]{{n}}[/TD][TD]{{name}}[/TD][/TR]{{/troopers}}[/TABLE]';
        editor(body);
        await selectVisual(body.indexOf('Name') + 1);
        await wrapper.get('[data-testid="tool-column-add"]').trigger('click');
        await flushPromises();

        expect(wrapper.props('modelValue')).toContain('[TH]Name[/TH][TH]Column[/TH]');
        expect(wrapper.props('modelValue')).toContain('[TD]{{name}}[/TD][TD][/TD]');
        expect(surface().querySelectorAll('th')).toHaveLength(3);
    });

    it('labels every button for a screen reader and groups them as a toolbar', () => {
        editor('x');
        const toolbar = wrapper.get('[role="toolbar"]');

        expect(toolbar.attributes('aria-label')).toBe('Format the template');
        for (const button of toolbar.findAll('button')) expect(button.attributes('aria-label') ?? button.text(), button.html()).not.toBe('');
    });
});

describe('the code picker', () => {
    async function openPicker(body, place) {
        editor(body);
        await selectVisual(place);
        await wrapper.get('[data-testid="tool-code"]').trigger('click');
        await flushPromises();

        return document.querySelector('[data-testid="code-picker"]');
    }

    it('offers the trooper loop outside it, and no trooper codes', async () => {
        const picker = await openPicker('ab', 1);

        expect(picker.querySelector('[data-testid="code-pick-troopers"]')).not.toBeNull();
        expect(picker.querySelector('[data-testid="code-pick-name"]')).toBeNull();
        expect(picker.querySelector('[data-testid="code-pick-unit"]')).not.toBeNull();
    });

    it('offers {{patch}} like any other value', async () => {
        const picker = await openPicker('ab', 1);
        const patch = picker.querySelector('[data-testid="code-pick-patch"]');

        expect(patch.disabled).toBe(false);
        expect(patch.textContent).toContain('Unit patch');
        expect(patch.textContent).not.toContain('Coming soon');
    });

    it('offers a trooper\'s codes inside the loop, and not the loop again', async () => {
        const body = '{{#troopers}}x{{/troopers}}';
        const picker = await openPicker(body, 13);

        expect(picker.querySelector('[data-testid="code-pick-name"]')).not.toBeNull();
        expect(picker.querySelector('[data-testid="code-pick-troopers"]')).toBeNull();
        expect(picker.querySelector('[data-testid="code-picker-where"]').textContent).toContain('inside the trooper loop');
    });

    it("offers an event's codes inside the events loop, and not the trooper's (#751)", async () => {
        const body = '{{#events}}x{{/events}}';
        const picker = await openPicker(body, 11);

        expect(picker.querySelector('[data-testid="code-pick-event_name"]')).not.toBeNull();
        expect(picker.querySelector('[data-testid="code-pick-event_start"]')).not.toBeNull();
        expect(picker.querySelector('[data-testid="code-pick-name"]')).toBeNull();
        expect(picker.querySelector('[data-testid="code-pick-troopers"]')).toBeNull();
        expect(picker.querySelector('[data-testid="code-picker-where"]').textContent).toContain('inside an events or classes loop');
    });

    it('offers the events code and loop outside every loop, and no event codes', async () => {
        const picker = await openPicker('ab', 1);

        expect(picker.querySelectorAll('[data-testid="code-pick-events"]').length).toBe(2);
        expect(picker.querySelector('[data-testid="code-pick-event_name"]')).toBeNull();
    });

    it('puts the picked code in at the cursor, drawn as a chip', async () => {
        const body = '{{#troopers}}x{{/troopers}}';
        const picker = await openPicker(body, 14);
        picker.querySelector('[data-testid="code-pick-name"]').click();
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('{{#troopers}}x{{name}}{{/troopers}}');
        expect(surface().querySelector('[data-raw="{{name}}"]').textContent).toBe('Trooper name');
    });
});

describe('the emoji picker', () => {
    const picker = () => document.querySelector('[data-testid="emoji-picker"]');
    const pickButton = (code) => [...picker().querySelectorAll('[data-emoji-code]')].find((button) => button.dataset.emojiCode === code);

    async function openEmoji() {
        await wrapper.get('[data-testid="tool-emoji"]').trigger('click');
        await flushPromises();

        return picker();
    }

    async function key(element, name) {
        element.dispatchEvent(new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true }));
        await flushPromises();
    }

    it('has an Emoji button on the toolbar that opens the picker, the smilies first, then the categories', async () => {
        editor('x');
        const button = wrapper.get('[data-testid="template-toolbar"] [data-testid="tool-emoji"]');
        expect(button.attributes('aria-label')).toBe('Emoji');
        expect(button.text()).toBe('😀');

        await openEmoji();
        const headers = [...picker().querySelectorAll('h3')].map((header) => header.textContent.trim());
        expect(headers).toEqual(['Smilies', 'People', 'Nature', 'Food', 'Activity', 'Travel', 'Objects', 'Symbols', 'Flags']);
        expect(pickButton(':grinning:').getAttribute('aria-label')).toBe('Grinning face');
        expect(pickButton(':grinning:').getAttribute('title')).toBe('Grinning face');
        expect(pickButton(':cavdab:').querySelector('img').getAttribute('src')).toBe('/assets/smilies/cavdab.png');
    });

    it('filters by name and by code', async () => {
        editor('x');
        await openEmoji();
        const search = picker().querySelector('[data-testid="emoji-picker-search"]');
        search.value = 'thumbs';
        search.dispatchEvent(new Event('input'));
        await flushPromises();

        expect([...picker().querySelectorAll('h3')].map((header) => header.textContent.trim())).toEqual(['Smilies', 'People']);
        expect(pickButton('(y)')).not.toBeUndefined();
        expect(pickButton(':grinning:')).toBeUndefined();

        search.value = 'nothing like this';
        search.dispatchEvent(new Event('input'));
        await flushPromises();
        expect(picker().querySelector('[data-testid="emoji-picker-none"]')).not.toBeNull();
    });

    it('puts the code in at the cursor in the visual mode, shown as typed text, and closes', async () => {
        editor('Good job');
        await selectVisual(4);
        await openEmoji();
        pickButton(':grinning:').click();
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('Good :grinning: job');
        expect(surface().textContent).toContain('Good :grinning: job');
        expect(picker()).toBeNull();
        expect(document.activeElement).toBe(surface());
    });

    it('puts a smilie in place of the selection in the Source tab', async () => {
        editor('a xx b');
        await openMode('source');
        source().focus();
        source().setSelectionRange(2, 4);
        source().dispatchEvent(new Event('select'));
        await openEmoji();
        pickButton('(y)').click();
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('a (y) b');
        expect(source().value).toBe('a (y) b');
    });

    it('refuses the middle of a code in the Source tab, saying why, and changes nothing', async () => {
        editor('{{display_name}}');
        await openMode('source');
        source().focus();
        source().setSelectionRange(4, 4);
        source().dispatchEvent(new Event('select'));
        await openEmoji();
        pickButton(':)').click();
        await flushPromises();

        expect(changes()).toHaveLength(0);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toContain('not in the middle of a code');
    });

    it('works in an ICS template too', async () => {
        editor('Hello {{display_name}}', { grammar: icsGrammar({ display_name: 'Short rank and username' }) });
        await selectVisual(5);
        await openEmoji();
        pickButton(':cavdab:').click();
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('Hello :cavdab: {{display_name}}');
        expect(wrapper.find('[data-testid="template-problem"]').exists()).toBe(false);
    });

    it('is one undo step', async () => {
        editor('Good job');
        await selectVisual(4);
        await openEmoji();
        pickButton(':grinning:').click();
        await flushPromises();
        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'z', ctrlKey: true, bubbles: true, cancelable: true }));
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('Good job');
    });

    it('counts the code against the length limit, not the one emoji it shows', async () => {
        editor('12345', { maxLength: 10 });
        await selectVisual(5);
        await openEmoji();
        pickButton(':grinning:').click();
        await flushPromises();

        expect(changes()).toHaveLength(0);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toBe('A template can be at most 10 characters.');
    });

    it('moves through the grid with the arrow keys, puts the focused one in with Enter, and Esc goes back to the editor', async () => {
        editor('ab');
        await selectVisual(1);
        await openEmoji();
        const search = picker().querySelector('[data-testid="emoji-picker-search"]');

        await key(search, 'ArrowDown');
        expect(document.activeElement.dataset.emojiCode).toBe(':arma3:');
        await key(document.activeElement, 'ArrowRight');
        expect(document.activeElement.dataset.emojiCode).toBe(':)');
        await key(document.activeElement, 'ArrowDown');
        const below = document.activeElement.dataset.emojiCode;
        // The next row of eight.
        expect(below).toBe(EMOJI_GROUPS[0].entries[9].code);
        await key(document.activeElement, 'ArrowUp');
        expect(document.activeElement.dataset.emojiCode).toBe(':)');
        await key(document.activeElement, 'ArrowUp');
        expect(document.activeElement).toBe(search);

        await key(search, 'Enter');
        expect(changes()).toHaveLength(0);
        await key(search, 'ArrowDown');
        await key(document.activeElement, 'ArrowRight');
        // A button's Enter is its click, as the browser makes it.
        document.activeElement.click();
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('a:)b');

        await openEmoji();
        await key(picker().querySelector('[data-testid="emoji-picker-search"]'), 'Escape');
        expect(picker()).toBeNull();
        expect(document.activeElement).toBe(surface());
    });

    it('goes back to the Source tab on Esc, with the selection it had', async () => {
        editor('a xx b');
        await openMode('source');
        source().focus();
        source().setSelectionRange(2, 4);
        source().dispatchEvent(new Event('select'));
        await openEmoji();
        await key(picker().querySelector('[data-testid="emoji-picker-search"]'), 'Escape');

        expect(document.activeElement).toBe(source());
        expect([source().selectionStart, source().selectionEnd]).toEqual([2, 4]);
    });

    it('is off while read-only', () => {
        editor('x', { disabled: true });

        expect(wrapper.get('[data-testid="tool-emoji"]').attributes('disabled')).toBeDefined();
    });
});

describe('checking the template as it is typed', () => {
    it('says nothing while the template is valid', () => {
        editor(STARTER);

        expect(wrapper.find('[data-testid="template-problem"]').exists()).toBe(false);
    });

    it.each(cases.invalid.map((c) => [c.name, c.template, c.message]))('shows the server\'s own message before a save: %s', (_name, template, message) => {
        editor(template);

        expect(wrapper.get('[data-testid="template-problem-message"]').text()).toBe(message);
    });

    it('says where the problem is, and opens the Source tab on it', async () => {
        editor('Line one\nok {{colour}} x');

        expect(wrapper.get('[data-testid="template-problem"]').text()).toContain('Line 2, column 4.');
        await wrapper.get('[data-testid="template-problem-show"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-testid="template-mode-source"]').attributes('data-state')).toBe('active');
        expect([source().selectionStart, source().selectionEnd]).toEqual([12, 22]);
    });

    it('says a template is too long in the server\'s words', () => {
        editor('x'.repeat(11), { maxLength: 10 });

        expect(wrapper.get('[data-testid="template-problem-message"]').text()).toBe('A template can be at most 10 characters.');
    });

    it('ties the message to the editor for a screen reader', () => {
        editor('{{colour}}');

        expect(surface().getAttribute('aria-describedby')).toBe('template-problem');
        expect(surface().getAttribute('aria-invalid')).toBe('true');
    });
});

describe('what the browser would do its own way', () => {
    const before = (inputType) => new InputEvent('beforeinput', { inputType, bubbles: true, cancelable: true });

    it('refuses Enter over a selection that cuts through a condition, and says why', async () => {
        editor('{{#rc_yes}}Yes{{/rc_yes}} done');
        await selectVisual(12, 28);
        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
        await flushPromises();

        expect(changes()).toHaveLength(0);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toContain('reaches over a condition');
    });

    it('puts nothing in, and takes nothing out, for a paste with no text', async () => {
        editor('a word b');
        await selectVisual(2, 6);
        const paste = new Event('paste', { bubbles: true, cancelable: true });
        paste.clipboardData = { getData: () => '' };
        surface().dispatchEvent(paste);
        await flushPromises();

        expect(changes()).toHaveLength(0);
    });

    it('takes a new line from a phone keyboard as a line end in the template', async () => {
        editor('ab');
        await selectVisual(1);
        const event = before('insertParagraph');
        surface().dispatchEvent(event);
        await flushPromises();

        expect(event.defaultPrevented).toBe(true);
        expect(wrapper.props('modelValue')).toBe('a\nb');
    });

    it('refuses deleting a selection that runs from one cell into the next, and leaves one inside a cell to the browser', async () => {
        editor('[TABLE][TR][TD]one[/TD][TD]two[/TD][/TR][/TABLE]');
        await selectVisual(16, 27);
        const across = before('deleteContentBackward');
        surface().dispatchEvent(across);
        await nextTick();

        expect(across.defaultPrevented).toBe(true);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toContain('into another cell');

        await selectVisual(15, 17);
        const inside = before('deleteContentBackward');
        surface().dispatchEvent(inside);

        expect(inside.defaultPrevented).toBe(false);
    });

    it('deletes everything, loop and conditions included, itself, as Chromium will not across the parts that cannot be edited', async () => {
        editor(STARTER);
        await selectVisual(0, STARTER.length);
        const all = before('deleteContentBackward');
        surface().dispatchEvent(all);
        await flushPromises();

        expect(all.defaultPrevented).toBe(true);
        expect(wrapper.props('modelValue')).toBe('');
    });

    it('leaves deleting text inside one line to the browser', async () => {
        editor('[B]bold[/B] and plain');
        await selectVisual(4, 14);
        const inside = before('deleteContentBackward');
        surface().dispatchEvent(inside);

        expect(inside.defaultPrevented).toBe(false);
    });

    it('puts the page back when a phone keyboard makes an edit the surface refused and could not stop', async () => {
        editor('[TABLE][TR][TD]one[/TD][TD]two[/TD][/TR][/TABLE]');
        await selectVisual(16, 27);
        surface().dispatchEvent(new InputEvent('beforeinput', { inputType: 'insertCompositionText', bubbles: true, cancelable: false }));
        surface().querySelector('td').firstChild.data = 'oX';
        surface().querySelectorAll('td')[1].firstChild.data = '';
        surface().dispatchEvent(new Event('input'));
        await nextTick();

        expect(changes()).toHaveLength(0);
        expect([...surface().querySelectorAll('td')].map((cell) => cell.textContent)).toEqual(['one', 'two']);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toContain('into another cell');
        // The selection is back where it was, so the keyboard's next letter does not land at the start.
        expect(wrapper.findComponent({ name: 'TemplateVisualSurface' }).vm.selection()).toEqual({ start: 16, end: 27 });
    });

    it('copies the template as written, so the codes survive a cut and paste', async () => {
        editor('a {{#rc_yes}}Y{{/rc_yes}} {{name}} b');
        await selectVisual(2, 33);
        const stored = {};
        const copy = new Event('copy', { bubbles: true, cancelable: true });
        copy.clipboardData = { setData: (type, value) => (stored[type] = value) };
        surface().dispatchEvent(copy);

        expect(copy.defaultPrevented).toBe(true);
        expect(stored['text/plain']).toBe('{{#rc_yes}}Y{{/rc_yes}} {{name}}');
    });

    it('refuses pasting half a condition, and says it was the pasted text', async () => {
        editor('a b');
        await selectVisual(2);
        const paste = new Event('paste', { bubbles: true, cancelable: true });
        paste.clipboardData = { getData: () => 'x {{#rc_yes}}Y' };
        surface().dispatchEvent(paste);
        await flushPromises();

        expect(changes()).toHaveLength(0);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toContain('was not pasted');
    });

    it('cuts the selection out as the template has it', async () => {
        editor('a {{name}} b');
        await selectVisual(2, 10);
        const cut = new Event('cut', { bubbles: true, cancelable: true });
        cut.clipboardData = { setData: () => {} };
        surface().dispatchEvent(cut);
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('a  b');
    });

    it('does not put Enter in at an old place when it cannot read the cursor', async () => {
        editor('ab');
        document.getSelection().removeAllRanges();
        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
        await flushPromises();

        expect(changes()).toHaveLength(0);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toContain('Click where the text should go');
    });

    it('does not let the browser format text the template would not have', () => {
        editor('ab');
        const event = before('formatBold');
        surface().dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
    });

    it('makes undo from a menu its own', async () => {
        editor('a bold b');
        await selectVisual(2, 6);
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();
        const event = before('historyUndo');
        surface().dispatchEvent(event);
        await flushPromises();

        expect(event.defaultPrevented).toBe(true);
        expect(wrapper.props('modelValue')).toBe('a bold b');
    });

    it('reads bold the browser carried on into typing as plain text, and stops showing it', async () => {
        editor('x');
        const bold = document.createElement('b');
        bold.textContent = 'typed';
        surface().append(bold);
        surface().dispatchEvent(new Event('input'));
        await nextTick();

        expect(changes().at(-1)).toEqual(['xtyped']);
        expect(surface().querySelector('b')).toBeNull();
    });
});

describe('undo', () => {
    const undo = async () => {
        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'z', ctrlKey: true, bubbles: true, cancelable: true }));
        await flushPromises();
    };

    it('does not reach back into the template open before, however its text arrives', async () => {
        editor('TEMPLATE A', { historyKey: 'a' });
        await wrapper.setProps({ historyKey: 'b', modelValue: 'TEMPLATE B' });
        await undo();
        expect(wrapper.props('modelValue')).toBe('TEMPLATE B');

        await wrapper.setProps({ historyKey: 'c' });
        await wrapper.setProps({ modelValue: 'TEMPLATE C' });
        await undo();
        expect(wrapper.props('modelValue')).toBe('TEMPLATE C');
    });

    it('passes over a step that would change nothing, and keeps recording after it', async () => {
        editor('X');
        await wrapper.setProps({ modelValue: 'Xa' });
        await wrapper.setProps({ modelValue: 'X' });
        await undo();
        expect(wrapper.props('modelValue')).toBe('X');

        await wrapper.setProps({ modelValue: 'Xb' });
        await undo();
        expect(wrapper.props('modelValue')).toBe('X');
    });
});

describe('the Undo and Redo buttons', () => {
    const undoButton = () => wrapper.get('[data-testid="tool-undo"]');
    const redoButton = () => wrapper.get('[data-testid="tool-redo"]');
    const press = async (button) => {
        await button.trigger('click');
        await flushPromises();
    };
    const typeInSource = async (text) => {
        source().value = text;
        source().dispatchEvent(new Event('input'));
        await flushPromises();
    };

    it('are on the toolbar, named and giving their shortcut, with nothing to take back yet', () => {
        editor('a bold b');
        const toolbar = wrapper.get('[data-testid="template-toolbar"]');

        expect(toolbar.find('[data-testid="tool-undo"]').attributes('aria-label')).toBe('Undo');
        expect(toolbar.find('[data-testid="tool-undo"]').attributes('title')).toBe('Undo (Ctrl+Z)');
        expect(toolbar.find('[data-testid="tool-redo"]').attributes('aria-label')).toBe('Redo');
        expect(toolbar.find('[data-testid="tool-redo"]').attributes('title')).toBe('Redo (Ctrl+Shift+Z)');
        expect(undoButton().attributes('disabled')).toBeDefined();
        expect(redoButton().attributes('disabled')).toBeDefined();
    });

    it('take a toolbar edit back and make it again', async () => {
        editor('a bold b');
        await selectVisual(2, 6);
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('a [b]bold[/b] b');
        expect(undoButton().attributes('disabled')).toBeUndefined();

        await press(undoButton());
        expect(wrapper.props('modelValue')).toBe('a bold b');
        expect(undoButton().attributes('disabled')).toBeDefined();
        expect(redoButton().attributes('disabled')).toBeUndefined();

        await press(redoButton());
        expect(wrapper.props('modelValue')).toBe('a [b]bold[/b] b');
        expect(redoButton().attributes('disabled')).toBeDefined();
        expect(undoButton().attributes('disabled')).toBeUndefined();
    });

    it('take typing in the Source tab back, and leave the cursor where it was', async () => {
        editor('Hello');
        await openMode('source');
        await typeInSource('Hello there');
        expect(wrapper.props('modelValue')).toBe('Hello there');

        await press(undoButton());
        expect(wrapper.props('modelValue')).toBe('Hello');
        expect(source().value).toBe('Hello');
        expect(source().selectionStart).toBe(5);

        await press(redoButton());
        expect(source().value).toBe('Hello there');
    });

    it('put the Source tab\'s cursor where the change was, not at the end', async () => {
        editor('Hello world');
        await openMode('source');
        await typeInSource('Hello big world');

        await press(undoButton());
        expect(source().value).toBe('Hello world');
        expect([source().selectionStart, source().selectionEnd]).toEqual([6, 6]);

        await press(redoButton());
        expect(source().value).toBe('Hello big world');
        expect([source().selectionStart, source().selectionEnd]).toEqual([6, 6]);
    });

    it('count the Source tab\'s cursor as the text box does, over Windows line ends', async () => {
        editor('one\r\ntwo three');
        // A browser's text box reads a Windows line end as one character; happy-dom's keeps both.
        const own = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value');
        Object.defineProperty(source(), 'value', {
            get: () => own.get.call(source()),
            set: (text) => own.set.call(source(), text.replaceAll('\r\n', '\n')),
        });
        await openMode('source');
        await wrapper.setProps({ modelValue: 'one\r\ntwo big three' });
        expect(source().value).toBe('one\ntwo big three');

        await press(undoButton());
        const place = toFieldOffset('one\r\ntwo three', 'one\r\ntwo '.length);
        expect(place).toBe('one\ntwo '.length);
        expect(source().selectionStart).toBe(place);
    });

    it('leave the next toolbar action at the place the undo went back to', async () => {
        editor('ab cd');
        await openMode('source');
        await typeInSource('ab XYZcd');
        source().focus();
        source().setSelectionRange(8, 8);
        source().dispatchEvent(new Event('select'));
        source().blur();

        await press(undoButton());
        wrapper.vm.insert({ open: '{{unit}}', close: '' });
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('ab {{unit}}cd');
    });

    it('take a toolbar edit in the Source tab back', async () => {
        editor('a bold b');
        await openMode('source');
        source().focus();
        source().setSelectionRange(2, 6);
        source().dispatchEvent(new Event('select'));
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('a [b]bold[/b] b');

        await press(undoButton());
        expect(source().value).toBe('a bold b');
    });

    it('take back typing and a toolbar edit alike, one step each', async () => {
        editor('one');
        await openMode('source');
        await typeInSource('one two');
        source().focus();
        source().setSelectionRange(0, 3);
        source().dispatchEvent(new Event('select'));
        await wrapper.get('[data-testid="tool-italic"]').trigger('click');
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('[i]one[/i] two');

        await press(undoButton());
        expect(wrapper.props('modelValue')).toBe('one two');
        await press(undoButton());
        expect(wrapper.props('modelValue')).toBe('one');
        expect(undoButton().attributes('disabled')).toBeDefined();
    });

    it('keep the focus, so a keyboard user can press Undo again', async () => {
        editor('a bold b');
        await selectVisual(2, 6);
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();
        await wrapper.get('[data-testid="tool-italic"]').trigger('click');
        await flushPromises();
        undoButton().element.focus();
        await press(undoButton());

        expect(wrapper.props('modelValue')).toBe('a [b]bold[/b] b');
        expect(document.activeElement).toBe(undoButton().element);
    });

    it('cannot redo once a new change is made', async () => {
        editor('X');
        await wrapper.setProps({ modelValue: 'Xa' });
        await press(undoButton());
        expect(redoButton().attributes('disabled')).toBeUndefined();

        await wrapper.setProps({ modelValue: 'Xb' });
        expect(redoButton().attributes('disabled')).toBeDefined();
    });

    it('stay off while typing has come back to the text a step would put back', async () => {
        editor('X');
        await wrapper.setProps({ modelValue: 'Xa' });
        await wrapper.setProps({ modelValue: 'X' });

        expect(undoButton().attributes('disabled')).toBeDefined();
    });

    it('are off in a disabled editor, history or not', async () => {
        editor('X');
        await wrapper.setProps({ modelValue: 'Xa' });
        await wrapper.setProps({ disabled: true });

        expect(undoButton().attributes('disabled')).toBeDefined();
        expect(redoButton().attributes('disabled')).toBeDefined();
    });

    it('leave Ctrl+Z in a disabled editor doing nothing', async () => {
        editor('X');
        await wrapper.setProps({ modelValue: 'Xa' });
        await wrapper.setProps({ disabled: true });
        surface().dispatchEvent(new KeyboardEvent('keydown', { key: 'z', ctrlKey: true, bubbles: true, cancelable: true }));
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('Xa');
    });

    it('do not redo into the template open next', async () => {
        editor('TEMPLATE A', { historyKey: 'a' });
        await wrapper.setProps({ modelValue: 'TEMPLATE A edited' });
        await press(undoButton());
        expect(redoButton().attributes('disabled')).toBeUndefined();

        await wrapper.setProps({ historyKey: 'b', modelValue: 'TEMPLATE B' });
        expect(redoButton().attributes('disabled')).toBeDefined();
        await press(redoButton());
        expect(wrapper.props('modelValue')).toBe('TEMPLATE B');
    });

    it('do not reach back into the template open before', async () => {
        editor('TEMPLATE A', { historyKey: 'a' });
        await wrapper.setProps({ modelValue: 'TEMPLATE A edited' });
        expect(undoButton().attributes('disabled')).toBeUndefined();

        await wrapper.setProps({ historyKey: 'b', modelValue: 'TEMPLATE B' });
        expect(undoButton().attributes('disabled')).toBeDefined();
        await press(undoButton());
        expect(wrapper.props('modelValue')).toBe('TEMPLATE B');
    });

    it('work the same in an ICS template', async () => {
        editor('Hello {{display_name}}', { grammar: icsGrammar({ display_name: 'Short rank and username' }) });
        await selectVisual(0, 5);
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('[b]Hello[/b] {{display_name}}');

        await press(undoButton());
        expect(wrapper.props('modelValue')).toBe('Hello {{display_name}}');
        await press(redoButton());
        expect(wrapper.props('modelValue')).toBe('[b]Hello[/b] {{display_name}}');
    });
});

describe('Windows line ends', () => {
    const body = 'one\r\ntwo\r\n{{#troopers}}x{{/troopers}}\r\nafter';

    it('offers the codes for where the Source tab\'s cursor really is', async () => {
        editor(body);
        await openMode('source');
        const place = 'one\ntwo\n{{#troopers}}x{{/troopers}}\na'.length;
        source().focus();
        source().setSelectionRange(place, place);
        source().dispatchEvent(new Event('select'));
        await wrapper.get('[data-testid="tool-code"]').trigger('click');
        await flushPromises();

        expect(document.querySelector('[data-testid="code-pick-troopers"]')).not.toBeNull();
        expect(document.querySelector('[data-testid="code-pick-name"]')).toBeNull();
    });

    it('carries a selection from the visual mode to the same text in the Source tab', async () => {
        editor(body);
        await selectVisual(body.indexOf('two'), body.indexOf('two') + 3);
        await openMode('source');

        expect(source().value.slice(source().selectionStart, source().selectionEnd)).toBe('two');
    });
});

describe('opening another template', () => {
    it('puts the cursor at its end, not where it was in the one before', async () => {
        editor('a long first template', { historyKey: 'a' });
        await selectVisual(2, 6);
        await wrapper.setProps({ historyKey: 'b', modelValue: 'b' });
        await wrapper.get('[data-testid="tool-table"]').trigger('click');
        await flushPromises();

        expect(wrapper.props('modelValue').startsWith('b[table]')).toBe(true);
    });
});

describe('the divider line', () => {
    it('puts a divider line in at the cursor from the toolbar, drawn as a line', async () => {
        editor('ab');
        await selectVisual(1, 1);
        await wrapper.get('[data-testid="tool-divider"]').trigger('click');
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('a\n[hr][/hr]\nb');
        expect(wrapper.find('[data-testid="template-visual"] hr').exists()).toBe(true);
    });
});

describe('the menus', () => {
    it('links the selection, and says what is wrong with an address it will not use, in the open menu', async () => {
        editor('see here');
        await selectVisual(4, 8);
        await wrapper.get('[data-testid="tool-link"]').trigger('click');
        await flushPromises();
        const address = document.querySelector('[data-testid="tool-link-address"]');

        address.value = 'https://7cav.us/a]b';
        address.dispatchEvent(new Event('input'));
        await flushPromises();
        document.querySelector('[data-testid="tool-link-add"]').click();
        await flushPromises();
        expect(changes()).toHaveLength(0);
        expect(document.querySelector('[data-testid="tool-link-refusal"]').textContent).toContain('no [ ] or {{ }}');

        address.value = 'https://7cav.us';
        address.dispatchEvent(new Event('input'));
        await flushPromises();
        document.querySelector('[data-testid="tool-link-add"]').click();
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('see [url=https://7cav.us]here[/url]');
    });

    it('puts the live roll call image in', async () => {
        editor('');
        await wrapper.get('[data-testid="tool-image"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="tool-image-rc"]').click();
        await flushPromises();

        expect(wrapper.props('modelValue')).toBe('[img]{{rc_image}}[/img]');
        expect(surface().querySelector('.tpl-image').textContent).toBe('Image: Signed RC image');
    });

    it('says a colour is not one the forum takes only when that is the reason', async () => {
        editor('[TABLE][TR][TD]a[/TD][TD]b[/TD][/TR][/TABLE]');
        await selectVisual(15, 25);
        await wrapper.get('[data-testid="tool-color"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="tool-color-red"]').click();
        await flushPromises();

        expect(document.querySelector('[data-testid="tool-color-refusal"]').textContent).toContain('cannot cross');
    });
});

describe('the length limit', () => {
    it('refuses an edit that would take the template past it, in the server\'s words', async () => {
        editor('123456789', { maxLength: 10 });
        await selectVisual(0, 9);
        await wrapper.get('[data-testid="tool-bold"]').trigger('click');
        await flushPromises();

        expect(changes()).toHaveLength(0);
        expect(wrapper.get('[data-testid="template-refusal"]').text()).toBe('A template can be at most 10 characters.');
    });

    it('counts characters as the server does, so an emoji is one', () => {
        editor('😀'.repeat(10), { maxLength: 10 });

        expect(wrapper.find('[data-testid="template-problem"]').exists()).toBe(false);
    });
});

describe('a save the server refused', () => {
    it('marks the editor invalid and describes it by the page\'s message', () => {
        editor('fine', { errorId: 'template-server-error' });

        expect(surface().getAttribute('aria-invalid')).toBe('true');
        expect(surface().getAttribute('aria-describedby')).toBe('template-server-error');
        expect(source().getAttribute('aria-describedby')).toBe('template-server-error');
    });
});

describe('while read-only', () => {
    it('cannot be typed into, and its buttons are off', () => {
        editor('x', { disabled: true });

        expect(surface().getAttribute('contenteditable')).toBe('false');
        expect(wrapper.get('[data-testid="tool-bold"]').attributes('disabled')).toBeDefined();
    });
});

describe('dragging a column narrower or wider (18DEC26)', () => {
    const TABLE = '[TABLE][TR][TH]#[/TH][TH]Name[/TH][TH]Signed RC[/TH][/TR]{{#troopers}}[TR][TD]{{n}}[/TD][TD]{{name}}[/TD][TD]{{rc}}[/TD][/TR]{{/troopers}}[/TABLE]';

    // The surface laid out as a browser would: a table 600px wide, its three columns 200px each.
    function layOut() {
        const table = surface().querySelector('table');
        table.getBoundingClientRect = () => ({ left: 0, right: 600, width: 600, top: 0, bottom: 100, height: 100 });
        for (const row of table.querySelectorAll('tr')) {
            [...row.querySelectorAll('td, th')].forEach((cell, at) => {
                cell.getBoundingClientRect = () => ({ left: at * 200, right: (at + 1) * 200, width: 200, top: 0, bottom: 20, height: 20 });
            });
        }

        return table;
    }

    const pointer = (target, type, clientX) => target.dispatchEvent(new PointerEvent(type, { bubbles: true, cancelable: true, clientX, button: 0, pointerId: 1, pointerType: 'mouse' }));

    it('writes the widths on the first row as percentages, as the forum editor does', async () => {
        editor(TABLE);
        const table = layOut();
        const name = table.querySelectorAll('th')[1];

        pointer(name, 'pointermove', 198);
        expect(surface().style.cursor).toBe('col-resize');
        pointer(name, 'pointerdown', 198);
        pointer(name, 'pointermove', 98);
        pointer(name, 'pointerup', 98);
        await flushPromises();

        expect(changes().at(-1)[0]).toBe(TABLE.replace('[TH]#', '[TH width="16.67%"]#').replace('[TH]Name', '[TH width="50%"]Name').replace('[TH]Signed', '[TH width="33.33%"]Signed'));
    });

    it('keeps a column at least 24px wide', async () => {
        editor(TABLE);
        const table = layOut();
        const first = table.querySelector('th');

        pointer(first, 'pointerdown', 200);
        pointer(first, 'pointermove', -500);
        pointer(first, 'pointerup', -500);
        await flushPromises();

        expect(changes().at(-1)[0]).toContain('[TH width="4%"]#');
        expect(changes().at(-1)[0]).toContain('[TH width="62.67%"]Name');
    });

    it('changes nothing for a click on a line without a drag, nor away from a line', async () => {
        editor(TABLE);
        const table = layOut();
        const name = table.querySelectorAll('th')[1];

        pointer(name, 'pointerdown', 200);
        pointer(name, 'pointerup', 200);
        pointer(name, 'pointermove', 100);
        expect(surface().style.cursor).toBe('');
        await flushPromises();

        expect(changes()).toEqual([]);
    });

    it('takes the widths away again on a double click on a line', async () => {
        editor(TABLE.replace('[TH]#', '[TH width="10%"]#').replace('[TH]Name', '[TH width="60%"]Name'));
        const table = layOut();

        table.querySelector('th').dispatchEvent(new MouseEvent('dblclick', { bubbles: true, cancelable: true, clientX: 200 }));
        await flushPromises();

        expect(changes().at(-1)[0]).toBe(TABLE);
    });

    it('is not offered while the editor is disabled', async () => {
        editor(TABLE, { disabled: true });
        const table = layOut();

        pointer(table.querySelector('th'), 'pointermove', 200);

        expect(surface().style.cursor).toBe('');
    });
});
