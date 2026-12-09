import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { Badge } from '../badge';
import { Button, buttonVariants } from '../button';
import { Kbd } from '../kbd';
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

    it('cannot be followed by click or Enter when a disabled link', async () => {
        const link = mount(Button, { props: { href: '/roster', disabled: true }, slots: { default: 'Open the roster' }, attachTo: document.body });

        expect(link.attributes('aria-disabled')).toBe('true');
        expect(link.attributes('tabindex')).toBe('-1');

        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        link.element.dispatchEvent(click);
        expect(click.defaultPrevented).toBe(true);

        const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        link.element.dispatchEvent(enter);
        expect(enter.defaultPrevented).toBe(true);

        link.unmount();
    });
});

describe('Badge', () => {
    it.each(['good', 'neutral', 'info', 'bad', 'warn', 'gold'])('has the %s tone', (variant) => {
        const badge = mount(Badge, { props: { variant }, slots: { default: 'Sent' } });

        expect(badge.attributes('data-variant')).toBe(variant);
        expect(badge.classes()).toContain('rounded-full');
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
        expect(counts[1].attributes('data-tone')).toBe('warn');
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
});

// Every Button and Badge in the portal is on a name the primitives still have: a removed name renders with no look at
// all, silently. Static attributes are read here; bindings and lookup tables were moved by hand.
describe('callers', () => {
    const files = import.meta.glob(['../../../**/*.vue', '!../../../stories/rework/**'], { query: '?raw', import: 'default', eager: true });
    const removed = { Button: ['default', 'destructive', 'outline'], Badge: ['default', 'destructive', 'outline', 'secondary', 'success', 'warning', 'danger'] };

    it.each(Object.keys(removed))('use no removed %s variant', (component) => {
        const offenders = [];

        for (const [path, source] of Object.entries(files)) {
            for (const [tag] of source.matchAll(new RegExp(`<${component}\\b[^>]*>`, 'g'))) {
                const variant = tag.match(/\svariant="([^"]+)"/)?.[1];
                const bound = tag.match(/\s:variant="([^"]+)"/)?.[1] ?? '';

                if (removed[component].includes(variant) || removed[component].some((name) => bound.includes(`'${name}'`))) {
                    offenders.push(`${path}: ${tag.replace(/\s+/g, ' ')}`);
                }
            }
        }

        expect(offenders).toEqual([]);
    });

    it('keep the ui primitives on the new names too', () => {
        const source = readFileSync(join(process.cwd(), 'resources/js/components/ui/alert-dialog/AlertDialogCancel.vue'), 'utf8');

        expect(source).not.toMatch(/variant: 'outline'/);
    });
});
