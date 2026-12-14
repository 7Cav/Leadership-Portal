import { afterEach, describe, expect, it } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import SignMarkRow from '../SignMarkRow.vue';

enableAutoUnmount(afterEach);

const TROOPER = { id: 3, cavId: 30, name: 'Vasquez.R', rankShort: 'SGT', rollcall: 'unsigned', status: null, source: null, loa: null, history: [] };
const factory = (trooper = {}, props = {}) => mount(SignMarkRow, { props: { trooper: { ...TROOPER, ...trooper }, editable: true, ...props } });

describe('SignMarkRow (Story 10.12)', () => {
    it('emits each choice with its kind', async () => {
        const wrapper = factory();

        await wrapper.get('[data-kind="signature"] [data-value="will_attend"]').trigger('click');
        await wrapper.get('[data-kind="practice"] [data-value="present"]').trigger('click');
        expect(wrapper.emitted('set')).toEqual([
            ['signature', 'will_attend'],
            ['practice', 'present'],
        ]);
    });

    it('keeps a leave that needs review markable, with its label', () => {
        const wrapper = factory({ loa: { state: 'needs_review', typeLabel: 'LOA' } });

        expect(wrapper.find('[data-slot="choice-locked"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="loa-badge"]').text()).toBe('LOA needs review');
    });

    it('says why a first week is excused, the make-up that was earned and leave coming next week', () => {
        const wrapper = factory({ excused: 'recruit', status: 'makeup', source: 'auto', makeupFrom: { section: '1/1/A/1-7', fromServer: true }, leaveFrom: '2026-10-12' });

        expect(wrapper.get('[data-testid="auto-excused"]').attributes('title')).toBe('First week after joining the Cav, excused automatically.');
        expect(wrapper.get('[data-testid="makeup-from"]').text()).toBe('Make-up at 1/1/A/1-7, seen on the game server');
        expect(wrapper.get('[data-testid="leave-from"]').text()).toBe('Leave from 12OCT26');
    });

    it('marks a signature a reply gave after the week ended Late, with when, and nothing on one in time (0.9.0)', () => {
        const wrapper = factory({ rollcall: 'will_attend', rollcallSource: 'reply', lateSignedAt: '2026-12-19T03:12:00+00:00' });

        expect(wrapper.get('[data-testid="late-badge"]').text()).toBe('Late');
        expect(wrapper.get('[data-testid="late-details"]').text()).toBe('Signed 19DEC26 03\u200A12Z, after the week ended');
        expect(factory({ rollcall: 'will_attend', rollcallSource: 'reply', lateSignedAt: null }).find('[data-testid="late-badge"]').exists()).toBe(false);
    });

    it('sets the SP mark on a swipe right', async () => {
        const wrapper = factory();
        const li = wrapper.get('li');

        await li.trigger('pointerdown', { pointerType: 'touch', clientX: 10, clientY: 10, pointerId: 1 });
        await li.trigger('pointermove', { pointerId: 1, clientX: 30, clientY: 10 });
        await li.trigger('pointermove', { pointerId: 1, clientX: 140, clientY: 12 });
        await li.trigger('pointerup', { pointerId: 1 });
        expect(wrapper.emitted('set')).toEqual([['practice', 'present']]);
    });
});
