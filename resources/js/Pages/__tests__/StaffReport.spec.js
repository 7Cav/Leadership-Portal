import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import StaffReport from '../StaffReport.vue';

// The staff report page draws what the server sent and posts the picks; it decides nothing about
// who may send.

const posted = vi.fn();
vi.mock('vue-sonner', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');

    return {
        ...(await importOriginal()),
        Head: { template: '<head></head>' },
        Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
        useForm: (data) => {
            const initial = JSON.stringify(data);
            const form = reactive({
                ...data,
                errors: {},
                processing: false,
                get isDirty() {
                    return JSON.stringify(Object.fromEntries(Object.keys(data).map((key) => [key, this[key]]))) !== initial;
                },
            });
            let defaults = { ...data };
            form.defaults = (values) => {
                defaults = { ...defaults, ...values };
            };
            form.reset = () => Object.assign(form, JSON.parse(JSON.stringify(defaults)));
            form.clearErrors = () => {
                form.errors = {};
            };
            let transform = (value) => value;
            form.transform = (fn) => {
                transform = fn;

                return form;
            };
            form.post = (url, options) =>
                posted(
                    url,
                    transform({
                        attended: form.attended,
                        section_ids: [...form.section_ids],
                        practice_type: form.practice_type,
                        ftx_name: form.ftx_name,
                        ftx_date: form.ftx_date,
                        presence_type: form.presence_type,
                        office_hour_date: form.office_hour_date,
                        office_hour_note: form.office_hour_note,
                        other_events: form.other_events,
                        notes: form.notes,
                    }),
                    options,
                );

            return form;
        },
    };
});

const WEEK = {
    date: '2026-10-03',
    start: '2026-10-03T00:00:00+00:00',
    due: '2026-10-10T23:59:00+00:00',
    overdueUntil: '2026-10-31T00:00:00+00:00',
    previous: '2026-09-26',
    next: null,
    beforeFloor: false,
};
const HQ = { id: 3, label: '1/A/1-7', type: 'platoon' };
const SECTIONS = [
    { id: 4, label: '1/1/A/1-7', own: true, group: '1/A/1-7', platoon: '1/A/1-7' },
    { id: 5, label: '2/1/A/1-7', own: true, group: '1/A/1-7', platoon: '1/A/1-7' },
    { id: 9, label: '3/1/A/1-7', own: true, group: '1/A/1-7', platoon: '1/A/1-7' },
];
const BATTALION = { id: 2, label: '1-7', type: 'battalion' };

const HEALTH = {
    unit: { id: 3, label: '1/A/1-7' },
    week: '2026-10-03',
    sp: { numerator: 3, denominator: 4 },
    rc: { numerator: 9, denominator: 10 },
    headcount: 14,
    inRollcall: 12,
    atRisk: 1,
    staff: { met: 1, total: 2 },
    trend: [{ week: '2026-10-03', sp: { numerator: 3, denominator: 4 }, rc: { numerator: 9, denominator: 10 }, headcount: 14, inRollcall: 12, atRisk: 1 }],
};

const page = (props = {}) =>
    mount(StaffReport, {
        props: { trooper: { id: 7, displayName: 'PVT Brandt.L' }, self: true, hq: HQ, week: WEEK, canSend: true, sections: SECTIONS, ...props },
    });

const NONE = { ftx_name: null, ftx_date: null, presence_type: 'none', office_hour_date: null, office_hour_note: null, other_events: '', notes: '' };
const sendButton = (wrapper) => wrapper.find('[data-testid="staff-report-send"]');
// Answers the presence question, without opening the Notes step.
async function answerPresence(wrapper, value = 'none') {
    await wrapper.find('[data-testid="step-presence"]').trigger('click');
    await wrapper.find(`[data-testid="presence-${value}"]`).trigger('click');
}
async function toPicker(props = {}) {
    const wrapper = page(props);
    await wrapper.find('[data-testid="attended-yes"]').trigger('click');
    await wrapper.find('[data-testid="type-sp"]').trigger('click');

    return wrapper;
}

// Pages left mounted keep their leave guard on the document, so each test unmounts its pages.
enableAutoUnmount(afterEach);

