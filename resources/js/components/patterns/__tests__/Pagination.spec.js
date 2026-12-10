import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import Pagination from '../Pagination.vue';

const pager = (props) => mount(Pagination, { props: { total: 1284, page: 1, perPage: 25, ...props } });

describe('Pagination', () => {
    it('says which rows show out of how many', () => {
        expect(pager().get('[data-testid="page-range"]').text()).toBe('1–25 of 1,284');
        expect(pager({ page: 52 }).get('[data-testid="page-range"]').text()).toBe('1,276–1,284 of 1,284');
        expect(pager({ total: 0 }).get('[data-testid="page-range"]').text()).toBe('No rows');
    });

    it('steps a page back and forward, and stops at either end', async () => {
        const first = pager();
        expect(first.get('[data-testid="page-prev"]').attributes('disabled')).toBeDefined();
        await first.get('[data-testid="page-next"]').trigger('click');
        expect(first.emitted('update:page').at(-1)).toEqual([2]);

        const last = pager({ page: 52 });
        expect(last.get('[data-testid="page-next"]').attributes('disabled')).toBeDefined();
        await last.get('[data-testid="page-prev"]').trigger('click');
        expect(last.emitted('update:page').at(-1)).toEqual([51]);
    });

    it('goes back to the first page when the rows per page change', async () => {
        const wrapper = pager({ page: 4 });
        await wrapper.get('select[data-testid="page-size"]').setValue('100');

        expect(wrapper.emitted('update:perPage').at(-1)).toEqual([100]);
        expect(wrapper.emitted('update:page').at(-1)).toEqual([1]);
    });

    it('moves to the new last page when the rows shrink under it', async () => {
        const wrapper = pager({ page: 52 });
        await wrapper.setProps({ total: 30 });

        expect(wrapper.emitted('update:page').at(-1)).toEqual([2]);
    });
});
