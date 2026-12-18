import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import Show from '../Show.vue';

const put = vi.fn();
const post = vi.fn();
const del = vi.fn();
let pageProps = {};
// The page's Inertia `before` listener (its leave guard).
let visitGuard = null;
// The page's Inertia `finish` listeners, and a visit finishing (an interrupted one carries `interrupted: true`).
const finishListeners = new Set();
const finishVisit = (visit = {}) => [...finishListeners].forEach((listener) => listener({ detail: { visit } }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: pageProps }),
    router: {
        put: (...args) => put(...args),
        post: (...args) => post(...args),
        delete: (...args) => del(...args),
        on: (event, callback) => {
            if (event === 'finish') {
                finishListeners.add(callback);

                return () => finishListeners.delete(callback);
            }
            visitGuard = callback;

            return () => (visitGuard = null);
        },
    },
}));

// Whether closing the tab would ask first.
const closeAsks = () => {
    const event = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(event);

    return event.defaultPrevented;
};

vi.mock('vue-sonner', async (importOriginal) => ({
    ...(await importOriginal()),
    toast: Object.assign(vi.fn(), { success: vi.fn(), error: vi.fn(), warning: vi.fn() }),
}));

const KPIS = { strength: 2, rc: { numerator: 7, denominator: 8 }, sp: { numerator: 3, denominator: 4 }, atRisk: 0, onLoa: 0, makeups: 0 };

