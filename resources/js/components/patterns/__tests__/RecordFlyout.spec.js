import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, nextTick, ref } from 'vue';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import RecordFlyout from '../RecordFlyout.vue';

enableAutoUnmount(afterEach);

// A page with a row button that opens the flyout, the way a grid does.
const Host = defineComponent({
    components: { RecordFlyout },
    setup: () => ({ open: ref(false) }),
    template: `
        <button data-testid="row" @click="open = true">1st Platoon</button>
        <RecordFlyout v-model:open="open" kind="Platoon" path="1-7 / A" title="1st Platoon"
            :fields="[{ label: 'Leader', value: 'Pike.S' }, { label: 'Game', value: null }]">
            <template #footer><button data-testid="save">Save</button></template>
        </RecordFlyout>`,
});
const inBody = (selector) => document.body.querySelector(selector);

describe('RecordFlyout', () => {
    beforeEach(() => (document.body.innerHTML = ''));

    it('shows the kind and path, the title, the fields that have a value and the footer', async () => {
        mount(RecordFlyout, { props: { open: true, kind: 'Platoon', path: '1-7 / A', title: '1st Platoon', fields: [{ label: 'Leader', value: 'Pike.S' }, { label: 'Game', value: null }] }, slots: { footer: 'Save' }, attachTo: document.body });
        await flushPromises();

        const flyout = inBody('[data-slot="record-flyout"]');
        expect(flyout.textContent).toContain('Platoon · 1-7 / A');
        expect(flyout.querySelector('h2').textContent).toBe('1st Platoon');
        expect([...flyout.querySelectorAll('dt')].map((dt) => dt.textContent)).toEqual(['Leader']);
        expect(flyout.querySelector('[data-slot="sheet-footer"]').textContent).toContain('Save');
    });

    it('closes on Esc and gives focus back to the row that opened it', async () => {
        const wrapper = mount(Host, { attachTo: document.body });
        const row = wrapper.get('[data-testid="row"]');
        row.element.focus();
        await row.trigger('click');
        await flushPromises();
        expect(inBody('[data-slot="record-flyout"]')).not.toBeNull();

        inBody('[data-slot="record-flyout"]').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await flushPromises();
        await nextTick();

        expect(inBody('[data-slot="record-flyout"]')).toBeNull();
        expect(document.activeElement).toBe(row.element);
    });
});
