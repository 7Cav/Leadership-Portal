import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import FlightPanel from '../FlightPanel.vue';

// The rollcall's flight controls (17DEC26): a section that flies seats its troopers 1-1 to 1-4, then 2-1, with no lead
// needed; leaders choose whether the post shows flights and how it lists them; a company's command may enforce it.

enableAutoUnmount(afterEach);
const post = vi.fn();
vi.mock('@/lib/postJson', () => ({ postJson: (...args) => post(...args) }));

const t = (id, name, rankShort, flight = null, seat = null, role = null) => ({
    id, cavId: 1000 + id, name, rankShort, displayName: `${rankShort} ${name}`, role, leadsFireteam: false, fireteamLeaderId: null, flight, seat,
});
const TROOPERS = [t(1, 'Sl.A', 'SGT', null, null, 'sl'), t(2, 'Wing.B', 'CPL', 1, 2), t(3, 'Pilot.C', 'SPC', 1, 3), t(4, 'New.D', 'PFC')];

const options = (over = {}) => ({
    show: true,
    order: 'by_fireteam',
    slAslLead: false,
    flights: true,
    flightsByDefault: true,
    alphabet: 'nato',
    section: { show: true, order: 'by_fireteam', flights: null },
    company: { id: 7, designation: 'A/ACD', show: null, order: null, slAslLead: false, flights: null },
    can: { edit: true, editPolicy: false },
    ...over,
});
const saved = (over = {}) => ({ ok: true, status: 200, data: { fireteams: options(over), troopers: [] } });

const factory = (props = {}) => mount(FlightPanel, { props: { sectionId: 12, troopers: TROOPERS, fireteams: options(), ...props } });
const find = (wrapper, id) => wrapper.find(`[data-testid="${id}"]`);
const row = (wrapper, id) => find(wrapper, `flight-seat-${id}`);

describe('FlightPanel', () => {
    beforeEach(() => post.mockReset().mockResolvedValue(saved()));

    it('shows each flight with its four seats, an empty lead seat included', async () => {
        const wrapper = factory();
        await find(wrapper, 'flights-toggle').trigger('click');

        expect(find(wrapper, 'flight-1').text()).toBe('Flight 11-1Empty1-2CPL Wing.B1-3SPC Pilot.C1-4Empty');
        expect(find(wrapper, 'flights-summary').text()).toContain('every flight in order');
    });

    it('offers every free seat of the flights there are and of one new flight, the taken ones disabled', () => {
        const select = row(factory(), 4).find('select');
        const groups = select.findAll('optgroup').map((group) => group.attributes('label'));

        expect(groups).toEqual(['Flight 1', 'Flight 2 (new)']);
        expect(select.findAll('option').map((option) => [option.attributes('value'), option.attributes('disabled') !== undefined])).toEqual([
            ['', false],
            ['1-1', false], ['1-2', true], ['1-3', true], ['1-4', false],
            ['2-1', false], ['2-2', false], ['2-3', false], ['2-4', false],
        ]);
        expect(select.findAll('option')[2].text()).toBe('1-2, CPL Wing.B');
        expect(select.findAll('option')[1].text()).toBe('1-1, lead');
    });

    it('seats a trooper, the SL too, and takes one out', async () => {
        const wrapper = factory();

        await row(wrapper, 1).find('select').setValue('2-1');
        await flushPromises();
        expect(post).toHaveBeenLastCalledWith('/rollcall/12/flights', { trooper_id: 1, flight: 2, seat: 1 });

        await row(wrapper, 2).find('select').setValue('');
        await flushPromises();
        expect(post).toHaveBeenLastCalledWith('/rollcall/12/flights', { trooper_id: 2, flight: null, seat: null });
        expect(wrapper.emitted('updated')).toHaveLength(2);
    });

    it('shows the refusal and keeps the seat the server holds', async () => {
        post.mockResolvedValue({ ok: false, status: 422, data: { message: 'Someone else already sits in 1-2.' } });
        const wrapper = factory();

        await row(wrapper, 4).find('select').setValue('1-4');
        await flushPromises();
        expect(find(wrapper, 'flights-error').text()).toBe('Someone else already sits in 1-2.');
        expect(row(wrapper, 4).find('select').element.value).toBe('');
    });

    it('switches back to fireteams and sets the display, unless the company set them', async () => {
        const wrapper = factory();
        await find(wrapper, 'flights-grouping').findAll('button')[0].trigger('click');
        await flushPromises();
        expect(post).toHaveBeenLastCalledWith('/rollcall/12/fireteams/options', { flights: false });

        await find(wrapper, 'flights-order').findAll('button')[0].trigger('click');
        await flushPromises();
        expect(post).toHaveBeenLastCalledWith('/rollcall/12/fireteams/options', { order: 'leaders_first' });

        const locked = factory({ fireteams: options({ company: { id: 7, designation: 'A/ACD', show: true, order: null, slAslLead: false, flights: true } }) });
        expect(find(locked, 'flights-grouping').findAll('button')[0].attributes('disabled')).toBeDefined();
        expect(find(locked, 'flights-show').findAll('button')[0].attributes('disabled')).toBeDefined();
    });

    it('lets the company\'s command make every section fly, sending the whole policy', async () => {
        const wrapper = factory({ fireteams: options({ can: { edit: true, editPolicy: true } }) });

        await find(wrapper, 'flights-policy-grouping').setValue('yes');
        await flushPromises();
        expect(post).toHaveBeenLastCalledWith('/rollcall/12/fireteams/policy', { show: null, order: null, sl_asl_lead: false, flights: true });
    });

    it('is read-only for a viewer who does not command the section, and during a preview', async () => {
        const reader = factory({ fireteams: options({ can: { edit: false, editPolicy: false } }) });
        expect(find(reader, 'flights-read-only').text()).toBe('Only the leaders who command this section can change its flights');
        expect(row(reader, 4).find('select').attributes('disabled')).toBeDefined();

        const preview = factory({ editable: false, disabledReason: 'Read-only while viewing as 1/A/ACD' });
        await row(preview, 4).find('select').setValue('1-4');
        expect(post).not.toHaveBeenCalled();
    });
});