function props(overrides = {}) {
    return {
        unit: { id: 5, name: '2nd Section', callsign: '2/1/A/1-7', type: 'section', isLeaf: true, parent: { id: 2, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon' } },
        week: { start: '2026-10-03T00:00:00+00:00', due: '2026-10-10T23:59:00+00:00', overdueUntil: '2026-10-31T00:00:00+00:00', previous: '2026-09-26', next: null },
        report: { status: 'draft', notes: '', trainingSubject: '', unaccounted: [], savedAt: null, sentAt: null, sentBy: null },
        kpis: KPIS,
        delta: null,
        kpiError: null,
        baseline: { kind: 'first', week: null },
        trend: [{ week: '2026-10-03T00:00:00+00:00', current: true, rc: KPIS.rc, sp: KPIS.sp }],
        troopers: [
            { id: 1, name: 'SGT Vasquez.R', rollcall: 'will_attend', status: 'present', source: 'manual', atRisk: false, missed: 0, onLoa: false },
            { id: 2, name: 'PFC Okafor.T', rollcall: 'will_attend', status: 'missed', source: 'manual', atRisk: false, missed: 1, onLoa: false },
        ],
        names: { 1: 'SGT Vasquez.R', 2: 'PFC Okafor.T' },
        children: null,
        missingChildren: [],
        history: [],
        reasons: [{ value: 'sick', label: 'Sick' }],
        rosterSync: { source: 'milpac', at: null },
        loaSync: { source: 'Forum thread', lastSyncedAt: '2026-10-08T09:14:00+00:00', stale: false, neverSynced: false, latestStatus: 'success', latestFinishedAt: '2026-10-08T09:14:00+00:00' },
        computedAt: '2026-10-08T16:20:00+00:00',
        canWrite: true,
        ...overrides,
    };
}

// Unmounted after each test, so one test's leave guard never answers for the next.
const mounted = [];
const mountShow = (overrides) => {
    const wrapper = mount(Show, { props: props(overrides), attachTo: document.body });
    mounted.push(wrapper);

    return wrapper;
};

beforeEach(() => {
    pageProps = {};
    put.mockReset();
    post.mockReset();
    del.mockReset();
    finishListeners.clear();
});

afterEach(() => {
    for (const wrapper of mounted.splice(0)) wrapper.unmount();
    vi.useRealTimers();
    document.body.innerHTML = '';
});

describe('Reports/Show', () => {
    it('renders a live draft with its checklist, preview and send bar', () => {
        const wrapper = mountShow();

        expect(wrapper.get('[data-testid="status-badge"]').text()).toBe('Draft');
        expect(wrapper.find('[data-testid="checklist"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="baseline"]').text()).toMatch(/^First report/);
        expect(wrapper.get('[data-testid="trooper-table"]').text()).toContain('PFC Okafor.T');
        expect(wrapper.find('[data-testid="send-bar"]').exists()).toBe(true);
    });

    it('reads a trooper whose leave covers the week as LOA in both columns, whatever was signed or captured', () => {
        const wrapper = mountShow({
            kpis: { ...KPIS, onLoa: 1 },
            troopers: [
                { id: 1, name: 'SGT Vasquez.R', rollcall: 'will_attend', status: 'present', source: 'auto', atRisk: false, missed: 0, onLoa: false },
                { id: 3, name: 'PFC Mock.T', rollcall: 'will_attend', status: null, source: 'auto', atRisk: false, missed: 0, onLoa: true, loa: { state: 'covered' } },
            ],
        });
        const [, mock] = wrapper.get('[data-testid="trooper-table"]').findAll('tbody tr');
        const cells = mock.findAll('td').map((cell) => cell.text());

        expect(cells).toEqual(['PFC Mock.T', 'LOA', 'LOA', '']);
        expect(wrapper.get('[data-testid="trooper-table"]').text()).toContain('Marked from game server capture');
        // Not marked for practice, but on leave: no "not marked" highlight, and the roll call line names them apart.
        const highlights = wrapper.text();
        expect(highlights).not.toContain('not marked for this week');
        expect(highlights).toContain('Roll call signed by 1 of 1, 1 on LOA');
    });

    it('marks a signature given after the week ended Late beside it, still read as signed (0.9.0)', () => {
        const wrapper = mountShow({
            troopers: [
                { id: 1, name: 'SGT Vasquez.R', rollcall: 'will_attend', status: 'present', source: 'manual', atRisk: false, missed: 0, onLoa: false, lateSignedAt: '2026-10-11T03:12:00+00:00' },
                { id: 2, name: 'PFC Okafor.T', rollcall: 'will_attend', status: 'present', source: 'manual', atRisk: false, missed: 0, onLoa: false, lateSignedAt: null },
            ],
        });
        const [late, inTime] = wrapper.get('[data-testid="trooper-table"]').findAll('tbody tr');

        expect(late.get('[data-testid="late-badge"]').text()).toBe('Late');
        expect(late.get('[data-testid="late-details"]').text()).toBe('Signed 11OCT26 03\u200A12Z, after the week ended');
        expect(late.text()).toContain('Will attend');
        expect(inTime.find('[data-testid="late-badge"]').exists()).toBe(false);
    });

    it("names the leave source and last sync under a live draft's KPIs, and nothing when the server sends none (4.3, AD-20)", () => {
        expect(mountShow().get('[data-testid="loa-sync"]').text()).toBe('Leave from Forum thread, synced 08OCT26 09\u200A14Z');

        document.body.innerHTML = '';
        expect(mountShow({ loaSync: null }).find('[data-testid="loa-sync"]').exists()).toBe(false);
    });

    it('gates the primary send on the checklist but offers "Send anyway"', () => {
        const wrapper = mountShow();

        expect(wrapper.get('[data-testid="send-button"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="send-anyway"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.get('[data-testid="send-bar"]').text()).toContain('3 checks left before you can send');
    });

    it('closes "Send anyway" too until the practice is confirmed (#634), and opens it once it is', () => {
        const wrapper = mountShow({ practice: { confirmed: false, held: null } });

        expect(wrapper.get('[data-testid="send-anyway"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="send-anyway"]').attributes('title')).toBe('Confirm the practice in roll call first');
        expect(wrapper.get('[data-testid="send-bar"]').text()).toContain('4 checks left before you can send');
        expect(wrapper.get('[data-check="confirmed"]').text()).toContain('Practice confirmed');

        document.body.innerHTML = '';
        const confirmed = mountShow({ practice: { confirmed: true, held: false } });
        expect(confirmed.get('[data-testid="send-anyway"]').attributes('disabled')).toBeUndefined();
        expect(confirmed.get('[data-testid="send-bar"]').text()).toContain('3 checks left before you can send');
    });

    it('autosaves the draft after the leader stops typing', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#training-subject').setValue('Room clearing');
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Unsaved changes');
        vi.advanceTimersByTime(900);

        expect(put).toHaveBeenCalledWith(
            '/reports/5/2026-10-03',
            { notes: '', training_subject: 'Room clearing', unaccounted: [] },
            expect.objectContaining({ preserveState: true, only: ['report', 'computedAt'] }),
        );
    });

    it('says a draft save refused by the rate limit is kept, not lost (#453)', async () => {
        vi.useFakeTimers();
        const { toast } = await import('vue-sonner');
        put.mockImplementation((url, data, options) => options.onHttpException({ status: 429 }));
        const wrapper = mountShow();

        await wrapper.get('#training-subject').setValue('Room clearing');
        vi.advanceTimersByTime(900);

        expect(toast.error).toHaveBeenCalledWith('Could not save the draft', {
            description: 'Too many requests in a minute. Your changes are kept here; try again in a moment.',
        });
    });

    it('guards leaving while an edit waits out the debounce, and not once it is saved', async () => {
        vi.useFakeTimers();
        const confirm = vi.fn().mockReturnValue(false);
        vi.stubGlobal('confirm', confirm);
        const wrapper = mountShow();

        expect(closeAsks()).toBe(false);
        await wrapper.get('#report-notes').setValue('Comms tighter.');
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Unsaved changes');
        expect(closeAsks()).toBe(true);
        expect(visitGuard({ detail: { visit: { method: 'get' } } })).toBe(false);
        expect(confirm).toHaveBeenCalledWith('Your latest changes to this report are not saved yet. Leave anyway?');

        vi.advanceTimersByTime(900);
        put.mock.calls[0][2].onSuccess();
        await flushPromises();
        expect(closeAsks()).toBe(false);
        vi.unstubAllGlobals();
    });

    it('stays unsaved, not "saved", when an edit lands while the previous save is in flight', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        vi.advanceTimersByTime(900);
        expect(put).toHaveBeenCalledTimes(1);

        await wrapper.get('#report-notes').setValue('Comms tighter. Breaching drills next week.');
        put.mock.calls[0][2].onSuccess();
        await flushPromises();

        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Unsaved changes');
        expect(closeAsks()).toBe(true);

        vi.advanceTimersByTime(900);
        expect(put).toHaveBeenCalledTimes(2);
        expect(put.mock.calls[1][1].notes).toBe('Comms tighter. Breaching drills next week.');
        put.mock.calls[1][2].onSuccess();
        await flushPromises();
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Draft saved');
        expect(closeAsks()).toBe(false);
    });

    it('retries a draft save that another visit interrupts, then stops guarding leaving (#1023)', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        vi.advanceTimersByTime(900);
        await flushPromises();
        expect(put).toHaveBeenCalledTimes(1);
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Saving');

        // Inertia 3: a new non-async visit interrupts this one, which then only fires onCancel and onFinish.
        put.mock.calls[0][2].onCancel();
        finishVisit({ interrupted: true });
        await flushPromises();
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Unsaved changes');
        expect(closeAsks()).toBe(true);

        // No retry while the interrupting visit is still out, so it is never interrupted in turn; an async visit
        // (the tutorial's reload) finishing meanwhile is not it.
        finishVisit({ async: true });
        vi.advanceTimersByTime(2000);
        expect(put).toHaveBeenCalledTimes(1);

        finishVisit();
        vi.advanceTimersByTime(900);
        expect(put).toHaveBeenCalledTimes(2);
        expect(put.mock.calls[1][1].notes).toBe('Comms tighter.');
        put.mock.calls[1][2].onSuccess();
        await flushPromises();
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Draft saved');
        expect(closeAsks()).toBe(false);
    });

    it('saves the draft again when a send interrupts its save and is refused (#1023)', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        vi.advanceTimersByTime(900);
        expect(put).toHaveBeenCalledTimes(1);
        // The send interrupts the save in flight as it goes out, then comes back 422.
        post.mockImplementation((url, data, options) => {
            put.mock.calls[0][2].onCancel();
            options.onError({ report: 'Give a reason for sending with checks open.' });
            options.onFinish();
        });

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="send-confirm"]').click();
        await flushPromises();
        expect(post).toHaveBeenCalledTimes(1);
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Unsaved changes');

        vi.advanceTimersByTime(900);
        expect(put).toHaveBeenCalledTimes(2);
        put.mock.calls[1][2].onSuccess();
        await flushPromises();
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Draft saved');
        expect(closeAsks()).toBe(false);
    });

    it('leaves the save to the newer one when its own next save interrupts it (#1023)', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        vi.advanceTimersByTime(900);
        await wrapper.get('#report-notes').setValue('Comms tighter. Breaching drills next week.');
        put.mockImplementationOnce(() => put.mock.calls[0][2].onCancel());
        vi.advanceTimersByTime(900);
        expect(put).toHaveBeenCalledTimes(2);
        expect(finishListeners.size).toBe(0);

        put.mock.calls[1][2].onSuccess();
        await flushPromises();
        finishVisit();
        vi.advanceTimersByTime(2000);
        expect(put).toHaveBeenCalledTimes(2);
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Draft saved');
    });

    it('saves nothing more when a send interrupts the save and goes through (#1023)', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        vi.advanceTimersByTime(900);
        post.mockImplementation((url, data, options) => {
            put.mock.calls[0][2].onCancel();
            options.onSuccess();
            options.onFinish();
            finishVisit();
        });

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="send-confirm"]').click();
        await flushPromises();
        vi.advanceTimersByTime(2000);

        expect(put).toHaveBeenCalledTimes(1);
        expect(closeAsks()).toBe(false);
    });

    it('stops waiting to retry once the page is left (#1023)', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        vi.advanceTimersByTime(900);
        put.mock.calls[0][2].onCancel();
        expect(finishListeners.size).toBe(1);

        wrapper.unmount();
        mounted.splice(mounted.indexOf(wrapper), 1);
        expect(finishListeners.size).toBe(0);
    });

    it('does not start a draft save while a send that interrupted the last one is still out (#1023)', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        vi.advanceTimersByTime(900);
        post.mockImplementation(() => put.mock.calls[0][2].onCancel());

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="send-confirm"]').click();
        await flushPromises();
        vi.advanceTimersByTime(2000);

        expect(post).toHaveBeenCalledTimes(1);
        expect(put).toHaveBeenCalledTimes(1);
    });

    it('records a reason for an unaccounted trooper and saves it with the draft', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('[data-reason="2"]').setValue('sick');
        vi.advanceTimersByTime(900);

        expect(put.mock.calls[0][1].unaccounted).toEqual([{ trooper_id: 2, reason: 'sick' }]);
    });

    describe('a suggested reason', () => {
        const SUGGESTED = { suggestedReasons: { 2: 'loa_needs_review' }, reasons: [{ value: 'sick', label: 'Sick' }, { value: 'loa_needs_review', label: 'LOA posted, the post needs review' }] };

        it('is pre-selected with why, but not saved, previewed or counted until the leader keeps it', async () => {
            vi.useFakeTimers();
            const wrapper = mountShow(SUGGESTED);

            expect(wrapper.get('[data-reason="2"]').element.value).toBe('loa_needs_review');
            expect(wrapper.get('#reason-2-help').text()).toContain('Suggested because they posted leave the LOA sync could not read.');
            expect(wrapper.get('[data-check="unaccounted"]').text()).toContain('1 suggested reason to keep or change.');
            expect(wrapper.get('[data-check="unaccounted"]').text()).toContain('0/1');
            vi.advanceTimersByTime(900);
            expect(put).not.toHaveBeenCalled();

            await wrapper.get('[data-keep="2"]').trigger('click');
            vi.advanceTimersByTime(900);

            expect(put.mock.calls[0][1].unaccounted).toEqual([{ trooper_id: 2, reason: 'loa_needs_review' }]);
            expect(wrapper.get('[data-check="unaccounted"]').text()).toContain('1/1');
            expect(wrapper.find('[data-keep="2"]').exists()).toBe(false);
        });

        it('becomes the leader\'s choice once they pick another reason', async () => {
            vi.useFakeTimers();
            const wrapper = mountShow(SUGGESTED);

            await wrapper.get('[data-reason="2"]').setValue('sick');
            vi.advanceTimersByTime(900);

            expect(put.mock.calls[0][1].unaccounted).toEqual([{ trooper_id: 2, reason: 'sick' }]);
            expect(wrapper.get('#reason-2-help').text()).not.toContain('Suggested');
        });

        it('is never sent unless kept, even with "Send anyway"', async () => {
            const wrapper = mountShow(SUGGESTED);

            await wrapper.get('[data-testid="send-anyway"]').trigger('click');
            await flushPromises();
            document.querySelector('[data-testid="send-confirm"]').click();

            expect(post.mock.calls[0][1].unaccounted).toEqual([]);
        });

        it('does not replace a reason the leader already saved, and is not offered on a read-only report', () => {
            const saved = mountShow({ ...SUGGESTED, report: { status: 'draft', notes: '', trainingSubject: '', unaccounted: [{ trooper_id: 2, reason: 'sick' }], savedAt: null, sentAt: null, sentBy: null } });
            expect(saved.get('[data-reason="2"]').element.value).toBe('sick');
            expect(saved.find('[data-keep="2"]').exists()).toBe(false);

            document.body.innerHTML = '';
            const readOnly = mountShow({ ...SUGGESTED, canWrite: false });
            expect(readOnly.get('[data-reason="2"]').element.value).toBe('');
        });
    });

    it('sends through the pre-send overview with the reason and the confirmed content', async () => {
        const wrapper = mountShow();

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        const dialog = document.querySelector('[data-testid="send-dialog"]');
        expect(dialog.textContent).toContain('Send this report with items open?');
        expect(dialog.textContent).toContain('nothing is posted outside it');
        // The picked dialog (10.17): titled by the section, the tick mirrored from the page.
        expect(dialog.querySelector('h2').textContent).toBe('Send the 2nd Section report?');
        expect(dialog.querySelector('[data-testid="send-reviewed"]').textContent).toContain('I have read the preview');
        expect(document.querySelector('#send-reason').value).toMatch(/^Weekly report, sent with open items: /);

        document.querySelector('[data-testid="send-confirm"]').click();
        expect(post).toHaveBeenCalledWith(
            '/reports/5/2026-10-03/send',
            expect.objectContaining({ reason: expect.stringMatching(/^Weekly report/), training_subject: '', notes: '' }),
            expect.any(Object),
        );
    });

    it('asks, before sending, whether each trooper who still owes a make-up made it up, and sends the answers', async () => {
        const owing = props().troopers.map((t) => ({ ...t, owesMakeup: t.id === 2 }));
        const wrapper = mountShow({ troopers: owing });

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        const checks = document.querySelector('[data-testid="makeup-checks"]');
        expect(checks.textContent).toContain('Make-ups still owed');
        expect(checks.textContent).toContain('PFC Okafor.T');
        expect(checks.textContent).not.toContain('SGT Vasquez.R');
        // Send waits for an answer.
        expect(document.querySelector('[data-testid="send-confirm"]').disabled).toBe(true);
        expect(document.querySelector('[data-testid="makeup-unanswered"]').textContent).toContain('one more trooper');

        document.querySelector('[data-makeup-trooper="2"] [data-done="false"]').click();
        await flushPromises();
        expect(document.querySelector('[data-makeup-trooper="2"] [data-done="false"]').getAttribute('aria-pressed')).toBe('true');
        expect(document.querySelector('[data-testid="send-confirm"]').disabled).toBe(false);

        document.querySelector('[data-testid="send-confirm"]').click();
        expect(post.mock.calls[0][1].makeup_checks).toEqual([{ trooper_id: 2, done: false }]);
    });

    it('asks what the make-up was on a yes, and waits for it before sending (#661)', async () => {
        const owing = props().troopers.map((t) => ({ ...t, owesMakeup: t.id === 2 }));
        const makeupChoices = { game: 'Squad', kinds: [{ kind: 'server_hour', label: 'Server hour with a leader present', allowed: true, reason: null }], practices: [], events: [] };
        const wrapper = mountShow({ troopers: owing, makeupChoices });

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-makeup-trooper="2"] [data-done="true"]').click();
        await flushPromises();

        expect(document.querySelector('[data-makeup-trooper="2"] [data-testid="makeup-source-form"]')).not.toBeNull();
        expect(document.querySelector('[data-testid="send-confirm"]').disabled).toBe(true);
        expect(document.querySelector('[data-testid="makeup-unsourced"]').textContent).toContain('one more trooper');

        document.querySelector('[data-makeup-trooper="2"] [data-kind="server_hour"] input').click();
        await flushPromises();
        const note = document.querySelector('[data-makeup-trooper="2"] [data-testid="makeup-note"]');
        note.value = 'Training server, SSG Smith present';
        note.dispatchEvent(new Event('input'));
        await flushPromises();

        expect(document.querySelector('[data-testid="send-confirm"]').disabled).toBe(false);
        document.querySelector('[data-testid="send-confirm"]').click();
        expect(post.mock.calls[0][1].makeup_checks).toEqual([{ trooper_id: 2, done: true, makeup: { kind: 'server_hour', note: 'Training server, SSG Smith present' } }]);
    });

    it('asks nothing about make-ups when nobody owes one', async () => {
        const wrapper = mountShow();

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        expect(document.querySelector('[data-testid="makeup-checks"]')).toBeNull();

        document.querySelector('[data-testid="send-confirm"]').click();
        expect(post.mock.calls[0][1].makeup_checks).toEqual([]);
    });

    it('shows a sent report\'s make-up answers', () => {
        const wrapper = mountShow({
            report: { status: 'sent', notes: '', trainingSubject: '', unaccounted: [], makeupChecks: [{ trooper_id: 2, done: true }], savedAt: null, sentAt: '2026-10-09T10:00:00+00:00', sentBy: 'SGT Vasquez.R' },
            troopers: null,
        });

        expect(wrapper.get('[data-testid="makeup-checks-sent"]').text()).toContain('PFC Okafor.T, made it up');
    });

    it('cancelling the overview changes nothing', async () => {
        const wrapper = mountShow();

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        [...document.querySelectorAll('button')].find((b) => b.textContent.includes('Keep as draft')).click();
        await flushPromises();

        expect(post).not.toHaveBeenCalled();
        expect(put).not.toHaveBeenCalled();
    });

    it('says when the draft was last saved, in Zulu and how long ago', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-10-08T16:40:00Z'));
        const wrapper = mountShow({ report: { status: 'draft', notes: '', trainingSubject: '', unaccounted: [], savedAt: '2026-10-08T16:22:00+00:00', sentAt: null, sentBy: null } });

        expect(wrapper.get('[data-testid="save-state"]').text()).toBe('Draft saved 16\u200A22Z (18 min ago)');
        // The save state is a live region: the ticking part stays out of what a screen reader announces.
        expect(wrapper.get('[data-testid="save-state"] [data-relative]').attributes('aria-hidden')).toBe('true');
    });

    it('renders a sent report read-only from its snapshot, with who sent it', () => {
        vi.setSystemTime(new Date('2026-10-08T18:24:00Z'));
        const wrapper = mountShow({
            report: { status: 'sent', notes: 'Good.', trainingSubject: 'Land nav', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: 'SGT Vasquez.R' },
            troopers: null,
        });

        expect(wrapper.get('[data-testid="sent-line"]').text()).toBe('Sent Thu 08OCT26 16\u200A24Z (2 h ago) by SGT Vasquez.R');
        expect(wrapper.find('[data-testid="sent-panel"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="send-bar"]').exists()).toBe(false);
        // The frozen record stands alone (10.17): no inputs, the subject in the preview.
        expect(wrapper.find('#training-subject').exists()).toBe(false);
        expect(wrapper.find('[data-testid="report-inputs"]').exists()).toBe(false);
        expect(wrapper.get('#preview').text()).toContain('Land nav');
        expect(wrapper.get('[data-testid="sent-panel"]').text()).toContain('Sent and frozen');
    });

    it('says who attended on a sent report from its locked roll call, not "No attendance marked yet"', () => {
        const wrapper = mountShow({
            report: { status: 'sent', notes: 'Good.', trainingSubject: 'Land nav', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: 'SGT Vasquez.R' },
            troopers: null,
            rollcall: {
                trainingStart: null,
                threadUrl: null,
                href: '/rollcall/5',
                troopers: [
                    { id: 1, rollcall: 'will_attend', status: 'present', loa: null, excused: null },
                    { id: 2, rollcall: 'will_attend', status: 'missed', loa: null, excused: null },
                    { id: 3, rollcall: 'unsigned', status: null, loa: { state: 'covered' }, excused: null },
                ],
            },
        });

        expect(wrapper.get('#preview').text()).toContain('Attended: 1 of 2 who had to attend');
        expect(wrapper.get('#preview').text()).not.toContain('No attendance marked yet');
    });

    it('shows no live roll call card beside a sent report, as the picked console (10.17 story match)', () => {
        const wrapper = mountShow({
            report: { status: 'sent', notes: 'Good.', trainingSubject: 'Land nav', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: 'SGT Vasquez.R' },
            rollcall: { href: '/rollcall/12', trainingStart: null, threadUrl: null, troopers: [] },
        });

        expect(wrapper.find('[data-testid="rollcall-summary"]').exists()).toBe(false);
    });

    it('never folds the sent panel under another notice (10.17 review findings)', () => {
        const wrapper = mountShow({
            report: { status: 'sent', notes: 'Good.', trainingSubject: 'Land nav', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: 'SGT Vasquez.R' },
            selfReported: 'Battlefield 6',
        });

        expect(wrapper.find('[data-testid="self-reported-notice"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="sent-panel"]').exists()).toBe(true);
        expect(wrapper.find('#sent-title').exists()).toBe(true);
    });

    it('leaves the live roster sync out of a frozen report, and keeps it on a draft', () => {
        const rosterSync = { source: 'milpac', at: '2026-10-12T17:00:00+00:00' };
        const sent = mountShow({
            rosterSync,
            report: { status: 'sent', notes: '', trainingSubject: '', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: null },
            troopers: null,
        });
        const provenance = sent.get('[data-testid="provenance"]').text();

        expect(provenance).toContain('Frozen');
        expect(provenance).not.toContain('Roster from');
        expect(mountShow({ rosterSync }).get('[data-testid="roster-sync"]').text()).toContain('Roster from milpac, synced');
    });

    it('badges a reopened report Being edited and says until when it can be sent again', () => {
        const wrapper = mountShow({
            report: { status: 'sent', editing: true, notes: 'Good.', trainingSubject: 'Land nav', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: 'SGT Vasquez.R' },
        });

        expect(wrapper.get('[data-testid="status-badge"]').text()).toBe('Being edited');
        expect(wrapper.find('[data-testid="editing-banner"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="sent-panel"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="send-button"]').text()).toContain('send again');
    });

    it('names a unit that changed its report after the roll-up was sent, with Edit report beside it', () => {
        const wrapper = mountShow({
            unit: { id: 2, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon', isLeaf: false, parent: null },
            troopers: null,
            children: [],
            report: {
                status: 'sent', notes: '', trainingSubject: '', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: 'SGT Vasquez.R',
                canEdit: true,
                changedChildren: [{ id: 4, name: '1st Section', callsign: '1/1/A/1-7', type: 'section' }],
            },
        });

        expect(wrapper.get('[data-testid="changed-children"]').text().replace(/\s+/g, ' ')).toBe(
            '1/1/A/1-7 changed its report after this one was sent. The numbers here are from before the change.',
        );
        expect(wrapper.find('[data-testid="edit-report"]').exists()).toBe(true);
    });

    it('points at last week while its report is owed, and names the week this page sends', () => {
        const base = props().week;
        expect(mountShow().find('[data-testid="owed-week"]').exists()).toBe(false);

        const wrapper = mountShow({ week: { ...base, owed: '2026-09-26' } });
        const banner = wrapper.get('[data-testid="owed-week"]');

        expect(banner.text().replace(/\s+/g, ' ')).toContain('The report for 26SEP26 to 02OCT26 is not sent. This page sends the report for 03OCT26 to 09OCT26.');
        expect(wrapper.get('[data-testid="owed-week-link"]').attributes('href')).toBe('/reports/5/2026-09-26');
    });

    it('names the unlocked time on Edit report, and shows the request panel on a locked report', () => {
        const sent = { status: 'sent', notes: '', trainingSubject: '', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: null };
        const unlocked = mountShow({
            troopers: null,
            report: {
                ...sent,
                canEdit: true,
                editRequest: { locked: false, editableUntil: '2026-10-17T23:59:00+00:00', canRequest: false, canDecide: false, latest: { id: 1, status: 'approved', decidedBy: 'CPT Hale.S' } },
            },
        });
        expect(unlocked.get('[data-testid="sent-panel"]').text()).toContain('Editing reopens it until Sat 17OCT26');

        const locked = mountShow({
            troopers: null,
            report: { ...sent, canEdit: false, editRequest: { locked: true, editableUntil: '2026-10-10T23:59:00+00:00', canRequest: true, canDecide: false, latest: null } },
        });
        expect(locked.find('[data-testid="edit-report"]').exists()).toBe(false);
        expect(locked.find('[data-testid="edit-request-open"]').exists()).toBe(true);
    });

    it('shows a rate with nothing eligible as a bare dash on a sent report, not "—%"', () => {
        const wrapper = mountShow({
            report: { status: 'sent', notes: '', trainingSubject: '', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: null },
            kpis: { ...KPIS, rc: { numerator: 0, denominator: 0 } },
            troopers: null,
        });

        const rc = wrapper.get('[data-testid="kpi-grid"] [data-kpi="rc"]').text();
        expect(rc).toContain('—');
        expect(rc).not.toContain('—%');
    });

    it('is read-only while viewing as someone else, saying so', async () => {
        vi.useFakeTimers();
        pageProps = { viewAs: { label: 'SGT Haddad.N' } };
        const wrapper = mountShow();

        expect(wrapper.get('[data-testid="send-anyway"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('#report-notes').attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain('Read-only while viewing as SGT Haddad.N');
        vi.advanceTimersByTime(2000);
        expect(put).not.toHaveBeenCalled();
    });

    it('is read-only for a unit the viewer only sees through a staff grant, saying so', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow({ canWrite: false });

        expect(wrapper.get('[data-testid="send-anyway"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="send-button"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('#report-notes').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="save-state"]').text()).toContain('Read-only: a staff grant lets you view this report, not edit or send it');
        vi.advanceTimersByTime(2000);
        expect(put).not.toHaveBeenCalled();
    });

    it('names the week by its end date in the heading, the preview, the week arrows and the trend (#568)', () => {
        const wrapper = mountShow({ week: { ...props().week, next: '2026-10-10' } });

        expect(wrapper.text()).toContain('Week Ending 09OCT26 (03OCT26 to 09OCT26)');
        expect(wrapper.get('#preview-title').text()).toContain('week ending 09OCT26 (03OCT26 to 09OCT26)');
        expect(wrapper.get('a[aria-label^="Previous week"]').attributes('aria-label')).toBe('Previous week, 26SEP26 to 02OCT26');
        expect(wrapper.get('a[aria-label^="Next week"]').attributes('aria-label')).toBe('Next week, 10OCT26 to 16OCT26');
        expect(wrapper.findAll('th[scope="row"]').map((th) => th.text())).toContain('03OCT26 to 09OCT26, this draft');
        expect(wrapper.text()).not.toMatch(/week of/i);
    });

    it('is read-only for a week before the week floor, with no send controls', () => {
        vi.useFakeTimers();
        const wrapper = mountShow({ week: { ...props().week, beforeFloor: true } });

        expect(wrapper.find('[data-testid="send-bar"]').exists()).toBe(false);
        expect(wrapper.get('#report-notes').attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain('Read-only, this week is too far back to change');
        expect(wrapper.find('a[aria-label^="Previous week"]').exists()).toBe(true);
        vi.advanceTimersByTime(2000);
        expect(put).not.toHaveBeenCalled();
    });

    it('labels a roll-up headcount as roster data, apart from the sent reports the roll call figure sums', () => {
        const unit = { id: 2, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon', isLeaf: false, parent: null };
        const rollUp = mountShow({ unit, troopers: null, children: [], kpis: { ...KPIS, headcount: 9 } });
        const section = mountShow({ kpis: { ...KPIS, headcount: 3 } });

        const hint = (wrapper) => wrapper.findAll('[data-kpi="strength"] dd')[1].text();
        expect(hint(rollUp)).toBe('In roll call from sent reports · Headcount 9 from the roster, with staff');
        expect(hint(section)).toBe('Headcount 3, with staff · Assigned troopers');
    });

    it('shows a roll-up with its children and warns about the ones holding up the chain', async () => {
        const wrapper = mountShow({
            unit: { id: 2, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon', isLeaf: false, parent: null },
            troopers: null,
            children: [
                { id: 4, name: '1st Section', callsign: '1/1/A/1-7', type: 'section', status: 'sent', kpis: KPIS, sentAt: null, trainingSubject: 'Breaching' },
                { id: 5, name: '2nd Section', callsign: '2/1/A/1-7', type: 'section', status: 'draft', kpis: null, sentAt: null, trainingSubject: null },
            ],
        });

        expect(wrapper.find('#training-subject').exists()).toBe(false);
        expect(wrapper.get('[data-testid="children-table"]').text()).toContain('Not in');

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        expect(document.querySelector('[data-testid="send-warning"]').textContent).toContain('Waiting on 2/1/A/1-7');
    });

    it('says when there is no attendance yet rather than showing a misleading zero', () => {
        const wrapper = mountShow({
            troopers: [{ id: 1, name: 'SGT Vasquez.R', rollcall: 'unsigned', status: null, source: null, atRisk: false, missed: 0, onLoa: false }],
        });

        const banner = wrapper.get('[data-testid="no-attendance"]').text();
        expect(banner).toContain('No roll call signatures or practice marks yet this week');
        expect(banner).toContain('The 30-day rates include earlier weeks');
        expect(banner).not.toContain('zero');
    });

    it('calls a report nobody has saved "Not started" in the header, and a draft once saved', () => {
        const fresh = mountShow({ report: { status: 'none', notes: '', trainingSubject: '', unaccounted: [], savedAt: null, sentAt: null, sentBy: null } });

        expect(fresh.get('[data-testid="status-badge"]').text()).toBe('Not started');
        // The picked preview carries no status pill (Story 10.17): the header badge says it once.
        expect(fresh.get('#preview').text()).not.toContain('Draft, live');

        const saved = mountShow({ report: { status: 'draft', notes: '', trainingSubject: '', unaccounted: [], savedAt: '2026-10-08T16:22:00+00:00', sentAt: null, sentBy: null } });
        expect(saved.get('[data-testid="status-badge"]').text()).toBe('Draft');
        expect(saved.get('[data-testid="status-badge"]').text()).toContain('Draft');
    });

    it('drops the pending autosave when the leader sends, freezing what they typed', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="send-confirm"]').click();
        vi.advanceTimersByTime(2000);

        expect(put).not.toHaveBeenCalled();
        expect(post.mock.calls[0][1].notes).toBe('Comms tighter.');
    });

    it('keeps the notes and saves them when the overview is cancelled', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow();

        await wrapper.get('#report-notes').setValue('Comms tighter.');
        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        [...document.querySelectorAll('button')].find((b) => b.textContent.includes('Keep as draft')).click();
        await flushPromises();
        vi.advanceTimersByTime(900);

        expect(wrapper.get('#report-notes').element.value).toBe('Comms tighter.');
        expect(post).not.toHaveBeenCalled();
        expect(put.mock.calls[0][1].notes).toBe('Comms tighter.');
    });

    it('shows a failed send inside the overview and keeps it open', async () => {
        post.mockImplementation((url, data, options) => {
            options.onError({ report: 'This report was already sent.' });
            options.onFinish();
        });
        const wrapper = mountShow();

        await wrapper.get('[data-testid="send-anyway"]').trigger('click');
        await flushPromises();
        document.querySelector('[data-testid="send-confirm"]').click();
        await flushPromises();

        expect(document.querySelector('[data-testid="send-dialog"]').textContent).toContain('This report was already sent.');
    });

    it('un-ticks the review when the notes change afterwards', async () => {
        const wrapper = mountShow();

        expect(wrapper.get('#reviewed-help').text()).toBe('Editing the notes afterwards unticks this.');
        await wrapper.get('#reviewed').trigger('click');
        expect(wrapper.get('#reviewed').attributes('data-state')).toBe('checked');
        await wrapper.get('#report-notes').setValue('Changed.');

        expect(wrapper.get('#reviewed').attributes('data-state')).toBe('unchecked');
        expect(wrapper.text()).toContain('You edited the notes after confirming');
    });

    it('puts what is left to do on the left and the preview on the right, as command will see it (10.17)', () => {
        const wrapper = mountShow();
        const inputs = wrapper.get('[data-testid="report-inputs"]');

        expect(inputs.find('[data-testid="checklist"]').exists()).toBe(true);
        expect(inputs.find('#training-subject').exists()).toBe(true);
        expect(inputs.find('#report-notes').exists()).toBe(true);
        expect(wrapper.get('[data-testid="report-preview-column"]').find('#preview').exists()).toBe(true);
        expect(wrapper.get('[data-slot="page-actions"]').find('[data-testid="send-button"]').text()).toContain('Review and send');
    });

    it('colours each change by what it means for that KPI', () => {
        const wrapper = mountShow({
            delta: { strength: 1, rcBp: 500, spBp: -300, atRisk: 1, onLoa: 0, makeups: 0 },
            baseline: { kind: 'prior', week: '2026-09-26T00:00:00+00:00' },
        });
        const badge = (key) => wrapper.get(`[data-testid="kpi-grid"] [data-kpi="${key}"] [data-testid="delta"]`);

        expect(badge('rc').text()).toContain('▲5pt');
        expect(badge('rc').classes()).toContain('text-success');
        expect(badge('sp').text()).toContain('▼3pt');
        expect(badge('sp').classes()).toContain('text-destructive');
        expect(badge('atRisk').classes()).toContain('text-destructive');
        expect(wrapper.get('[data-testid="baseline"]').text()).toContain('the week ending 02OCT26 (26SEP26 to 02OCT26)');
    });

    it('copies a plain-text summary of the sent report', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
        const wrapper = mountShow({
            report: { status: 'sent', notes: 'Good.', trainingSubject: 'Land nav', unaccounted: [], savedAt: null, sentAt: '2026-10-08T16:24:00+00:00', sentBy: 'SGT Vasquez.R' },
            troopers: null,
        });

        await wrapper.get('[data-testid="copy-summary"]').trigger('click');
        await flushPromises();

        const text = writeText.mock.calls[0][0];
        expect(text.split('\n').slice(0, 3)).toEqual([
            '2nd Section (2/1/A/1-7) weekly report, week ending 09OCT26 (03OCT26 to 09OCT26)',
            'Sent Thu 08OCT26 1624Z by SGT Vasquez.R',
            'In roll call 2',
        ]);
        expect(text).toContain('Trained: Land nav');
        expect(text).toContain('Notes:\nGood.');
    });

    it('copies the draft as it stands, saying it is not sent', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
        const wrapper = mountShow();

        await wrapper.get('#training-subject').setValue('Room clearing');
        await wrapper.get('[data-testid="copy-summary"]').trigger('click');
        await flushPromises();

        expect(writeText.mock.calls[0][0]).toContain('Draft, not sent yet');
        expect(writeText.mock.calls[0][0]).toContain('Trained: Room clearing');
    });

    it('blocks sending when the numbers cannot be computed, saying why', () => {
        const wrapper = mountShow({ kpis: null, kpiError: "Last week's sent report cannot be read." });

        expect(wrapper.get('[data-testid="send-anyway"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[role="alert"]').text()).toContain("Last week's sent report cannot be read.");
    });
});

