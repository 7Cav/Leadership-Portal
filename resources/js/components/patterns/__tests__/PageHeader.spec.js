import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import PageHeader from '../PageHeader.vue';

vi.mock('@inertiajs/vue3', () => ({ Link: { props: ['href'], template: '<a :href="href"><slot /></a>' } }));

describe('PageHeader', () => {
    it('shows the crumbs, linking all but where you are, the title and the meta line', () => {
        const wrapper = mount(PageHeader, {
            props: { title: 'Roster', crumbs: [{ label: '1-7', href: '/roster/2' }, { label: 'Alpha', href: '/roster/3' }, { label: 'Roster' }] },
            slots: { meta: 'Synced 06:00Z' },
        });

        expect(wrapper.findAll('nav a').map((a) => a.attributes('href'))).toEqual(['/roster/2', '/roster/3']);
        expect(wrapper.get('[aria-current="page"]').text()).toBe('Roster');
        expect(wrapper.get('h1').text()).toBe('Roster');
        expect(wrapper.get('h1').classes()).toContain('text-page-title');
        expect(wrapper.text()).toContain('Synced 06:00Z');
    });

    it('places the actions, a notice and tabs only when given', () => {
        const bare = mount(PageHeader, { props: { title: 'Home' } });
        expect(bare.find('nav').exists()).toBe(false);
        expect(bare.find('[data-slot="page-actions"]').exists()).toBe(false);

        const full = mount(PageHeader, { props: { title: 'Home' }, slots: { actions: '<button>New</button>', notice: '<p>Notice</p>', tabs: '<p>Tabs</p>' } });
        expect(full.get('[data-slot="page-actions"]').text()).toBe('New');
        expect(full.text()).toContain('Notice');
        expect(full.text()).toContain('Tabs');
    });

    it('puts the actions on the title row, top right, with no rule under the header (Story 10.7 story match)', () => {
        const wrapper = mount(PageHeader, { props: { title: '1st Platoon' }, slots: { meta: 'Synced', actions: '<button>Export</button>' } });

        const row = wrapper.get('[data-slot="page-title-row"]');
        expect(row.classes()).toContain('items-start');
        expect(row.classes()).toContain('justify-between');
        expect(row.find('h1').exists()).toBe(true);
        expect(row.find('[data-slot="page-actions"]').exists()).toBe(true);
        expect(wrapper.get('header').classes()).not.toContain('border-b');
    });

    it('lets a long row of actions wrap on a phone instead of widening the page', () => {
        const wrapper = mount(PageHeader, { props: { title: 'Roster sync' }, slots: { actions: '<button>LOA sync</button><button>Sync now</button>' } });

        expect(wrapper.get('[data-slot="page-actions"]').classes()).toEqual(expect.arrayContaining(['flex-wrap', 'max-w-full']));
    });
});
