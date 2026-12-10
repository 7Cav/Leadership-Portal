import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { DRIVE_STATUS } from '@/lib/counseling';
import { STATUS } from '@/lib/reportRollup';
import { TROOPER_STATUS, trooperStatusOf } from '@/lib/roster';
import { planStatus } from '@/lib/trainingPlan';
import { Badge, badgeVariants } from '../badge';
import { Button, buttonVariants } from '../button';
import { Kbd } from '../kbd';
import { TableHead } from '../table';
import { Tabs, TabsList, TabsTrigger } from '../tabs';

// The ui primitives as foundation A, "Field manual" (Story 10.2): the API the pages build on. How they look is for the
// eye in Storybook (UI/*); this pins what they do.

describe('Button', () => {
    it('is secondary at the medium size unless told otherwise', () => {
        const button = mount(Button, { slots: { default: 'Save' } });

        expect(button.element.tagName).toBe('BUTTON');
        expect(button.attributes('data-variant')).toBe('secondary');
        expect(button.attributes('data-size')).toBe('md');
    });

    it.each(['primary', 'secondary', 'ghost', 'danger', 'link'])('has the %s variant', (variant) => {
        expect(buttonVariants({ variant })).not.toBe(buttonVariants({ variant: 'unknown' }));
    });

    it('drops the old variant names, so nothing can quietly fall back to no look', () => {
        for (const old of ['default', 'destructive', 'outline']) {
            expect(buttonVariants({ variant: old })).toBe(buttonVariants({ variant: 'unknown' }));
        }
    });

    it('shows a spinner while loading, and cannot be pressed', () => {
        const button = mount(Button, { props: { loading: true }, slots: { default: 'Send' } });

        expect(button.attributes('aria-busy')).toBe('true');
        expect(button.attributes('disabled')).toBeDefined();
        expect(button.find('[data-slot="button-spinner"]').exists()).toBe(true);
    });

    it('fills its row when block', () => {
        expect(mount(Button, { props: { block: true } }).classes()).toContain('w-full');
    });

    it('renders a link with the same look when given an href', () => {
        const link = mount(Button, { props: { href: '/roster', variant: 'primary' }, slots: { default: 'Open the roster' } });

        expect(link.element.tagName).toBe('A');
        expect(link.attributes('href')).toBe('/roster');
        expect(link.attributes('data-variant')).toBe('primary');
        expect(link.attributes('type')).toBeUndefined();
    });

    it.each([
        ['a button', {}],
        ['a link', { href: '/roster' }],
    ])("hands a press on %s to the caller's own click handler", (_, props) => {
        const onClick = vi.fn();
        const button = mount(Button, { props, attrs: { onClick }, slots: { default: 'Try again' }, attachTo: document.body });

        button.element.click();
        expect(onClick).toHaveBeenCalledTimes(1);

        button.unmount();
    });

    it.each([
        ['a loading button', { loading: true }],
        ['a disabled link', { href: '/roster', disabled: true }],
        ['a loading link', { href: '/roster', loading: true }],
    ])("does not hand a press on %s to the caller's click handler", (_, props) => {
        const onClick = vi.fn();
        const button = mount(Button, { props, attrs: { onClick }, slots: { default: 'Send' }, attachTo: document.body });

        button.element.click();
        expect(onClick).not.toHaveBeenCalled();

        button.unmount();
    });

    it('leaves Enter alone on a link that can be followed', () => {
        const link = mount(Button, { props: { href: '/roster' }, slots: { default: 'Open the roster' }, attachTo: document.body });
        const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });

        link.element.dispatchEvent(enter);
        expect(enter.defaultPrevented).toBe(false);

        link.unmount();
    });

    it('cannot be followed by click, middle-click or Enter when a disabled link', async () => {
        const link = mount(Button, { props: { href: '/roster', disabled: true }, slots: { default: 'Open the roster' }, attachTo: document.body });

        expect(link.attributes('aria-disabled')).toBe('true');
        expect(link.attributes('tabindex')).toBe('-1');

        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        link.element.dispatchEvent(click);
        expect(click.defaultPrevented).toBe(true);

        const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        link.element.dispatchEvent(enter);
        expect(enter.defaultPrevented).toBe(true);

        const middle = new MouseEvent('auxclick', { button: 1, bubbles: true, cancelable: true });
        link.element.dispatchEvent(middle);
        expect(middle.defaultPrevented).toBe(true);

        link.unmount();
    });
});

describe('Badge', () => {
    it.each(['good', 'neutral', 'info', 'bad', 'warn', 'gold'])('has the %s tone', (variant) => {
        const badge = mount(Badge, { props: { variant }, slots: { default: 'Sent' } });

        expect(badge.attributes('data-variant')).toBe(variant);
        expect(badge.classes()).toContain('rounded-full');
    });

    it('drops the old tone names, so nothing can quietly fall back to no look', () => {
        for (const old of REMOVED.Badge) {
            expect(badgeVariants({ variant: old })).toBe(badgeVariants({ variant: 'unknown' }));
        }
    });

    it('is neutral unless told otherwise', () => {
        expect(mount(Badge, { slots: { default: 'Expired' } }).attributes('data-variant')).toBe('neutral');
    });
});