describe('Reports/Show opened to send from the roll call (#703)', () => {
    const dialogOpen = (wrapper) => wrapper.findComponent({ name: 'SendDialog' }).props('open');

    afterEach(() => window.history.replaceState(null, '', '/'));

    it('opens the send dialog at once with ?send=1', async () => {
        window.history.replaceState(null, '', '/reports/5/2026-10-03?send=1');
        const wrapper = mountShow({ practice: { confirmed: true, held: true } });
        await flushPromises();

        expect(dialogOpen(wrapper)).toBe(true);
    });

    it('records a send that came from the roll call as such', async () => {
        window.history.replaceState(null, '', '/reports/5/2026-10-03?send=1');
        const wrapper = mountShow({ practice: { confirmed: true, held: true } });
        await flushPromises();
        wrapper.findComponent({ name: 'SendDialog' }).vm.$emit('confirm', 'Weekly report', []);

        expect(post.mock.calls.at(-1)[1].from).toBe('rollcall');
    });

    it('counts a send as the page\'s once the dialog the roll call opened was closed, and handles ?send=1 once', async () => {
        window.history.replaceState(null, '', '/reports/5/2026-10-03?send=1');
        const wrapper = mountShow({ practice: { confirmed: true, held: true } });
        await flushPromises();
        expect(window.location.search).toBe('');

        const dialog = wrapper.findComponent({ name: 'SendDialog' });
        dialog.vm.$emit('update:open', false);
        await flushPromises();
        dialog.vm.$emit('confirm', 'Weekly report', []);

        expect(post.mock.calls.at(-1)[1].from).toBe('report');
    });

    it('records a send made on the report page as the page\'s', async () => {
        window.history.replaceState(null, '', '/reports/5/2026-10-03');
        const wrapper = mountShow({ practice: { confirmed: true, held: true } });
        wrapper.findComponent({ name: 'SendDialog' }).vm.$emit('confirm', 'Weekly report', []);

        expect(post.mock.calls.at(-1)[1].from).toBe('report');
    });

    it('closes "Send anyway" while the section has no practice slot, even with the practice confirmed', () => {
        const wrapper = mountShow({ practice: { confirmed: true, held: false, slotSet: false } });

        expect(wrapper.get('[data-testid="send-anyway"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="send-anyway"]').attributes('title')).toBe('Set the practice slot in roll call first');
        expect(wrapper.get('[data-check="slot"]').text()).toContain('Practice slot set');
        // Like the other roll call items, it opens the roll call, where the slot is set.
        expect(wrapper.get('[data-check="slot"]').text()).toContain('Open roll call');
        expect(wrapper.get('[data-check="slot"]').text()).not.toContain('Signature changes');
    });

    it('says why when it arrives to send a report that cannot go yet', async () => {
        const { toast } = await import('vue-sonner');
        toast.warning.mockClear();
        window.history.replaceState(null, '', '/reports/5/2026-10-03?send=1');
        mountShow({ practice: { confirmed: false, held: null } });
        await flushPromises();

        expect(toast.warning).toHaveBeenCalledWith('This report cannot be sent yet', { description: 'Confirm the practice in roll call first.' });
    });

    it('stays closed without it, and for a report the send bar would not open', async () => {
        window.history.replaceState(null, '', '/reports/5/2026-10-03');
        expect(dialogOpen(mountShow())).toBe(false);

        window.history.replaceState(null, '', '/reports/5/2026-10-03?send=1');
        expect(dialogOpen(mountShow({ practice: { confirmed: false, held: null } }))).toBe(false);
        expect(dialogOpen(mountShow({ report: { ...props().report, status: 'sent', sentAt: '2026-10-09T10:00:00+00:00' } }))).toBe(false);
        expect(dialogOpen(mountShow({ canWrite: false }))).toBe(false);
    });
});

