import { afterEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import Roadmap from '../Roadmap.vue';

const routerPost = vi.hoisted(() => vi.fn());
const formPost = vi.hoisted(() => vi.fn());

vi.mock('vue-sonner', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const original = await importOriginal();
    const { reactive } = await import('vue');

    const useForm = (initial) => {
        let transform = (data) => data;
        const form = reactive({
            ...structuredClone(initial),
            errors: {},
            processing: false,
            reset: () => Object.assign(form, structuredClone(initial)),
            clearErrors: () => (form.errors = {}),
            transform: (fn) => {
                transform = fn;
                return form;
            },
            post: (url, options) => formPost('post', url, transform(form), options),
            patch: (url, options) => formPost('patch', url, transform(form), options),
        });
        return form;
    };

    return { ...original, Head: { render: () => null }, useForm, router: { post: routerPost, delete: vi.fn() } };
});

const STATUSES = [
    { value: 'idea', label: 'Idea' },
    { value: 'planned', label: 'Planned' },
    { value: 'pre_development', label: 'In pre-development' },
    { value: 'in_development', label: 'In development' },
    { value: 'finished', label: 'Development finished' },
    { value: 'live', label: 'Live' },
];

const item = (id, title, month, extra = {}) => ({ id, title, details: null, month, status: month ? 'planned' : 'idea', epicId: null, issueNumber: null, author: null, mine: false, canChange: false, ...extra });

const ITEMS = [
    item(1, 'Idea one', null, { author: 'Pike.S' }),
    item(2, 'Discord pings', '2026-12', { epicId: 9, issueNumber: 778 }),
    item(3, 'Patch code', '2026-12'),
    item(4, 'Shipped thing', '2026-11', { status: 'live' }),
];

let wrapper;
const mountPage = (props = {}) =>
    (wrapper = mount(Roadmap, {
        props: {
            months: ['2026-11', '2026-12', '2027-01'],
            currentMonth: '2026-12',
            items: ITEMS,
            epics: [{ id: 9, title: 'Discord', details: null, startsMonth: '2027-01', issueNumber: 777 }],
            statuses: STATUSES,
            issueUrl: 'https://github.com/7Cav/Leadership-Portal/issues/',
            canAdd: true,
            canManage: false,
            ...props,
        },
        attachTo: document.body,
    }));

const titles = (column) => wrapper.findAll(`[data-testid="roadmap-column-${column}"] [data-roadmap-card]`).map((card) => card.find('[data-roadmap-title]').text());

const dataTransfer = () => ({ setData: vi.fn(), effectAllowed: '', dropEffect: '' });

afterEach(() => {
    wrapper?.unmount();
    document.body.innerHTML = '';
    vi.clearAllMocks();
});