describe('Kbd', () => {
    it('renders a key', () => {
        const kbd = mount(Kbd, { slots: { default: '⌘K' } });

        expect(kbd.element.tagName).toBe('KBD');
        expect(kbd.text()).toBe('⌘K');
    });
});

// cn() must know the portal's type steps: unregistered, twMerge reads `text-caption` as a colour and drops it, or the
// real colour beside it.
describe('class merging', () => {
    it('keeps both the size and the colour on a rendered button and badge', () => {
        const danger = mount(Button, { props: { variant: 'danger', size: 'sm' } }).classes();
        const badge = mount(Badge, { props: { variant: 'info' } }).classes();

        expect(danger).toEqual(expect.arrayContaining(['text-caption', 'text-destructive']));
        expect(badge).toEqual(expect.arrayContaining(['text-caption', 'text-info']));
    });

    it("lets a caller's colour sit beside the size", () => {
        const button = mount(Button, { props: { variant: 'ghost' }, attrs: { class: 'text-destructive' } }).classes();

        expect(button).toEqual(expect.arrayContaining(['text-body', 'text-destructive']));
    });
});

describe('TableHead', () => {
    it('announces the sort order of a sortable column, and nothing on one that does not sort', () => {
        expect(mount(TableHead, { props: { sort: 'ascending' } }).attributes('aria-sort')).toBe('ascending');
        expect(mount(TableHead).attributes('aria-sort')).toBeUndefined();
    });
});

describe('Tabs', () => {
    it('shows a count beside a tab, toned when asked', () => {
        const tabs = mount({
            components: { Tabs, TabsList, TabsTrigger },
            template: `
                <Tabs default-value="all">
                    <TabsList>
                        <TabsTrigger value="all" :count="1184">All troopers</TabsTrigger>
                        <TabsTrigger value="unplaced" :count="3" count-tone="warn">Unplaced</TabsTrigger>
                    </TabsList>
                </Tabs>`,
        });
        const counts = tabs.findAll('[data-slot="tabs-count"]');

        expect(counts.map((count) => count.text())).toEqual(['1,184', '3']);
        expect(counts[0].attributes('data-tone')).toBe('neutral');
        expect(counts[1].attributes('data-tone')).toBe('warn');
    });

    it('shows a count of zero, and no pill without a count', () => {
        const tabs = mount({
            components: { Tabs, TabsList, TabsTrigger },
            template: `
                <Tabs default-value="all">
                    <TabsList>
                        <TabsTrigger value="all">All troopers</TabsTrigger>
                        <TabsTrigger value="unplaced" :count="0">Unplaced</TabsTrigger>
                    </TabsList>
                </Tabs>`,
        });

        expect(tabs.findAll('[data-slot="tabs-count"]').map((count) => count.text())).toEqual(['0']);
    });

    it('underlines by default and offers the boxed look for in-panel switches', () => {
        const boxed = mount({
            components: { Tabs, TabsList, TabsTrigger },
            template: '<Tabs default-value="edit"><TabsList variant="boxed"><TabsTrigger value="edit">Edit</TabsTrigger></TabsList></Tabs>',
        });
        const underline = mount({
            components: { Tabs, TabsList, TabsTrigger },
            template: '<Tabs default-value="edit"><TabsList><TabsTrigger value="edit">Edit</TabsTrigger></TabsList></Tabs>',
        });

        expect(boxed.find('[data-slot="tabs-list"]').attributes('data-variant')).toBe('boxed');
        expect(underline.find('[data-slot="tabs-list"]').attributes('data-variant')).toBe('underline');
    });

    // The marker sat a pixel past the row, so the row scrolled up and down by that pixel and showed a scrollbar nub
    // (Story 10.7 story match): the row scrolls only sideways, and the marker sits inside it.
    it('keeps the underline row from scrolling up and down', () => {
        const underline = mount({
            components: { Tabs, TabsList, TabsTrigger },
            template: '<Tabs default-value="edit"><TabsList><TabsTrigger value="edit">Edit</TabsTrigger></TabsList></Tabs>',
        });

        const list = underline.get('[data-slot="tabs-list"]');
        expect(list.classes()).toEqual(expect.arrayContaining(['overflow-x-auto', 'overflow-y-hidden']));
        expect(list.classes()).not.toContain('border-b');
        expect(underline.get('[data-slot="tabs-trigger"]').classes()).toContain('after:bottom-0');
        expect(underline.get('[data-slot="tabs-trigger"]').classes()).not.toContain('after:-bottom-px');
    });
});

