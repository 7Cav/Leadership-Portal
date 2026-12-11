import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import SignMarkList from '../SignMarkList.vue';

const trooper = (id, rollcall = null, status = null) => ({ id, displayName: `Trooper ${id}`, rollcall, status, loa: null });

describe('SignMarkList', () => {
    it('keeps a row settled on this visit in the open list, and folds the rest under "Both chosen" (Story 10.12 review findings)', async () => {
        const wrapper = mount(SignMarkList, { props: { troopers: [trooper(1), trooper(2), trooper(3, 'will_attend', 'present')], editable: true } });
        expect(wrapper.get('[data-testid="settled-count"]').text()).toBe('1');

        await wrapper.setProps({ troopers: [trooper(1, 'will_attend', 'present'), trooper(2), trooper(3, 'will_attend', 'present')] });

        expect(wrapper.get('[data-testid="open-list"]').findAll('[data-trooper]').map((row) => row.attributes('data-trooper'))).toEqual(['1', '2']);
        expect(wrapper.get('[data-testid="settled-count"]').text()).toBe('1');
    });

    it('keeps the list to the story\'s three columns: no filter, bulk actions or keys of its own (Story 10.12 story match)', () => {
        const wrapper = mount(SignMarkList, { props: { troopers: [trooper(1)], editable: true } });

        for (const id of ['sign-mark-filter', 'needs-look-count', 'mark-all-present', 'mark-rest-missed', 'use-last-week', 'keyboard-card']) {
            expect(wrapper.find(`[data-testid="${id}"]`).exists()).toBe(false);
        }
    });
});
