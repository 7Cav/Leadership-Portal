import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import TrainingPlan from '../TrainingPlan.vue';

const put = vi.fn();
const post = vi.fn();
const destroy = vi.fn();
let pageProps = {};

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: pageProps }),
    router: {
        put: (...args) => put(...args),
        post: (...args) => post(...args),
        delete: (...args) => destroy(...args),
    },
}));

vi.mock('vue-sonner', async (importOriginal) => ({
    ...(await importOriginal()),
    toast: Object.assign(vi.fn(), { success: vi.fn(), error: vi.fn() }),
}));

const WEEKS = [
    { start: '2026-11-07', subject: null, locked: null, reportUrl: '/reports/2/2026-11-07' },
    { start: '2026-11-14', subject: null, locked: null, reportUrl: null },
    { start: '2026-11-21', subject: null, locked: null, reportUrl: null },
    { start: '2026-11-28', subject: null, locked: null, reportUrl: null },
];

function props(overrides = {}) {
    return {
        unit: { id: 2, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon' },
        month: { value: '2026-11', label: 'November 2026', previous: '2026-10', next: '2026-12' },
        weeks: WEEKS,
        plan: null,
        canEdit: true,
        canReview: false,
        company: { id: 1, name: 'Alpha Company', callsign: 'A/1-7', type: 'company' },
        platoons: null,
        ...overrides,
    };
}

const mounted = [];
const mountPage = (overrides) => {
    const wrapper = mount(TrainingPlan, { props: props(overrides), attachTo: document.body });
    mounted.push(wrapper);

    return wrapper;
};

const pending = {
    status: 'pending',
    enforced: false,
    revision: 3,
    writtenBy: 'SFC Hale.J',
    writtenAt: '2026-11-11T12:00:00+00:00',
    reviewedBy: null,
    reviewedAt: null,
    comment: null,
};

beforeEach(() => {
    pageProps = {};
    put.mockReset();
    post.mockReset();
});

afterEach(() => {
    for (const wrapper of mounted.splice(0)) wrapper.unmount();
    document.body.innerHTML = '';
});

describe('Reports/TrainingPlan', () => {
    it('names the page for the plan and the platoon FTXs', () => {
        expect(mountPage().get('h1').text()).toContain('training plan & FTX');
    });

    it('lets the platoon leader fill in the weeks and send the plan for approval', async () => {
        const wrapper = mountPage();

        expect(wrapper.get('[data-testid="plan-status"]').text()).toBe('Not written');
        expect(wrapper.get('[data-testid="plan-send"]').attributes('disabled')).toBeDefined();

        expect(wrapper.get('label[for="week-2026-11-07"]').text()).toBe('07NOV26 to 13NOV26');
        await wrapper.get('#week-2026-11-07').setValue('Room clearing');
        await wrapper.get('#week-2026-11-21').setValue('Radio procedure');
        await wrapper.get('[data-testid="plan-send"]').trigger('click');

        expect(put).toHaveBeenCalledWith(
            '/reports/2/plans/2026-11',
            { subjects: { '2026-11-07': 'Room clearing', '2026-11-14': '', '2026-11-21': 'Radio procedure', '2026-11-28': '' }, enforced: false },
            expect.any(Object),
        );
    });

    it('keeps a locked week read-only and says why', () => {
        const wrapper = mountPage({ weeks: [{ ...WEEKS[0], subject: 'Sent subject', locked: 'sent' }, ...WEEKS.slice(1)] });

        expect(wrapper.get('#week-2026-11-07').attributes('disabled')).toBeDefined();
        expect(wrapper.get('#week-2026-11-07').element.value).toBe('Sent subject');
        expect(wrapper.text()).toContain('report is sent, so its subject stays as it was');
        expect(wrapper.get('#week-2026-11-14').attributes('disabled')).toBeUndefined();
    });

    it('shows a plan sent back with its comment, and lets the leader send it again unchanged', async () => {
        const wrapper = mountPage({
            weeks: [{ ...WEEKS[0], subject: 'Room clearing' }, ...WEEKS.slice(1)],
            plan: { ...pending, status: 'returned', reviewedBy: 'CPT Reyes.M', reviewedAt: '2026-11-12T09:30:00+00:00', comment: 'Add a week on radios' },
        });

        expect(wrapper.get('[data-testid="plan-status"]').text()).toBe('Sent back');
        expect(wrapper.get('[data-testid="plan-comment"]').text()).toBe('Add a week on radios');
        expect(wrapper.get('[data-testid="plan-history"]').text()).toContain('Sent back by CPT Reyes.M');

        await wrapper.get('[data-testid="plan-send"]').trigger('click');
        expect(put).toHaveBeenCalledOnce();
    });

    it('offers the company commander approval with the revision they read, and a send-back that needs a comment', async () => {
        const wrapper = mountPage({ plan: pending, canEdit: false, canReview: true, weeks: [{ ...WEEKS[0], subject: 'Room clearing' }, ...WEEKS.slice(1)] });

        expect(wrapper.find('[data-testid="plan-send"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="plan-read-only"]').text()).toContain("only the platoon's chain of command writes this plan");
        expect(wrapper.get('#week-2026-11-07').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="plan-review"]').text()).toContain('Review for A/1-7');

        await wrapper.get('[data-testid="plan-approve"]').trigger('click');
        expect(post).toHaveBeenCalledWith('/reports/2/plans/2026-11/approve', { revision: 3 }, expect.any(Object));

        expect(wrapper.get('[data-testid="plan-return"]').attributes('disabled')).toBeDefined();
    });

    it('sends a plan back with the comment', async () => {
        post.mockImplementation((url, data, options) => options.onFinish?.());
        const wrapper = mountPage({ plan: pending, canEdit: false, canReview: true });

        await wrapper.get('#plan-return-comment').setValue('  Add a week on radios ');
        await wrapper.get('[data-testid="plan-return"]').trigger('click');

        expect(post).toHaveBeenCalledWith('/reports/2/plans/2026-11/return', { revision: 3, comment: 'Add a week on radios' }, expect.any(Object));
    });

    it('offers no review once the plan is approved', () => {
        const wrapper = mountPage({ plan: { ...pending, status: 'approved' }, canReview: true });

        expect(wrapper.find('[data-testid="plan-review"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="plan-next-step"]').text()).toContain('sends it for approval again');
    });

    it('shows a refusal from the server as an error on the plan', async () => {
        put.mockImplementation((url, data, options) => {
            options.onError({ plan: 'Give at least one week a training subject.' });
            options.onFinish();
        });
        const wrapper = mountPage();

        expect(wrapper.get('label[for="week-2026-11-07"]').text()).toBe('07NOV26 to 13NOV26');
        await wrapper.get('#week-2026-11-07').setValue('Room clearing');
        await wrapper.get('[data-testid="plan-send"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-testid="plan-error"]').text()).toBe('Give at least one week a training subject.');
    });

    it('lists the platoons above a platoon, with where each plan stands', () => {
        const wrapper = mountPage({
            unit: { id: 1, name: 'Alpha Company', callsign: 'A/1-7', type: 'company' },
            weeks: null,
            platoons: [
                { id: 2, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon', status: 'pending', weeksPlanned: 2 },
                { id: 3, name: '2nd Platoon', callsign: '2/A/1-7', type: 'platoon', status: 'none', weeksPlanned: 0 },
            ],
        });

        expect(wrapper.get('[data-testid="platoon-2"]').text()).toContain('Waiting for approval');
        expect(wrapper.get('[data-testid="platoon-2"] a').attributes('href')).toBe('/reports/2/plans/2026-11');
        expect(wrapper.get('[data-testid="platoon-3"]').text()).toContain('Not written');
        expect(wrapper.find('[data-testid="plan-status"]').exists()).toBe(false);
    });

    // 13DEC26: the platoon's FTXs, scheduled by its PL or PSG.
    const SECTIONS = [
        { id: 4, name: '1/1/A/1-7', replaced: false, locked: null },
        { id: 5, name: '2/1/A/1-7', replaced: false, locked: "2/1/A/1-7's report for the week is already sent." },
    ];
    const FTX = {
        id: 9,
        title: 'Night raid',
        start: '2026-11-15T19:00:00Z',
        end: '2026-11-15T21:30:00Z',
        week: '2026-11-14',
        threadUrl: 'https://7cav.us/threads/1/',
        scheduledBy: 'Hale.J',
        read: { state: 'scheduled', seen: null },
        sections: [{ ...SECTIONS[0], replaced: true }, SECTIONS[1]],
    };
    const ftxProps = (overrides = {}) => ({
        ftxes: [FTX],
        ftxWeeks: Object.fromEntries(WEEKS.map((week) => [week.start, SECTIONS])),
        ftxGame: 'Squad',
        canScheduleFtx: true,
        ...overrides,
    });

    it('lists the month\'s platoon FTXs with what they replace and where their read stands', () => {
        const wrapper = mountPage(ftxProps({ ftxes: [FTX, { ...FTX, id: 10, read: { state: 'read', seen: 12 } }] }));

        expect(wrapper.get('[data-testid="ftx-9"]').text()).toContain('Night raid');
        expect(wrapper.get('[data-testid="ftx-9"]').text()).toContain("In place of 1/1/A/1-7's practice");
        expect(wrapper.get('[data-testid="ftx-9"] [data-testid="ftx-read"]').text()).toBe('Scheduled');
        expect(wrapper.get('[data-testid="ftx-10"] [data-testid="ftx-read"]').text()).toBe('Read, 12 seen');
        // A read FTX can no longer change.
        expect(wrapper.find('[data-testid="ftx-10"] [data-testid="ftx-change"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="ftx-9"] [data-testid="ftx-change"]').exists()).toBe(true);
    });

    it('schedules an FTX with the sections it stands in for', async () => {
        const wrapper = mountPage(ftxProps({ ftxes: [] }));

        expect(wrapper.text()).toContain('No platoon FTX this month');
        await wrapper.get('[data-testid="ftx-schedule"]').trigger('click');
        await flushPromises();

        const dialog = document.body.querySelector('[data-testid="ftx-dialog"]');
        expect(dialog).not.toBeNull();
        expect(dialog.querySelector('#ftx-title').value).toBe('1/A/1-7 FTX');
        expect(dialog.querySelector('[data-testid="ftx-section-locked"]').textContent).toContain('already sent');

        dialog.querySelector('[data-section="4"] button').click();
        await flushPromises();
        dialog.querySelector('[data-testid="ftx-save"]').click();
        await flushPromises();

        expect(post).toHaveBeenCalledWith(
            '/reports/2/ftxes',
            { title: '1/A/1-7 FTX', starts_at: '2026-11-07T19:00:00.000Z', ends_at: '2026-11-07T21:00:00.000Z', thread_url: null, replaces: [4] },
            expect.any(Object),
        );
    });

    it('deletes an FTX once the leader confirms', async () => {
        const wrapper = mountPage(ftxProps());

        await wrapper.get('[data-testid="ftx-9"] [data-testid="ftx-delete"]').trigger('click');
        await flushPromises();
        document.body.querySelector('[data-testid="ftx-delete-confirm"]').click();
        await flushPromises();

        expect(destroy).toHaveBeenCalledWith('/reports/2/ftxes/9', expect.any(Object));
    });

    it('offers no scheduling to someone who only reads the plan', () => {
        const wrapper = mountPage(ftxProps({ canScheduleFtx: false, canEdit: false }));

        expect(wrapper.find('[data-testid="ftx-schedule"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="ftx-change"]').exists()).toBe(false);
    });
});