// Every Button and Badge in the portal is on a name the primitives still have: a removed name renders with no look at
// all, silently. Tags are read whole (a `>` inside an attribute does not end one), and the tone tables in scripts and
// lib/ are checked as well as the templates.
const REMOVED = {
    Button: ['default', 'destructive', 'outline'],
    Badge: ['default', 'destructive', 'outline', 'secondary', 'success', 'warning', 'danger'],
};

// Each opening <Button>/<Badge> tag in a source, read to its closing `>` outside quotes.
function tagsIn(source, component) {
    const tags = [];
    for (const match of source.matchAll(new RegExp(`<${component}(?=[\\s/>])`, 'g'))) {
        let quote = null;
        for (let i = match.index; i < source.length; i++) {
            const c = source[i];
            if (quote) {
                if (c === quote) quote = null;
            } else if (c === '"' || c === "'") {
                quote = c;
            } else if (c === '>') {
                tags.push(source.slice(match.index, i + 1));
                break;
            }
        }
    }
    return tags;
}

function offendersIn(source, component) {
    return tagsIn(source, component).filter((tag) => {
        const variant = tag.match(/\svariant="([^"]+)"/)?.[1];
        // A literal compared against (`status === 'success'`) is data, not a variant the badge is given.
        const bound = (tag.match(/\s:variant="([^"]+)"/)?.[1] ?? '').replace(/[!=]==?\s*'[^']*'|'[^']*'\s*[!=]==?/g, '');
        return REMOVED[component].includes(variant) || REMOVED[component].some((name) => bound.includes(`'${name}'`));
    });
}

describe('callers', () => {
    const files = import.meta.glob(['../../../**/*.vue', '!../../../stories/rework/**'], { query: '?raw', import: 'default', eager: true });
    const libs = import.meta.glob(['../../../lib/*.js'], { query: '?raw', import: 'default', eager: true });

    it('reads past a > inside an attribute', () => {
        expect(offendersIn('<Button v-if="a > 1" variant="outline">x</Button>', 'Button')).toHaveLength(1);
        expect(offendersIn('<Badge @click="() => go()" :variant="ok ? \'success\' : \'good\'">x</Badge>', 'Badge')).toHaveLength(1);
    });

    it('reads a compared literal as data, not a variant', () => {
        expect(offendersIn('<Badge :variant="status === \'success\' ? \'good\' : \'warn\'">x</Badge>', 'Badge')).toEqual([]);
        expect(offendersIn('<Badge :variant="status === \'sent\' ? \'success\' : \'warn\'">x</Badge>', 'Badge')).toHaveLength(1);
    });

    it.each(Object.keys(REMOVED))('use no removed %s variant in a template', (component) => {
        const offenders = Object.entries(files).flatMap(([path, source]) =>
            offendersIn(source, component).map((tag) => `${path}: ${tag.replace(/\s+/g, ' ')}`),
        );

        expect(offenders).toEqual([]);
    });

    // Badge tone tables: `variant: 'warning'`, `tone: 'danger'`, `RC_TONE = { ok: 'success' }`. Button-only names
    // (`variant: 'outline'` in a Toggle or Sidebar definition) live in components/ui, which is left out.
    it('keep the tone tables in scripts and lib/ on Badge tones', () => {
        const old = '(default|destructive|outline|secondary|success|warning|danger)';
        const pattern = new RegExp(`(?:variant|tone)\\s*:\\s*'${old}'|_TONE\\s*=\\s*\\{[^}]*'${old}'`, 'g');
        const scripts = Object.entries(files)
            .filter(([path]) => !path.includes('/components/ui/'))
            .map(([path, source]) => [path, source.split('<template')[0]]);
        const offenders = [...scripts, ...Object.entries(libs)].flatMap(([path, source]) =>
            [...source.matchAll(pattern)].map(([hit]) => `${path}: ${hit}`),
        );

        expect(offenders).toEqual([]);
    });

    it('resolve every exported status table to a Badge tone', () => {
        const isTone = (variant) => badgeVariants({ variant }) !== badgeVariants({ variant: 'unknown' });
        const tones = [
            ...Object.values(DRIVE_STATUS).map((status) => status.tone),
            ...Object.values(STATUS).map((status) => status.variant),
            ...Object.values(TROOPER_STATUS).map((status) => status.variant),
            trooperStatusOf('bogus').variant,
            ...['none', 'pending', 'approved', 'returned', 'bogus'].map((status) => planStatus(status).variant),
        ];

        expect(tones.filter((tone) => !isTone(tone))).toEqual([]);
    });

    it('keep the ui primitives off the removed Button names', () => {
        const ui = import.meta.glob(['../**/*.vue', '../**/*.ts'], { query: '?raw', import: 'default', eager: true });
        const offenders = Object.entries(ui).flatMap(([path, source]) =>
            [...source.matchAll(/buttonVariants\(\{[^}]*variant:\s*['"](default|destructive|outline)['"]/g)].map(([hit]) => `${path}: ${hit}`),
        );

        expect(offenders).toEqual([]);
    });
});
