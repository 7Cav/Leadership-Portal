import { afterEach, describe, expect, it } from 'vitest';
import { defineComponent, h, nextTick, ref } from 'vue';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import ShellBarMotion from '../ShellBarMotion.vue';

enableAutoUnmount(afterEach);

// The shell's View as / Act as bars inside the motion wrapper, driven by a mode ref as AppLayout drives it.
function mountBar(start) {
    const mode = ref(start);
    const wrapper = mount(
        defineComponent({
            setup: () => () =>
                h(ShellBarMotion, { mode: mode.value }, () => (mode.value ? h('div', { 'data-testid': `${mode.value}-bar`, id: 'bar' }, mode.value) : null)),
        }),
        { attachTo: document.body },
    );

    return { mode, wrapper };
}

const settle = async () => {
    for (let i = 0; i < 5; i++) await nextTick();
};
const live = (wrapper) => wrapper.find('[data-shell-bar-live]').element;
const ghosts = (wrapper) => wrapper.findAll('[data-shell-bar-ghost]');

describe('ShellBarMotion', () => {
    it('plays nothing for a bar that is there when the page opens', async () => {
        const { wrapper } = mountBar('view');
        await nextTick();

        expect(live(wrapper).style.animation).toBe('');
        expect(wrapper.find('[data-testid="shell-bar-edge"]').exists()).toBe(false);
    });

    it('slides a bar down and runs the edge glow when View as starts', async () => {
        const { mode, wrapper } = mountBar(null);
        mode.value = 'view';
        await settle();

        expect(live(wrapper).style.animation).toBe('var(--animate-motion-slide-down)');
        expect(document.querySelector('[data-testid="shell-bar-edge"]')).not.toBeNull();
    });

    it('slides the tutorial bar down with no edge glow, as its frame stays', async () => {
        const { mode, wrapper } = mountBar(null);
        mode.value = 'tutorial';
        await settle();

        expect(live(wrapper).style.animation).toBe('var(--animate-motion-slide-down)');
        expect(document.querySelector('[data-testid="shell-bar-edge"]')).toBeNull();
    });

    it('swaps bars with a still copy of the old one going out, hidden and without its test ids', async () => {
        const { mode, wrapper } = mountBar('view');
        mode.value = 'act';
        await nextTick();
        await nextTick();

        const [ghost] = ghosts(wrapper);
        expect(ghost.attributes('aria-hidden')).toBe('true');
        expect(ghost.element.style.animation).toBe('var(--animate-motion-swap-out)');
        expect(ghost.find('[data-testid]').exists()).toBe(false);
        expect(ghost.find('#bar').exists()).toBe(false);
        expect(live(wrapper).style.animation).toBe('var(--animate-motion-swap-in)');
        expect(wrapper.find('[data-testid="act-bar"]').exists()).toBe(true);
    });

    it('collapses a copy of the bar that leaves', async () => {
        const { mode, wrapper } = mountBar('act');
        mode.value = null;
        await nextTick();

        expect(ghosts(wrapper)[0].element.style.animation).toBe('var(--animate-motion-collapse)');
        ghosts(wrapper)[0].element.dispatchEvent(new Event('animationend'));
        expect(ghosts(wrapper)).toHaveLength(0);
    });
});
