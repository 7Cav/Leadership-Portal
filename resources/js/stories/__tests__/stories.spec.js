import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { composeStories, setProjectAnnotations } from '@storybook/vue3';
import preview from '../../../../.storybook/preview.js';

// Every story in Storybook (#795) mounts, in light and in dark, without throwing or a Vue warning. How a story looks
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
});

for (const theme of ['light', 'dark']) {
    describe(`every story renders (${theme})`, () => {
        let warn;

        beforeAll(() => {
            warn = vi.spyOn(console, 'warn');
        });

        for (const [path, file] of Object.entries(files)) {
            const stories = composeStories(file, { initialGlobals: { theme } });

            for (const [name, Story] of Object.entries(stories)) {
                it(`${path.replace('../../', '')} › ${name}`, async () => {
                    warn.mockClear();

                    const wrapper = mount(Story, { attachTo: document.body });
                    await flushPromises();

                    expect(document.documentElement.classList.contains('dark')).toBe(theme === 'dark');
                    expect(document.body.innerHTML.trim()).not.toBe('');
                    expect(warn.mock.calls.filter(([message]) => String(message).includes('[Vue warn]'))).toEqual([]);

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
