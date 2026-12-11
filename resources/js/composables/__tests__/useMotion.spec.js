import { describe, expect, it } from 'vitest';
import { defineComponent, h, nextTick, ref } from 'vue';
import { mount } from '@vue/test-utils';
import { replay, stagger, useMotion } from '../useMotion';

describe('useMotion', () => {
    it('replays an animation inline, so a class rewrite on the same press cannot wipe it, and clears it when it ends', () => {
        const el = document.createElement('button');
        replay(el, 'animate-motion-pop');
        expect(el.style.animation).toBe('var(--animate-motion-pop)');

        el.className = 'chosen';
        expect(el.style.animation).toBe('var(--animate-motion-pop)');

        el.dispatchEvent(new Event('animationend'));
        expect(el.style.animation).toBe('');
    });

    it('caps a wave at 20 steps', () => {
        expect(stagger(3)).toEqual({ '--motion-i': 3 });
        expect(stagger(40)).toEqual({ '--motion-i': 20 });
    });

    it('celebrates only when the condition turns true while open, never on load', async () => {
        const runs = [];
        const make = (start) => {
            const done = ref(start);
            const wrapper = mount(
                defineComponent({
                    setup() {
                        useMotion().onTurnsTrue(done, () => runs.push(start));
                        return () => h('div');
                    },
                }),
            );
            return { done, wrapper };
        };

        const already = make(true);
        await nextTick();
        expect(runs).toEqual([]);

        const open = make(false);
        open.done.value = true;
        await nextTick();
        expect(runs).toEqual([false]);

        already.wrapper.unmount();
        open.wrapper.unmount();
    });
});