describe('StaffReport page', () => {
    beforeEach(() => posted.mockReset());

    it('names the week and the week before by their end date, keeping its own dates as a range (#568)', () => {
        const wrapper = page();

        // The title says whose report; the week sits in the meta line with its arrows (10.18).
        expect(wrapper.find('h1').text()).toBe('Your staff report');
        expect(wrapper.find('[data-slot="page-header"] p').text()).toContain('Week Ending 09OCT26 (03OCT26 to 09OCT26)');
        expect(wrapper.text()).toContain('03OCT26 to 09OCT26');
        expect(wrapper.get('a[aria-label^="Previous week"]').attributes('aria-label')).toBe('Previous week, 26SEP26 to 02OCT26');
    });

    it('asks Yes or No first, as big choices, with Send beside it saying what is missing', async () => {
        const wrapper = page();

        expect(wrapper.find('[data-testid="step-attended"]').attributes('aria-current')).toBe('step');
        expect(wrapper.find('[data-testid="practice-type"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="step-next"]').attributes('disabled')).toBeDefined();
        expect(wrapper.find('[data-testid="step-details"]').attributes('disabled')).toBeDefined();
        expect(sendButton(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.find('[data-testid="send-missing"]').text()).toBe('Answer Yes or No.');
        expect(wrapper.find('[data-testid="send-summary"]').text()).toBe('Not answered yet');
    });

    it('walks Yes, then what it was, then the practices, one question at a time', async () => {
        const wrapper = page();
        await wrapper.find('[data-testid="attended-yes"]').trigger('click');

        expect(wrapper.find('[data-testid="step-kind"]').attributes('aria-current')).toBe('step');
        expect(wrapper.find('[data-testid="type-sp"]').attributes('aria-checked')).toBe('true');
        expect(wrapper.find('[data-testid="step-panel-attended"]').exists()).toBe(false);

        await wrapper.find('[data-testid="type-sp"]').trigger('click');
        expect(wrapper.find('[data-testid="practice-picker"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="step-missing"]').text()).toBe('Pick the section practice you attended.');
        expect(wrapper.find('[data-testid="step-next"]').attributes('disabled')).toBeDefined();

        await wrapper.find('[data-testid="step-back"]').trigger('click');
        await wrapper.find('[data-testid="step-back"]').trigger('click');
        expect(wrapper.find('[data-testid="attended-yes"]').attributes('aria-checked')).toBe('true');
    });

    it('goes from No straight to the presence question, then the optional extras', async () => {
        const wrapper = page();
        await wrapper.find('[data-testid="attended-no"]').trigger('click');

        expect(wrapper.find('[data-testid="step-kind"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="step-panel-presence"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="step-missing"]').text()).toBe('Answer the presence question.');
        expect(sendButton(wrapper).attributes('disabled')).toBeDefined();

        expect(wrapper.find('[data-testid="presence-none"]').text()).toContain('I did not');
        await wrapper.find('[data-testid="presence-none"]').trigger('click');
        expect(wrapper.find('[data-testid="send-presence"]').text()).toBe('I did not (no public server hour or office hour)');
        await wrapper.find('[data-testid="step-next"]').trigger('click');
        expect(wrapper.find('[data-testid="step-panel-extras"]').exists()).toBe(true);
        // The last step is the free-text notes, named as such in the stepper and on the panel.
        expect(wrapper.find('[data-testid="step-extras"]').text()).toContain('Notes');
        expect(wrapper.find('[data-testid="step-panel-extras"]').text()).toContain('Notes');
        expect(wrapper.find('[data-testid="notes"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="step-next"]').exists()).toBe(false);
        expect(sendButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('lists the sections of the HQ\'s own unit, and says they are staff guests there', async () => {
        const wrapper = await toPicker();

        const groups = wrapper.findAll('[data-testid="practice-picker"] [data-testid^="sections-"]');
        expect(groups.map((group) => group.find('h3').text())).toEqual(['In 1/A/1-7']);
        expect(groups[0].findAll('li').map((li) => li.text())).toEqual(['1/1/A/1-7', '2/1/A/1-7', '3/1/A/1-7']);
        expect(wrapper.find('[data-testid="practice-picker"]').text()).toContain('Sections in your platoon that play its game. You are on their roll call as a staff guest.');
    });

    it('collapses every platoon but the HQ\'s own when the list spans a battalion, with a disclosure button', async () => {
        const platoons = ['2/A/1-7', '3/A/1-7', '1/B/1-7', '2/B/1-7'];
        const wrapper = await toPicker({
            sections: [
                { id: 4, label: '1/1/A/1-7', own: true, group: '1/A/1-7', platoon: '1/A/1-7' },
                ...platoons.map((platoon, i) => ({ id: 20 + i, label: `1/${platoon}`, own: false, group: null, platoon })),
            ],
        });

        // Not attached to a document, so read v-show's inline style rather than isVisible().
        const rows = (platoon) => wrapper.get(`[data-testid="platoon-${platoon}"] ul`);
        const toggle = wrapper.find('[data-testid="platoon-toggle-1/B/1-7"]');
        expect(wrapper.find('[data-testid="platoon-toggle-1/A/1-7"]').exists()).toBe(false);
        expect(rows('1/A/1-7').attributes('style') ?? '').not.toContain('display: none');
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(rows('1/B/1-7').attributes('style')).toContain('display: none');

        await toggle.trigger('click');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(rows('1/B/1-7').attributes('style') ?? '').not.toContain('display: none');
    });

    it('shows each pick as a chip in the summary card that removes it, and posts the picks', async () => {
        const wrapper = await toPicker();
        await wrapper.find('[data-testid="section-4"]').trigger('click');
        await wrapper.find('[data-testid="section-9"]').trigger('click');
        await wrapper.find('[data-testid="section-5"]').trigger('click');

        expect(wrapper.find('[data-testid="send-bar"] [data-testid="picked-chips"]').text()).toContain('3/1/A/1-7');
        expect(wrapper.find('[data-testid="send-summary"]').text()).toBe('Yes: 1/1/A/1-7, 3/1/A/1-7, 2/1/A/1-7');

        await wrapper.find('[data-testid="chip-remove-5"]').trigger('click');
        expect(wrapper.find('[data-testid="section-5"]').attributes('data-state')).toBe('unchecked');
        // Presence still to answer.
        expect(sendButton(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.find('[data-testid="step-next"]').attributes('disabled')).toBeUndefined();

        await answerPresence(wrapper);
        expect(sendButton(wrapper).attributes('disabled')).toBeUndefined();
        await wrapper.find('[data-testid="step-extras"]').trigger('click');
        await wrapper.find('form').trigger('submit');
        expect(posted).toHaveBeenCalledWith('/staff-report/7/2026-10-03', { attended: true, section_ids: [4, 9], practice_type: 'sp', ...NONE }, expect.any(Object));
    });

    it('asks before sending when the Notes step was never opened, and sends anyway or goes to Notes', async () => {
        const wrapper = mount(StaffReport, {
            props: { trooper: { id: 7, displayName: 'PVT Brandt.L' }, self: true, hq: HQ, week: WEEK, canSend: true, sections: SECTIONS },
            attachTo: document.body,
        });
        await wrapper.find('[data-testid="attended-yes"]').trigger('click');
        await wrapper.find('[data-testid="type-sp"]').trigger('click');
        await wrapper.find('[data-testid="section-4"]').trigger('click');
        await answerPresence(wrapper);

        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(posted).not.toHaveBeenCalled();
        expect(document.body.querySelector('[data-testid="notes-dialog"]')?.textContent).toContain('Send without notes?');

        document.body.querySelector('[data-testid="notes-dialog-go"]').click();
        await flushPromises();
        expect(wrapper.find('[data-testid="step-panel-extras"]').exists()).toBe(true);
        expect(posted).not.toHaveBeenCalled();

        // Notes seen once: Send goes straight through.
        await wrapper.find('form').trigger('submit');
        expect(posted).toHaveBeenCalledTimes(1);
        wrapper.unmount();
        document.body.innerHTML = '';
    });

    it('asks before leaving with picks not sent, but not on Send', async () => {
        // happy-dom has no window.confirm, so it is set here rather than spied on.
        const confirm = (window.confirm = vi.fn().mockReturnValue(false));
        const leave = (method) => {
            const event = new CustomEvent('inertia:before', { cancelable: true, detail: { visit: { method, url: new URL('http://localhost/') } } });
            document.dispatchEvent(event);

            return event.defaultPrevented;
        };
        const wrapper = page();
        expect(leave('get')).toBe(false);
        expect(confirm).not.toHaveBeenCalled();

        await wrapper.find('[data-testid="attended-yes"]').trigger('click');
        expect(leave('post')).toBe(false);
        expect(confirm).not.toHaveBeenCalled();
        expect(leave('get')).toBe(true);
        expect(confirm).toHaveBeenCalledWith('Leave this page? Your changes are not saved.');

        wrapper.unmount();
        confirm.mockClear();
        expect(leave('get')).toBe(false);
        expect(confirm).not.toHaveBeenCalled();
        confirm.mockRestore();
    });

    it('sends anyway from the question', async () => {
        const wrapper = mount(StaffReport, {
            props: { trooper: { id: 7, displayName: 'PVT Brandt.L' }, self: true, hq: HQ, week: WEEK, canSend: true, sections: SECTIONS },
            attachTo: document.body,
        });
        await wrapper.find('[data-testid="attended-yes"]').trigger('click');
        await wrapper.find('[data-testid="type-sp"]').trigger('click');
        await wrapper.find('[data-testid="section-4"]').trigger('click');
        await answerPresence(wrapper);
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        document.body.querySelector('[data-testid="notes-dialog-send"]').click();
        await flushPromises();
        expect(posted).toHaveBeenCalledWith('/staff-report/7/2026-10-03', { attended: true, section_ids: [4], practice_type: 'sp', ...NONE }, expect.any(Object));
        wrapper.unmount();
        document.body.innerHTML = '';
    });

    it('posts "No" with no practices', async () => {
        const wrapper = page();
        await wrapper.find('[data-testid="attended-no"]').trigger('click');

        expect(wrapper.find('[data-testid="send-summary"]').text()).toBe('No');
        await wrapper.find('[data-testid="presence-none"]').trigger('click');
        await wrapper.find('[data-testid="step-next"]').trigger('click');
        await wrapper.find('form').trigger('submit');

        expect(posted).toHaveBeenCalledWith('/staff-report/7/2026-10-03', { attended: false, section_ids: [], practice_type: null, ...NONE }, expect.any(Object));
    });

    it('opens on the practices when entries are there, says who entered them, and warns when one is left out', async () => {
        const wrapper = page({ entries: [{ sectionId: 5, section: '2/1/A/1-7', enteredBy: 'Mercer.J', selfReported: false }] });

        expect(wrapper.find('[data-testid="step-details"]').attributes('aria-current')).toBe('step');
        expect(wrapper.find('[data-testid="section-5"]').attributes('data-state')).toBe('checked');
        expect(wrapper.find('[data-testid="entered-5"]').text()).toBe('Entered by Mercer.J');
        expect(wrapper.find('[data-testid="dropped-note"]').exists()).toBe(false);

        await wrapper.find('[data-testid="chip-remove-5"]').trigger('click');

        expect(wrapper.find('[data-testid="dropped-note"]').text()).toContain('2/1/A/1-7');
    });

    it('shows the game server sighting as a hint, never picked', async () => {
        const wrapper = await toPicker({ seen: [9] });

        expect(wrapper.find('[data-testid="seen-9"]').text()).toBe('Seen on the game server');
        expect(wrapper.find('[data-testid="section-9"]').attributes('data-state')).toBe('unchecked');
    });

    it('narrows the sections by name, and says when none match or none play the game', async () => {
        const wrapper = await toPicker();
        await wrapper.find('[data-testid="section-filter"]').setValue('3/1');

        expect(wrapper.find('[data-testid="section-4"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="section-9"]').exists()).toBe(true);

        await wrapper.find('[data-testid="section-filter"]').setValue('zzz');
        expect(wrapper.find('[data-testid="sections-empty"]').text()).toBe('No section matches "zzz".');

        const none = await toPicker({ sections: [] });
        expect(none.find('[data-testid="sections-empty"]').text()).toBe("No section plays your HQ's game.");
    });

    it('shows the FTX name and date only for an FTX, its sections optional', async () => {
        const wrapper = page();
        await wrapper.find('[data-testid="attended-yes"]').trigger('click');
        await wrapper.find('[data-testid="type-ftx"]').trigger('click');

        expect(wrapper.find('[data-testid="ftx-fields"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="ftx-date"]').attributes('min')).toBe('2026-10-03');
        expect(wrapper.find('[data-testid="ftx-date"]').attributes('max')).toBe('2026-10-09');
        expect(wrapper.find('[data-testid="practice-picker"]').text()).toContain('Sections that took part (optional)');

        await wrapper.find('[data-testid="step-back"]').trigger('click');
        await wrapper.find('[data-testid="type-sp"]').trigger('click');
        expect(wrapper.find('[data-testid="ftx-fields"]').exists()).toBe(false);
    });

    it('sends an FTX with its name and a date in the week, and holds it back otherwise', async () => {
        const wrapper = page();
        await wrapper.find('[data-testid="attended-yes"]').trigger('click');
        await wrapper.find('[data-testid="type-ftx"]').trigger('click');
        expect(wrapper.find('[data-testid="send-missing"]').text()).toBe('Give the name of the FTX.');

        await wrapper.find('[data-testid="ftx-name"]').setValue('Operation Anvil');
        await wrapper.find('[data-testid="ftx-date"]').setValue('2026-10-10');
        // The Saturday after is outside the week.
        expect(sendButton(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.find('[data-testid="send-missing"]').text()).toContain('Pick the FTX date');

        await wrapper.find('[data-testid="ftx-date"]').setValue('2026-10-05');
        await wrapper.find('[data-testid="step-next"]').trigger('click');
        await wrapper.find('[data-testid="presence-public_server"]').trigger('click');
        expect(wrapper.find('[data-testid="send-presence"]').text()).toBe('Public server hour');
        await wrapper.find('[data-testid="step-next"]').trigger('click');
        await wrapper.find('[data-testid="other-events"]').setValue('Range day');
        await wrapper.find('[data-testid="notes"]').setValue('Ran OPFOR.');
        expect(wrapper.find('[data-testid="send-extras"]').text()).toBe('Other events, Notes');
        expect(sendButton(wrapper).attributes('disabled')).toBeUndefined();
        await wrapper.find('form').trigger('submit');

        expect(posted).toHaveBeenCalledWith(
            '/staff-report/7/2026-10-03',
            {
                attended: true, section_ids: [], practice_type: 'ftx', ...NONE, ftx_name: 'Operation Anvil', ftx_date: '2026-10-05', presence_type: 'public_server',
                other_events: 'Range day', notes: 'Ran OPFOR.',
            },
            expect.any(Object),
        );
    });

    // #553: the week's calendar events for the HQ's game, each of its kind by the forum calendar it is filed in.
    const EVENTS = {
        state: 'listed',
        game: 'Hell Let Loose',
        readAt: '2026-10-09T11:50:00Z',
        lastReadFailed: false,
        items: [
            { name: 'Operation Overlord', start: '2026-10-04T20:00:00Z', url: null, kind: 'operation' },
            { name: 'BICT', start: '2026-10-05T01:00:00Z', url: null, kind: 'class' },
            { name: 'FTX Bocage', start: '2026-10-06T19:00:00Z', url: null, kind: 'ftx' },
            { name: '[HLL] Joint night', start: '2026-10-07T01:00:00Z', url: null, kind: null },
        ],
    };

    it('offers the FTXs of the week to pick, and an event tied only by its title, filling in the name and date (#553)', async () => {
        const wrapper = page({ events: EVENTS });
        await wrapper.find('[data-testid="attended-yes"]').trigger('click');
        await wrapper.find('[data-testid="type-ftx"]').trigger('click');

        const picker = wrapper.find('[data-testid="ftx-events"]');
        expect(picker.text()).toContain('Which FTX was it?');
        expect(picker.findAll('[data-testid^="ftx-event-"]').map((tile) => tile.text())).toEqual([
            expect.stringContaining('FTX Bocage'),
            expect.stringContaining('[HLL] Joint night'),
        ]);

        await wrapper.find('[data-testid="ftx-event-0"]').trigger('click');
        expect(wrapper.find('[data-testid="ftx-name"]').element.value).toBe('FTX Bocage');
        expect(wrapper.find('[data-testid="ftx-date"]').element.value).toBe('2026-10-06');
        expect(wrapper.find('[data-testid="ftx-event-0"]').attributes('aria-checked')).toBe('true');
    });

    it('offers a battalion HQ the operations or the classes of the week, each kind on its own (#553)', async () => {
        const wrapper = page({ hq: BATTALION, events: EVENTS });
        await wrapper.find('[data-testid="attended-yes"]').trigger('click');
        await wrapper.find('[data-testid="type-operation"]').trigger('click');
        expect(wrapper.find('[data-testid="ftx-events"]').text()).toContain('Which operation was it?');
        expect(wrapper.findAll('[data-testid^="ftx-event-"]').map((tile) => tile.text())).toEqual([
            expect.stringContaining('Operation Overlord'),
            expect.stringContaining('[HLL] Joint night'),
        ]);

        await wrapper.find('[data-testid="step-back"]').trigger('click');
        await wrapper.find('[data-testid="type-class"]').trigger('click');
        expect(wrapper.findAll('[data-testid^="ftx-event-"]').map((tile) => tile.text())).toEqual([
            expect.stringContaining('BICT'),
            expect.stringContaining('[HLL] Joint night'),
        ]);
    });

    it('says why there is nothing to pick, and leaves the name and date to type (#553)', async () => {
        const none = page({ events: { ...EVENTS, items: [EVENTS.items[0]] } });
        await none.find('[data-testid="attended-yes"]').trigger('click');
        await none.find('[data-testid="type-ftx"]').trigger('click');
        expect(none.find('[data-testid="ftx-events-none"]').text()).toBe('No Hell Let Loose FTXs on the 7Cav calendar this week. Type the name and date of the FTX.');
        expect(none.find('[data-testid="ftx-fields"]').exists()).toBe(true);

        const gameless = page({ events: { state: 'no_game', game: null, items: [], readAt: null, lastReadFailed: false } });
        await gameless.find('[data-testid="attended-yes"]').trigger('click');
        await gameless.find('[data-testid="type-ftx"]').trigger('click');
        expect(gameless.find('[data-testid="ftx-events-none"]').text()).toContain('Your HQ plays no game');

        const sp = page({ events: EVENTS });
        await sp.find('[data-testid="attended-yes"]').trigger('click');
        await sp.find('[data-testid="type-sp"]').trigger('click');
        expect(sp.find('[data-testid="ftx-events"]').exists()).toBe(false);
    });

    it('offers platoon and company HQs SP or FTX, and a battalion HQ SP, Operation, Class or Other official event', async () => {
        const platoon = page();
        await platoon.find('[data-testid="attended-yes"]').trigger('click');
        expect(platoon.findAll('[data-testid^="type-"]').map((tile) => tile.attributes('data-testid'))).toEqual(['type-sp', 'type-ftx']);

        const battalion = page({ hq: BATTALION });
        expect(battalion.find('[data-testid="step-panel-attended"] legend').text()).toBe('Did you attend a section practice, an operation, a class or another official event this week?');
        await battalion.find('[data-testid="attended-yes"]').trigger('click');
        expect(battalion.findAll('[data-testid^="type-"]').map((tile) => tile.attributes('data-testid'))).toEqual(['type-sp', 'type-operation', 'type-class', 'type-event']);
    });

    it('sends an operation with its name and date, without sections', async () => {
        const wrapper = page({ hq: BATTALION, entries: [{ sectionId: 4, section: '1/1/A/1-7', enteredBy: 'Stone.A', selfReported: true }] });
        await wrapper.find('[data-testid="step-kind"]').trigger('click');
        await wrapper.find('[data-testid="type-operation"]').trigger('click');

        expect(wrapper.find('[data-testid="practice-picker"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="ftx-fields"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="step-details"]').text()).toContain('Operation');
        expect(wrapper.find('[data-testid="dropped-note"]').text()).toContain('1/1/A/1-7');
        expect(wrapper.find('[data-testid="send-missing"]').text()).toBe('Give the name of the operation.');

        await wrapper.find('[data-testid="ftx-name"]').setValue('Anvil');
        expect(wrapper.find('[data-testid="send-missing"]').text()).toContain('Pick the operation date');
        await wrapper.find('[data-testid="ftx-date"]').setValue('2026-10-06');
        expect(wrapper.find('[data-testid="send-summary"]').text()).toBe('Yes, operation Anvil (06OCT26)');
        await answerPresence(wrapper);
        await wrapper.find('[data-testid="step-extras"]').trigger('click');
        await wrapper.find('form').trigger('submit');

        expect(posted).toHaveBeenCalledWith(
            '/staff-report/7/2026-10-03',
            { attended: true, section_ids: [], practice_type: 'operation', ...NONE, ftx_name: 'Anvil', ftx_date: '2026-10-06' },
            expect.any(Object),
        );
    });

    it('asks for an office hour\'s date and note under presence, at every level', async () => {
        const wrapper = page();
        await wrapper.find('[data-testid="attended-no"]').trigger('click');
        await wrapper.find('[data-testid="presence-office_hour"]').trigger('click');

        expect(wrapper.find('[data-testid="office-hour-fields"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="office-hour-fields"]').text()).not.toContain('in place of');
        expect(wrapper.find('[data-testid="send-missing"]').text()).toContain('Pick the office hour date');

        await wrapper.find('[data-testid="office-hour-date"]').setValue('2026-10-06');
        expect(wrapper.find('[data-testid="send-missing"]').text()).toBe('Say in a few words what the office hour was.');
        await wrapper.find('[data-testid="office-hour-note"]').setValue('Questions from new NCOs');
        expect(wrapper.find('[data-testid="send-presence"]').text()).toBe('Office hour (06OCT26)');
        await wrapper.find('[data-testid="step-extras"]').trigger('click');
        await wrapper.find('form').trigger('submit');

        expect(posted).toHaveBeenCalledWith(
            '/staff-report/7/2026-10-03',
            { attended: false, section_ids: [], practice_type: null, ...NONE, presence_type: 'office_hour', office_hour_date: '2026-10-06', office_hour_note: 'Questions from new NCOs' },
            expect.any(Object),
        );
    });

    it('never shows the staff member the unit health panel on their own form', () => {
        expect(page({ health: null }).find('[data-testid="staff-hq-health"]').exists()).toBe(false);
    });

    it('shows a reader the HQ unit health beside the report', () => {
        const wrapper = page({
            self: false,
            canSend: false,
            report: { sentAt: '2026-10-08T20:00:00+00:00', attended: false, practices: [] },
            health: HEALTH,
        });

        expect(wrapper.find('[data-testid="staff-hq-health"]').text()).toContain('Figures for this week');
        expect(wrapper.find('[data-testid="health-sp"]').text()).toContain('75%');
    });

    it('reads a sent report back as sent, staff guest in their own unit and guest elsewhere (sent before), with no form', () => {
        const wrapper = page({
            canSend: false,
            report: {
                sentAt: '2026-10-08T20:00:00+00:00',
                attended: true,
                practices: [
                    { sectionId: 4, section: '1/1/A/1-7', own: true },
                    { sectionId: 9, section: '1/2/A/1-7', own: false },
                ],
            },
        });

        expect(wrapper.find('[data-testid="status-badge"]').text()).toBe('Sent');
        expect(wrapper.find('[data-testid="staff-report-answer"]').text()).toBe('Attended 2 section practices.');
        expect(wrapper.find('[data-testid="staff-report-sent"]').text()).not.toContain('final');
        expect(wrapper.findAll('[data-testid="staff-report-practices"] li').map((li) => li.text())).toEqual(['1/1/A/1-7Staff guest', '1/2/A/1-7Guest']);
        expect(wrapper.find('[data-testid="staff-report-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="staff-report-discrepancy"]').exists()).toBe(false);
    });

    it('offers Edit report on a sent report until its deadline, and lists its earlier versions', () => {
        const wrapper = page({
            canSend: false,
            canEdit: true,
            report: {
                sentAt: '2026-10-10T18:00:00+00:00',
                attended: false,
                practices: [],
                revisions: [
                    {
                        sentAt: '2026-10-10T12:00:00+00:00', sentBy: 'SSG Brandt.L', attended: true, practiceType: 'sp', ftx: null, officeHour: null,
                        practices: [{ sectionId: 4, section: '1/1/A/1-7' }], otherEvents: null, notes: null,
                        replaced: { at: '2026-10-10T18:00:00+00:00', by: 'SSG Brandt.L', reason: 'Picked the wrong week' },
                    },
                ],
            },
        });

        expect(wrapper.find('[data-testid="staff-report-edit"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="staff-report-sent"]').text()).not.toContain('A sent staff report is final.');
        expect(wrapper.findAll('[data-testid="staff-report-revision"]')).toHaveLength(1);
    });

    it('asks for the reason once, by its label, when editing a sent report', async () => {
        const wrapper = page({ canSend: false, canEdit: true, report: { sentAt: '2026-10-10T18:00:00+00:00', attended: false, practices: [] } });
        await wrapper.find('[data-testid="staff-report-edit"]').trigger('click');

        const bar = wrapper.find('[data-testid="send-bar"]');
        expect(bar.find('label[for="edit-reason"]').text()).toBe('Reason for the record');
        expect(bar.text()).not.toContain('Give a reason for the record.');
        expect(bar.text()).not.toContain('You can edit it until');
        expect(bar.find('[data-testid="staff-report-reason"]').attributes('placeholder')).toContain('For example');
    });

    it('reads a sent report back as a document, Edit report in the head and the change-until line (10.18)', () => {
        const wrapper = page({
            canEdit: true,
            report: { sentAt: '2026-10-08T20:00:00+00:00', attended: false, practices: [], presenceType: 'none', notes: 'Quiet week.' },
        });

        expect(wrapper.get('[data-slot="page-actions"] [data-testid="staff-report-edit"]').text()).toContain('Edit report');
        expect(wrapper.get('[data-testid="staff-report-sent-line"]').text()).toContain('You can change it until Sat 10OCT26');
        const doc = wrapper.get('[data-testid="staff-report-sent"] article').text();
        expect(doc).toContain('Accountability');
        expect(doc).toContain('Presence');
        expect(doc).toContain('Quiet week.');
    });

    it('reads the presence answer back, with the public server check for a reader', () => {
        const wrapper = page({
            self: false,
            canSend: false,
            report: { sentAt: '2026-10-08T20:00:00+00:00', attended: false, practices: [], presenceType: 'public_server', publicServer: { check: 'conflict', source: 'public server', minutes: 43 } },
        });

        expect(wrapper.find('[data-testid="staff-report-presence-answer"]').text()).toContain('Public server hour');
        expect(wrapper.find('[data-testid="staff-report-public-server"]').text()).toBe('43 minutes of server data');

        const unlinked = page({ canSend: false, report: { sentAt: '2026-10-08T20:00:00+00:00', attended: false, practices: [], presenceType: 'public_server', publicServer: { check: 'no_data', source: 'public server', minutes: null, reason: 'no_identity' } } });
        expect(unlinked.find('[data-testid="staff-report-public-server"]').text()).toBe('No game server data: no game account linked for PVT Brandt.L');

        const none = page({ canSend: false, report: { sentAt: '2026-10-08T20:00:00+00:00', attended: false, practices: [], presenceType: 'none' } });
        expect(none.find('[data-testid="staff-report-presence-answer"]').text()).toBe('I did not (no public server hour or office hour)');

        const confirmed = page({ canSend: false, report: { sentAt: '2026-10-08T20:00:00+00:00', attended: false, practices: [], presenceType: 'public_server', publicServer: { check: 'confirmed', source: 'public server', minutes: 75 } } });
        // A confirmed check reads back in green.
        expect(confirmed.find('[data-testid="staff-report-public-server"]').text()).toBe('75 minutes of server data');

        const before = page({ canSend: false, report: { sentAt: '2026-10-08T20:00:00+00:00', attended: false, practices: [] } });
        expect(before.find('[data-testid="staff-report-presence-answer"]').exists()).toBe(false);
    });

    it('says once that a game that can never be read is self-reported, in place of the no data alerts', () => {
        const report = {
            sentAt: '2026-10-08T20:00:00+00:00', attended: true, practiceType: 'sp', practices: [{ sectionId: 9, section: '1/1/A/1-7' }], presenceType: 'public_server',
            presence: { check: 'no_data', source: 'game server' },
            publicServer: { check: 'no_data', source: 'public server', minutes: null, reason: 'no_server' },
        };

        const quiet = page({ self: false, canSend: false, report, selfReported: 'Battlefield 6' });
        expect(quiet.findAll('[data-testid="self-reported-notice"]')).toHaveLength(1);
        expect(quiet.get('[data-testid="self-reported-notice"]').text()).toBe("Server data can't be read automatically for Battlefield 6. All attendance is self-reported.");
        expect(quiet.find('[data-testid="staff-report-presence"]').exists()).toBe(false);
        expect(quiet.find('[data-testid="staff-report-public-server"]').exists()).toBe(false);

        const loud = page({ self: false, canSend: false, report });
        expect(loud.find('[data-testid="self-reported-notice"]').exists()).toBe(false);
        expect(loud.get('[data-testid="staff-report-presence"]').text()).toBe('No game server data: not set up for this game yet');
    });

    it('reads a class back by its name and date', () => {
        const wrapper = page({ hq: BATTALION, canSend: false, report: { sentAt: '2026-10-08T20:00:00+00:00', attended: true, practiceType: 'class', ftx: { name: 'NCO class', date: '2026-10-06' }, practices: [] } });

        expect(wrapper.find('[data-testid="staff-report-answer"]').text()).toBe('Attended a class, NCO class on 06OCT26.');
    });

    it('reads "No" and an office hour back', () => {
        expect(page({ canSend: false, report: { sentAt: '2026-10-08T20:00:00+00:00', attended: false, practices: [] } }).find('[data-testid="staff-report-answer"]').text())
            .toBe('Did not attend a section practice.');

        const office = page({ canSend: false, report: { sentAt: '2026-10-08T20:00:00+00:00', attended: true, practiceType: 'office_hour', officeHour: { date: '2026-10-06', note: 'NCO questions' }, practices: [] } });
        expect(office.find('[data-testid="staff-report-answer"]').text()).toBe('Held an office hour on 06OCT26.');
        expect(office.find('[data-testid="staff-report-office-hour"]').text()).toBe('NCO questions');
    });

    it('shows a reader the warning when the game server disagrees', () => {
        const wrapper = page({
            self: false,
            canSend: false,
            report: { sentAt: '2026-10-08T20:00:00+00:00', attended: true, practices: [{ sectionId: 4, section: '1/1/A/1-7', own: true }] },
            discrepancy: { notSeen: ['1/1/A/1-7'], seenElsewhere: [] },
        });

        expect(wrapper.find('[data-testid="staff-report-discrepancy"]').attributes('aria-label')).toContain('Reported at 1/1/A/1-7, but the game server capture of that practice did not see them.');
    });

    it('reads a sent FTX back with its other events, notes and the sheet marker', () => {
        const report = {
            sentAt: '2026-10-10T12:00:00+00:00',
            attended: true,
            practiceType: 'ftx',
            ftx: { name: 'Operation Anvil', date: '2026-10-05' },
            otherEvents: 'Range day',
            notes: 'Ran OPFOR.',
            sheetPushedAt: null,
            practices: [],
        };
        const wrapper = page({ canSend: false, report, sheetConfigured: true });

        expect(wrapper.find('[data-testid="staff-report-answer"]').text()).toBe('Attended an FTX, Operation Anvil on 05OCT26.');
        expect(wrapper.find('[data-testid="staff-report-other-events"]').text()).toBe('Range day');
        expect(wrapper.find('[data-testid="staff-report-notes"]').text()).toBe('Ran OPFOR.');
        expect(wrapper.find('[data-testid="staff-report-sheet"]').text()).toBe('Not sent to the sheet yet.');
        expect(page({ canSend: false, sheetConfigured: true, report: { ...report, sheetPushedAt: '2026-10-10T12:01:00+00:00' } }).find('[data-testid="staff-report-sheet"]').text()).toBe('Sent to the sheet.');
        expect(page({ canSend: false, report }).find('[data-testid="staff-report-sheet"]').exists()).toBe(false);
    });

    it('tells a reader who is not the staff member that only they send it', () => {
        expect(page({ self: false, canSend: false }).find('[data-testid="staff-report-unsent"]').text()).toContain('Only PVT Brandt.L can send their staff report.');
    });

    it('says it when the week before is still owed, and links to it', () => {
        expect(page().find('[data-testid="owed-week"]').exists()).toBe(false);

        const wrapper = page({ week: { ...WEEK, owed: '2026-09-26' } });
        const notice = wrapper.get('[data-testid="owed-week"]');
        expect(notice.text().replace(/\s+/g, ' ')).toContain('The report for 26SEP26 to 02OCT26 is not sent. This page sends the report for 03OCT26 to 09OCT26.');
        expect(wrapper.get('[data-testid="owed-week-link"]').attributes('href')).toBe('/staff-report/7/2026-09-26');
        // Red, as an overdue deadline is.
        expect(notice.classes()).toEqual(expect.arrayContaining(['border-destructive/35', 'bg-destructive/7']));
        expect(notice.attributes('role')).toBe('alert');
        // Sent already, the page sends nothing, so it only says what is owed.
        const sent = page({ canSend: false, week: { ...WEEK, owed: '2026-09-26' }, report: { sentAt: '2026-10-05T12:00:00+00:00', attended: false, practices: [] } });
        expect(sent.get('[data-testid="owed-week"]').text()).not.toContain('This page sends');
    });

    it('greys out a practice whose time has not passed, says so next to the section, and does not tick it', async () => {
        const wrapper = await toPicker({
            sections: [
                { ...SECTIONS[0], held: 'held' },
                { ...SECTIONS[1], held: 'upcoming' },
                { ...SECTIONS[2], held: 'no_slot' },
            ],
        });

        expect(wrapper.get('[data-testid="held-4"]').text()).toContain('Held');
        expect(wrapper.get('[data-testid="section-5"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="held-5"]').text()).toContain("Hasn't happened yet");
        expect(wrapper.get('[data-testid="section-row-5"]').attributes('title')).toBe("This practice hasn't happened yet. You can tick it once its time has passed.");
        expect(wrapper.get('[data-testid="section-row-9"]').attributes('title')).toBe('This section has no practice time set yet, so there is no practice to pick.');

        await wrapper.find('[data-testid="section-5"]').trigger('click');
        await wrapper.find('[data-testid="section-9"]').trigger('click');
        await wrapper.find('[data-testid="section-4"]').trigger('click');
        expect(wrapper.find('[data-testid="send-summary"]').text()).toBe('Yes: 1/1/A/1-7');
    });

    it('shows the state label on the line under the section name, as the picked list does', async () => {
        const wrapper = await toPicker({ sections: [{ ...SECTIONS[1], held: 'upcoming' }] });
        const label = wrapper.get('[data-testid="held-5"]');

        expect(label.element.parentElement.previousElementSibling.textContent).toBe('2/1/A/1-7');
        expect(label.element.parentElement.classList.contains('block')).toBe(true);
    });

    it('lets a practice be ticked once its time has passed, marked held or not', async () => {
        const wrapper = await toPicker({
            sections: [
                { ...SECTIONS[0], held: 'unmarked' },
                { ...SECTIONS[1], held: 'not_held' },
            ],
        });

        expect(wrapper.get('[data-testid="held-4"]').text()).toContain('Not marked yet');
        expect(wrapper.get('[data-testid="held-5"]').text()).toContain('Marked not held');
        expect(wrapper.get('[data-testid="section-4"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.get('[data-testid="section-5"]').attributes('disabled')).toBeUndefined();

        await wrapper.find('[data-testid="section-4"]').trigger('click');
        await wrapper.find('[data-testid="section-5"]').trigger('click');
        expect(wrapper.find('[data-testid="send-summary"]').text()).toBe('Yes: 1/1/A/1-7, 2/1/A/1-7');
        expect(wrapper.find('[data-testid="step-missing"]').exists()).toBe(false);
    });

    it('lets an entry on a practice still to come be unticked, and holds the send back while it is ticked', async () => {
        const wrapper = page({
            sections: [{ ...SECTIONS[0], held: 'held' }, { ...SECTIONS[1], held: 'upcoming' }],
            entries: [{ sectionId: 5, section: '2/1/A/1-7', enteredBy: 'Mercer.J', selfReported: false }],
        });

        expect(wrapper.get('[data-testid="section-5"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.get('[data-testid="held-5"]').text()).toContain("Hasn't happened yet");
        expect(wrapper.get('[data-testid="step-missing"]').text()).toBe('Untick 2/1/A/1-7: no practice to claim there yet.');

        await wrapper.find('[data-testid="section-5"]').trigger('click');
        await wrapper.find('[data-testid="section-4"]').trigger('click');
        expect(wrapper.find('[data-testid="step-missing"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="section-5"]').attributes('disabled')).toBeDefined();
    });

    it('says when the section marked a claimed practice as not held, and keeps the report as sent', () => {
        const report = { sentAt: '2026-10-05T12:00:00+00:00', attended: true, practiceType: 'sp', practices: [{ sectionId: 5, section: '2/1/A/1-7', own: true }] };

        expect(page({ canSend: false, report }).find('[data-testid="staff-report-conflict"]').exists()).toBe(false);

        const wrapper = page({ canSend: false, report, conflict: ['2/1/A/1-7'] });
        const conflict = wrapper.get('[data-testid="staff-report-conflict"]');
        expect(conflict.text()).toContain('Conflicting information');
        expect(conflict.text()).toContain("PVT Brandt.L reports attending 2/1/A/1-7's practice, but the section marked it as not held.");
        expect(wrapper.get('[data-testid="staff-report-answer"]').text()).toBe('Attended 1 section practice.');
    });

    it('does not hold back the sections of an FTX', async () => {
        const wrapper = page({ sections: [{ ...SECTIONS[0], held: 'upcoming' }] });
        await wrapper.find('[data-testid="attended-yes"]').trigger('click');
        await wrapper.find('[data-testid="type-ftx"]').trigger('click');

        expect(wrapper.find('[data-testid="held-4"]').exists()).toBe(false);
        await wrapper.find('[data-testid="section-4"]').trigger('click');
        expect(wrapper.find('[data-testid="picked-chips"]').text()).toContain('1/1/A/1-7');
    });

    it('says when there is no report for the week', () => {
        expect(page({ hq: null, canSend: false }).find('[data-testid="staff-report-none"]').text()).toContain('You were not on a platoon, company or battalion HQ when this week ended');
    });

    // Story 10.3: for the one who can send it, the deadline notice is the only place that says the report is overdue.
    describe('report-deadline notice', () => {
        afterEach(() => vi.useRealTimers());

        it('warns a day out and turns critical once overdue', async () => {
            vi.useFakeTimers();
            vi.setSystemTime(new Date('2026-10-10T18:30:00Z'));
            const notice = page().get('[data-testid="report-deadline"]');

            expect(notice.text()).toContain('Report due in 5 h');
            expect(notice.attributes('data-state')).toBe('due');
            expect(notice.attributes('data-tone')).toBe('warning');

            vi.setSystemTime(new Date('2026-10-11T02:00:00Z'));
            const late = page().get('[data-testid="report-deadline"]');
            expect(late.text()).toContain('Report overdue by 2 h');
            expect(late.attributes('data-tone')).toBe('critical');
        });

        it('is not shown to someone who cannot send it, nor once it is sent', () => {
            vi.useFakeTimers();
            vi.setSystemTime(new Date('2026-10-10T18:30:00Z'));

            expect(page({ canSend: false }).find('[data-testid="report-deadline"]').exists()).toBe(false);
            expect(page({ report: { sentAt: '2026-10-10T12:00:00+00:00', attended: false, practices: [] } }).find('[data-testid="report-deadline"]').exists()).toBe(false);
        });
    });
});
