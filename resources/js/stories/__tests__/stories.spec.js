import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { composeStories, setProjectAnnotations } from '@storybook/vue3';
import preview from '../../../../.storybook/preview.js';
import { tokenGroups } from '../tokens.js';

// Every story in Storybook (#795) mounts, in light and in dark, without throwing, a warning or an error. How a story looks
// is for the eye in Storybook; this proves each one still renders as the components change under it.

// Inside Storybook the Inertia stand-in is a Vite alias (.storybook/vite.config.js); here it is a module mock.
vi.mock('@inertiajs/vue3', () => import('../../../../.storybook/mocks/inertia.js'));

setProjectAnnotations(preview);

const files = import.meta.glob('../../**/*.stories.js', { eager: true });

// Reka renders overlays into a portal on <body>, so each test clears what the last one left.
afterEach(() => {
    document.body.innerHTML = '';
    document.documentElement.classList.remove('dark');
});

describe('story files', () => {
    it('finds the stories', () => {
        expect(Object.keys(files).length).toBeGreaterThan(0);
    });

    it('has a story file beside every ui/ primitive', () => {
        // Each shadcn-vue primitive is a directory with an index.ts.
        const primitives = Object.keys(import.meta.glob('../../components/ui/*/index.ts')).map((path) => path.split('/').at(-2));

        expect(primitives.length).toBeGreaterThan(0);

        const missing = primitives.filter(
            (name) => !Object.keys(files).some((path) => path.startsWith(`../../components/ui/${name}/`)),
        );

        expect(missing).toEqual([]);
    });

    // The overlays keep a story that renders them open on load (the render test below checks it really is open).
    it.each(['alert-dialog', 'command', 'dialog', 'dropdown-menu', 'popover', 'sheet', 'tooltip'])('has an Open story for %s', (name) => {
        const [, file] = Object.entries(files).find(([path]) => path.startsWith(`../../components/ui/${name}/`)) ?? [];

        expect(Object.keys(composeStories(file ?? {})).some((story) => /Open$/.test(story))).toBe(true);
    });

    // The Foundations page lists every colour token app.css declares, and nothing it does not (Foundations.stories.js
    // shows --radius and --shadow-floating on their own).
    it('lists every colour token from app.css on the Foundations page', () => {
        // Vitest runs from the project root.
        const appCss = readFileSync(join(process.cwd(), 'resources/css/app.css'), 'utf8');
        const root = appCss.match(/^:root \{([\s\S]*?)^\}/m)[1];
        const declared = [...root.matchAll(/^\s*--([a-z0-9-]+):/gm)].map(([, name]) => name).filter((name) => !['radius', 'shadow-floating'].includes(name));

        expect(tokenGroups.flatMap((group) => group.tokens).sort()).toEqual(declared.sort());
    });
});

for (const theme of ['light', 'dark']) {
    describe(`every story renders (${theme})`, () => {
        let warn;
        let error;

        beforeAll(() => {
            warn = vi.spyOn(console, 'warn');
            error = vi.spyOn(console, 'error');
        });

        for (const [path, file] of Object.entries(files)) {
            const stories = composeStories(file, { initialGlobals: { theme } });

            for (const [name, Story] of Object.entries(stories)) {
                it(`${path.replace('../../', '')} › ${name}`, async () => {
                    warn.mockClear();
                    error.mockClear();

                    const wrapper = mount(Story, { attachTo: document.body });
                    await flushPromises();

                    expect(document.documentElement.classList.contains('dark')).toBe(theme === 'dark');
                    expect(document.body.innerHTML.trim()).not.toBe('');
                    // Any warning fails, not only Vue's: Reka warns on plain console.warn too (a dialog without a title).
                    expect(warn.mock.calls).toEqual([]);
                    expect(error.mock.calls).toEqual([]);

                    // An overlay's `Open` story shows it open on load (Reka marks it data-state="open", or
                    // "delayed-open" / "instant-open" for a tooltip), so it can be reviewed without clicking.
                    if (/Open$/.test(name)) {
                        expect(document.body.querySelector('[data-state$="open"]')).not.toBeNull();
                    }

                    wrapper.unmount();
                });
            }
        }
    });
}
