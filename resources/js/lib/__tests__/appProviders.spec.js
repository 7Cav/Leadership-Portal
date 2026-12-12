import { afterEach, describe, expect, it } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';
import { mount } from '@vue/test-utils';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { withAppProviders } from '../appProviders';

// html keeps a stable scrollbar gutter (app.css), so a menu that locks page scroll must not also pad <body> for the
// scrollbar: that pushed the whole page left by a scrollbar's width while the menu was open.

const Menu = defineComponent({
    props: { open: Boolean },
    setup: (props) => () =>
        h(DropdownMenu, { open: props.open }, () => [
            h(DropdownMenuTrigger, null, () => 'Unit'),
            h(DropdownMenuContent, null, () => h(DropdownMenuItem, null, () => '1st Battalion')),
        ]),
});

const Wrapped = defineComponent({
    props: { open: Boolean },
    setup: (props) => () => withAppProviders(() => h(Menu, { open: props.open })),
});

async function openMenu(root) {
    const wrapper = mount(root, { props: { open: false }, attachTo: document.body });
    await wrapper.setProps({ open: true });
    await nextTick();

    return wrapper;
}

afterEach(() => {
    document.body.innerHTML = '';
    document.body.removeAttribute('style');
});

describe('withAppProviders', () => {
    it('locks page scroll for an open menu without padding the page for the scrollbar', async () => {
        const wrapper = await openMenu(Wrapped);

        expect(document.body.style.overflow).toBe('hidden');
        expect(document.body.style.paddingRight).toBe('0px');
        wrapper.unmount();
    });

    it('is needed: without it the menu pads the page by the scrollbar width', async () => {
        const wrapper = await openMenu(Menu);

        expect(document.body.style.paddingRight).not.toBe('');
        expect(document.body.style.paddingRight).not.toBe('0px');
        wrapper.unmount();
    });
});