describe('Reports/Show training topic', () => {
    const PLATOON = { id: 2, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon' };
    const topic = (enforced, subject = 'Room clearing') => ({ subject, enforced, platoon: PLATOON, setBy: 'SFC Hale.J', setAt: '2026-10-05T12:00:00+00:00' });
    const platoonPage = (overrides = {}) =>
        mountShow({ unit: { ...PLATOON, isLeaf: false, parent: null }, troopers: null, children: [], ...overrides });

    it('locks the subject to an enforced platoon topic, saying who set it, and saves it as is', async () => {
        vi.useFakeTimers();
        const wrapper = mountShow({ topic: topic(true), report: { ...props().report, trainingSubject: 'Radio procedure' } });

        expect(wrapper.get('#training-subject').element.value).toBe('Room clearing');
        expect(wrapper.get('#training-subject').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="topic-note"]').text()).toContain('Set by 1/A/1-7 for this week');
        expect(wrapper.find('[data-testid="subject-suggestion"]').exists()).toBe(false);

        await wrapper.get('#report-notes').setValue('Good week.');
        vi.advanceTimersByTime(900);
        expect(put.mock.calls[0][1].training_subject).toBe('Room clearing');
    });

    it('prefills a platoon topic that is not enforced and lets the leader change it', async () => {
        const wrapper = mountShow({ topic: topic(false) });

        expect(wrapper.get('#training-subject').element.value).toBe('Room clearing');
        expect(wrapper.get('#training-subject').attributes('disabled')).toBeUndefined();
        expect(wrapper.get('[data-testid="topic-note"]').text()).toContain('You can change it');
    });

    it("keeps the section's own subject over a platoon topic that is not enforced", () => {
        const wrapper = mountShow({ topic: topic(false), report: { ...props().report, trainingSubject: 'Radio procedure' } });

        expect(wrapper.get('#training-subject').element.value).toBe('Radio procedure');
    });

    it("offers last week's subject on an empty field without saving it until the leader takes it", async () => {
        vi.useFakeTimers();
        const wrapper = mountShow({ suggestedSubject: 'Land navigation' });

        expect(wrapper.get('#training-subject').element.value).toBe('');
        expect(wrapper.get('[data-testid="subject-suggestion"]').text()).toContain('Last week: Land navigation.');
        vi.advanceTimersByTime(2000);
        expect(put).not.toHaveBeenCalled();

        await wrapper.get('[data-testid="subject-suggestion"] button').trigger('click');
        expect(wrapper.get('#training-subject').element.value).toBe('Land navigation');
        expect(wrapper.find('[data-testid="subject-suggestion"]').exists()).toBe(false);
        vi.advanceTimersByTime(900);
        expect(put.mock.calls[0][1].training_subject).toBe('Land navigation');
    });

    it('does not offer a suggestion when the platoon set a topic', () => {
        const wrapper = mountShow({ topic: topic(false), suggestedSubject: 'Land navigation' });

        expect(wrapper.find('[data-testid="subject-suggestion"]').exists()).toBe(false);
    });

    it("lets the platoon leader apply an enforced topic to their sections from the platoon's report", async () => {
        const wrapper = platoonPage({ canSetTopic: true });

        await wrapper.get('#platoon-topic').setValue('  Room clearing ');
        await wrapper.get('[data-testid="topic-enforced"]').trigger('click');
        await wrapper.get('[data-testid="topic-apply"]').trigger('click');

        expect(put).toHaveBeenCalledWith(
            '/reports/2/2026-10-03/topic',
            { subject: 'Room clearing', enforced: true },
            expect.objectContaining({ only: ['topic', 'canSetTopic'], preserveState: true }),
        );
    });

    it('clears a topic', async () => {
        const wrapper = platoonPage({ canSetTopic: true, topic: topic(true) });

        expect(wrapper.get('[data-testid="topic-status"]').text()).toContain('Locked on every section report this week. Set by SFC Hale.J');
        await wrapper.get('[data-testid="topic-clear"]').trigger('click');

        expect(del).toHaveBeenCalledWith('/reports/2/2026-10-03/topic', expect.objectContaining({ only: ['topic', 'canSetTopic'] }));
    });

    it('shows the topic read-only to someone who cannot set it', () => {
        const wrapper = platoonPage({ canSetTopic: false, topic: topic(false) });

        expect(wrapper.get('#platoon-topic').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="topic-status"]').text()).toContain('Each section starts with it and can change it.');
        expect(wrapper.find('[data-testid="topic-apply"]').exists()).toBe(false);
    });

    it('shows a topic from the approved training plan read-only, even to someone who can set topics', () => {
        const wrapper = platoonPage({ canSetTopic: true, topic: { ...topic(true), fromPlan: true } });

        expect(wrapper.get('#platoon-topic').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="topic-status"]').text()).toBe('From the approved training plan. Locked on every section report this week. To change it, change the plan.');
        expect(wrapper.find('[data-testid="topic-apply"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="topic-clear"]').exists()).toBe(false);
    });

    it('hides the topic on a platoon with none set for a viewer who cannot set one', () => {
        expect(platoonPage().find('[data-testid="platoon-topic"]').exists()).toBe(false);
    });

    it('links a platoon to the training plan for the week\'s month, and a section to none (#380)', () => {
        expect(platoonPage().get('[data-testid="training-plan-link"]').attributes('href')).toBe('/reports/2/plans/2026-10');
        expect(platoonPage().get('[data-testid="training-plan-link"]').text()).toBe('Training plan & FTX');
        expect(platoonPage({ week: { ...props().week, beforeFloor: true } }).find('[data-testid="training-plan-link"]').exists()).toBe(false);
        expect(mountShow().find('[data-testid="training-plan-link"]').exists()).toBe(false);
    });
});

describe('Reports/Show deadline banner', () => {
    it('shows an unsent report due within a day, without a link to the page it is on', () => {
        vi.useFakeTimers({ now: new Date('2026-10-10T18:30:00Z') });
        const banner = mountShow().find('[data-testid="report-deadline"]');

        expect(banner.text()).toContain('Report due in 5 h');
        expect(banner.find('a').exists()).toBe(false);
    });

    it('says how long an unsent report is overdue', () => {
        vi.useFakeTimers({ now: new Date('2026-10-12T00:30:00Z') });

        const wrapper = mountShow();
        expect(wrapper.find('[data-testid="report-deadline"]').text()).toContain('Report overdue by 24 h');
        // The deadline notice says it; the header does not say "Deadline passed" as well.
        expect(wrapper.find('[data-testid="countdown"]').exists()).toBe(false);
    });

    it('says nothing is due for a week before the portal was in use, even on its deadline day', () => {
        vi.useFakeTimers({ now: new Date('2026-10-10T23:00:00Z') });
        const wrapper = mountShow({ week: { ...props().week, notDue: true } });

        expect(wrapper.find('[data-testid="report-deadline"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="countdown"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="not-due-line"]').text()).toBe('not due, before the portal was in use');
    });

    it('says "Deadline passed" once the week has left the overdue window and the banner is gone', () => {
        vi.useFakeTimers({ now: new Date('2026-11-02T00:00:00Z') });
        const wrapper = mountShow();

        expect(wrapper.find('[data-testid="report-deadline"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="countdown"]').text()).toBe('Deadline passed');
    });

    it('hides for a sent report and while more than a day is left', () => {
        vi.useFakeTimers({ now: new Date('2026-10-10T18:30:00Z') });
        expect(mountShow({ report: { ...props().report, status: 'sent', sentAt: '2026-10-10T12:00:00+00:00' } }).find('[data-testid="report-deadline"]').exists()).toBe(false);

        vi.setSystemTime(new Date('2026-10-08T16:20:00Z'));
        expect(mountShow().find('[data-testid="report-deadline"]').exists()).toBe(false);

        vi.setSystemTime(new Date('2026-10-31T00:00:00Z'));
        expect(mountShow().find('[data-testid="report-deadline"]').exists()).toBe(false);
    });
});

describe('Reports/Show for a game that can never be read', () => {
    const NOTICE = "Server data can't be read automatically for Battlefield 6. All attendance is self-reported.";
    const noData = {
        trooperId: 7, name: 'Stone.A', sent: true, attended: true, practices: 1, practiceType: 'section', ftx: null, officeHour: null, presenceType: 'public_server',
        otherEvents: null, notes: null, sheetPushedAt: null, discrepancy: null, href: '/staff-report/7/2026-10-03',
        presence: { check: 'no_data', source: 'game server' },
        publicServer: { check: 'no_data', source: 'public server', minutes: null, reason: 'no_server' },
    };

    it('says once near the top that all attendance is self-reported, and the footer drops the capture clause', () => {
        const wrapper = mountShow({ selfReported: 'Battlefield 6' });

        expect(wrapper.findAll('[data-testid="self-reported-notice"]')).toHaveLength(1);
        expect(wrapper.get('[data-testid="self-reported-notice"]').text()).toBe(NOTICE);
        expect(wrapper.get('[data-testid="provenance"]').text()).toContain('All marks are manual.');
        expect(wrapper.get('[data-testid="provenance"]').text()).not.toContain('game server capture');
    });

    it('shows no notice and keeps the capture clause for a game that is read or not set up yet', () => {
        const wrapper = mountShow();

        expect(wrapper.find('[data-testid="self-reported-notice"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="provenance"]').text()).toContain('Marks are manual unless noted as game server capture.');
    });

    it('shows the notice once on a sent roll-up, and its staff panel has no no data alerts', () => {
        const wrapper = mountShow({
            unit: { id: 2, name: '1st Platoon', callsign: '1/A/1-7', type: 'platoon', isLeaf: false, parent: null },
            report: { status: 'sent', notes: '', trainingSubject: '', unaccounted: [], savedAt: null, sentAt: '2026-10-06T22:14:00+00:00', sentBy: 'Haddad.Y' },
            troopers: null,
            names: {},
            children: [],
            loaSync: null,
            staffReports: [noData],
            selfReported: 'Battlefield 6',
        });

        expect(wrapper.findAll('[data-testid="self-reported-notice"]')).toHaveLength(1);
        expect(wrapper.find('[data-testid="staff-reports-panel"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="staff-report-presence"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="staff-report-public-server"]').exists()).toBe(false);
    });
});
