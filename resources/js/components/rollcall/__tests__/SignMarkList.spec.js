import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import SignMarkList from '../SignMarkList.vue';

const trooper = (id, rollcall = null, status = null) => ({ id, displayName: `Trooper ${id}`, rollcall, status, loa: null });

describe('SignMarkList', () => {
    it('counts only the rows that still need a choice, though a row settled on this visit stays in the open list (Story 10.12 review findings)', async () => {
        const wrapper = mount(SignMarkList, { props: { troopers: [trooper(1), trooper(2)], editable: true } });
        expect(wrapper.get('[data-testid="needs-look-count"]').text()).toBe('2');

        await wrapper.setProps({ troopers: [trooper(1, 'will_attend', 'present'), trooper(2)] });

        expect(wrapper.get('[data-testid="needs-look-count"]').text()).toBe('1');
        expect(wrapper.findAll('[data-trooper]').map((row) => row.attributes('data-trooper'))).toContain('1');
    });
});