describe('Roadmap', () => {
    it('shows Topics first, then a column per month named the forum way, with each card in its column under the name of its epic', () => {
        mountPage();

        const headings = wrapper.findAll('[data-testid="roadmap-board"] h2').map((h) => h.text());
        expect(headings).toEqual(['Topics', 'NOV26', 'DEC26', 'JAN27']);
        expect(wrapper.get('[data-testid="roadmap-column-2026-12"] header').text()).toContain('This month');
        // Every month with topics carries its count, this month too.
        expect(wrapper.get('[data-testid="roadmap-count-2026-12"]').text()).toBe('2');
        expect(titles('topics')).toEqual(['Idea one']);
        expect(titles('2026-12')).toEqual(['Discord pings', 'Patch code']);
        expect(wrapper.get('[data-testid="roadmap-status-4"]').text()).toBe('Live');
        // In a month the epic's name heads its cards; the legend gives the month it starts.
        expect(wrapper.get('[data-testid="roadmap-group-2"]').text()).toBe('Discord');
        expect(wrapper.find('[data-testid="roadmap-group-3"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="roadmap-epic-9"]').text()).toContain('JAN27');
    });

    it('shows an epic with no planned topic in the legend only', () => {
        mountPage({ epics: [{ id: 5, title: 'S2 addition', details: null, startsMonth: null, issueNumber: null }] });

        expect(wrapper.find('[data-testid^="roadmap-group-"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="roadmap-epic-5"]').text()).toBe('S2 addition');
    });

    it('filters the cards to one epic, and back to all', async () => {
        mountPage();

        await wrapper.get('[data-testid="roadmap-epic-9"]').trigger('click');
        expect(titles('2026-12')).toEqual(['Discord pings']);
        expect(titles('topics')).toEqual([]);

        await wrapper.get('[data-testid="roadmap-epic-9"]').trigger('click');
        expect(titles('2026-12')).toEqual(['Discord pings', 'Patch code']);
    });

    it('lets only an editor drag a card, while S6 HQ adds topics and epics', () => {
        mountPage();
        expect(wrapper.get('[data-testid="roadmap-card-1"]').attributes('draggable')).toBe('false');
        expect(wrapper.find('[data-testid="roadmap-new-epic"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="roadmap-suggest"]').exists()).toBe(true);
        wrapper.unmount();

        mountPage({ canAdd: false });
        expect(wrapper.find('[data-testid="roadmap-new-epic"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="roadmap-suggest"]').exists()).toBe(false);
    });

    it('opens nothing for a trooper who cannot edit, and gives an editor a pencil on each card', async () => {
        mountPage();
        expect(wrapper.find('[data-testid="roadmap-card-2"] button').exists()).toBe(false);
        wrapper.unmount();

        mountPage({ canManage: true, items: ITEMS.map((i) => ({ ...i, canChange: true })) });
        await wrapper.get('[data-testid="roadmap-edit-2"]').trigger('click');
        expect(document.body.querySelector('[data-testid="roadmap-topic-dialog"]').textContent).toContain('Edit topic');
        expect(document.body.querySelector('[data-testid="roadmap-title"]').value).toBe('Discord pings');
    });

    it('moves a dropped card above the card it lands on, or to the bottom of the column', async () => {
        mountPage({ canManage: true });

        const idea = wrapper.get('[data-testid="roadmap-card-1"]');
        const december = wrapper.get('[data-testid="roadmap-column-2026-12"]');
        const patch = wrapper.get('[data-testid="roadmap-card-3"]').element;
        patch.getBoundingClientRect = () => ({ top: 100, height: 40 });
        wrapper.get('[data-testid="roadmap-card-2"]').element.getBoundingClientRect = () => ({ top: 40, height: 40 });

        await idea.trigger('dragstart', { dataTransfer: dataTransfer() });
        await december.trigger('dragover', { dataTransfer: dataTransfer(), clientY: 110 });
        await december.trigger('drop', { dataTransfer: dataTransfer() });
        expect(routerPost).toHaveBeenLastCalledWith('/roadmap/topics/1/move', { month: '2026-12', index: 1 }, expect.anything());

        await idea.trigger('dragstart', { dataTransfer: dataTransfer() });
        await december.trigger('dragover', { dataTransfer: dataTransfer(), clientY: 500 });
        await december.trigger('drop', { dataTransfer: dataTransfer() });
        expect(routerPost).toHaveBeenLastCalledWith('/roadmap/topics/1/move', { month: '2026-12', index: 2 }, expect.anything());
    });

    it('sends nothing when a card is dropped where it already is', async () => {
        mountPage({ canManage: true });

        const card = wrapper.get('[data-testid="roadmap-card-3"]');
        await card.trigger('dragstart', { dataTransfer: dataTransfer() });
        const december = wrapper.get('[data-testid="roadmap-column-2026-12"]');
        await december.trigger('dragover', { dataTransfer: dataTransfer(), clientY: 500 });
        await december.trigger('drop', { dataTransfer: dataTransfer() });

        expect(routerPost).not.toHaveBeenCalled();
    });

    it('suggests a topic with what was typed', async () => {
        mountPage();

        await wrapper.get('[data-testid="roadmap-suggest"]').trigger('click');
        const title = document.body.querySelector('[data-testid="roadmap-title"]');
        title.value = 'Leave on Home';
        title.dispatchEvent(new Event('input'));
        await wrapper.vm.$nextTick();
        document.body.querySelector('[data-testid="roadmap-save"]').click();

        expect(formPost).toHaveBeenCalledWith('post', '/roadmap/topics', expect.objectContaining({ title: 'Leave on Home', month: null }), expect.anything());
    });
});
