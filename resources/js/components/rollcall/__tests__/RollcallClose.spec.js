import { afterEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import RollcallClose from '../RollcallClose.vue';
import { Checkbox } from '@/components/ui/checkbox';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

enableAutoUnmount(afterEach);

const COUNTS = { total: 7, present: 6, makeup: 0, missed: 1, excused: 0, unsigned: 1, unmarked: 0, loa: 0 };
const REPORT = { sent: false, href: '/reports/7/2026-11-14' };
const POSTED = { at: '2026-11-14T18:00:00+00:00', by: 'Practice.L' };
const factory = (props = {}) =>
    mount(RollcallClose, {
        props: {
            posted: POSTED,
            editedSincePost: true,
            copied: false,
            postReady: true,
            counts: COUNTS,
            confirmed: true,
            trainingStart: '2026-11-18T23:00:00Z',
            topic: 'Land navigation: map and compass',
            platoon: '1st Platoon',
            report: REPORT,
            ...props,
        },
    });
const checks = (wrapper) => Object.fromEntries(wrapper.findAll('[data-check]').map((li) => [li.attributes('data-check'), li.attributes('data-done') === 'true']));

describe('RollcallClose (#703)', () => {
    it('sums up the report: the training and who attended', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="close-training"]').text()).toMatch(/^Wed 18NOV26 23\s00Z · Land navigation: map and compass$/);
        expect(wrapper.get('[data-testid="close-attendance"]').text()).toMatch(/^6 attended · 1 not attended · 1 unsigned · \d+ on LOA\. Two things before the report goes out\.$/);
        expect(wrapper.get('[data-testid="close-post"]').text()).toContain('edit the post you made on 14NOV26');
    });

    it('shows the reply reader\'s check of the post with the thread link, and nothing without a link', () => {
        expect(factory().find('[data-testid="post-check"]').exists()).toBe(false);

        const found = factory({ posted: { ...POSTED, threadUrl: 'https://7cav.us/threads/rc.5/', check: { status: 'found', detail: null, at: '2026-11-14T19:05:00+00:00' } } });
        expect(found.get('[data-testid="close-post"] [data-testid="post-check"]').text()).toBe('Post found in the thread, checked 14NOV26 19\u200A05Z');

        const flagged = factory({ posted: { ...POSTED, threadUrl: 'https://7cav.us/threads/rc.5/', check: { status: 'not_leader', detail: 'Nextdoor.N', at: '2026-11-14T19:05:00+00:00' } } });
        expect(flagged.get('[data-testid="post-check"]').attributes('data-state')).toBe('flagged');
        expect(flagged.get('[data-testid="post-check"]').text()).toContain('started by Nextdoor.N');
    });

    it('lists what is done before closing, the forum post only once it was edited after the last change', () => {
        expect(checks(factory())).toEqual({ confirmed: true, marked: true, edited: false });
        expect(checks(factory({ editedSincePost: false }))).toEqual({ confirmed: true, marked: true, edited: true });
        expect(checks(factory({ confirmed: false, counts: { ...COUNTS, unmarked: 2 } }))).toMatchObject({ confirmed: false, marked: false });
    });

    it('copies the updated post, then stamps it posted when the leader ticks that they edited the forum post', async () => {
        const wrapper = factory();

        expect(wrapper.findComponent(Checkbox).props('disabled')).toBe(true);
        await wrapper.get('[data-testid="close-copy"]').trigger('click');
        expect(wrapper.emitted('copy')).toHaveLength(1);

        await wrapper.setProps({ copied: true });
        expect(wrapper.findComponent(Checkbox).props('disabled')).toBe(false);
        wrapper.findComponent(Checkbox).vm.$emit('update:modelValue', true);
        expect(wrapper.emitted('mark-posted')).toHaveLength(1);
    });

    it('lets the leader untick "I edited the forum post" after a misclick, without copying again', () => {
        const wrapper = factory({ editedSincePost: false, posted: { at: '2026-10-08T16:20:00+00:00', by: 'Vasquez.R', threadUrl: null, canUndo: true } });

        expect(wrapper.findComponent(Checkbox).props('disabled')).toBe(false);
        wrapper.findComponent(Checkbox).vm.$emit('update:modelValue', false);
        expect(wrapper.emitted('unmark-edited')).toHaveLength(1);
        expect(wrapper.emitted('mark-posted')).toBeUndefined();
    });

    it('keeps the tick when there is no edit to undo, and says why', () => {
        const wrapper = factory({ editedSincePost: false, posted: { at: '2026-10-08T16:20:00+00:00', by: 'Vasquez.R', threadUrl: null, canUndo: false } });

        expect(wrapper.findComponent(Checkbox).props('disabled')).toBe(true);
        expect(wrapper.get('[data-testid="close-edited"]').attributes('title')).toBe('Your forum post already has every mark. There is no edit to undo.');
    });

    it('closes and sends for review, unless the screen is read-only', async () => {
        const wrapper = factory();

        await wrapper.get('[data-testid="close-send"]').trigger('click');
        expect(wrapper.emitted('send')).toHaveLength(1);
        expect(factory({ disabledReason: 'Read-only' }).get('[data-testid="close-send"]').attributes('disabled')).toBeDefined();
        // The report's send needs the practice confirmed (#634), so the close waits for it and says so.
        const unconfirmed = factory({ confirmed: false }).get('[data-testid="close-send"]');
        expect(unconfirmed.attributes('disabled')).toBeDefined();
        expect(unconfirmed.attributes('title')).toBe('Confirm the practice took place first');
    });

    it('asks for the practice confirmation beside the note, as the header no longer shows it (Story 10.12 story match)', async () => {
        const wrapper = factory({ confirmed: false });

        expect(wrapper.get('[data-testid="close-missing"]').text()).toContain('Confirm the practice took place first.');
        await wrapper.get('[data-testid="close-confirm"]').trigger('click');
        expect(wrapper.emitted('confirm')).toHaveLength(1);
        expect(factory({ confirmed: false, confirmBlocked: 'Read-only' }).get('[data-testid="close-confirm"]').attributes('disabled')).toBeDefined();
        expect(factory().find('[data-testid="close-missing"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Closing locks signatures and marks. Editing the report reopens it.');
    });

    it('folds the training, notes and checks under the two steps, as the story shows only those (Story 10.12 story match)', async () => {
        const wrapper = factory();
        const toggle = wrapper.get('[data-testid="close-more-toggle"]');

        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(wrapper.get('[data-testid="close-more"]').attributes('style')).toContain('display: none');
        await toggle.trigger('click');
        expect(wrapper.get('[data-testid="close-more"]').attributes('style') ?? '').not.toContain('display: none');
    });

    it('waits for the practice slot too, confirmed or not, and lists it as a check', () => {
        const wrapper = factory({ slotSet: false });
        const send = wrapper.get('[data-testid="close-send"]');

        expect(send.attributes('disabled')).toBeDefined();
        expect(send.attributes('title')).toBe('Set the practice slot first');
        expect(wrapper.get('[data-check="slot"]').attributes('data-done')).toBe('false');
        expect(factory().find('[data-check="slot"]').exists()).toBe(false);
    });

    it('says a sent week is closed and locked, and points to the report', () => {
        const wrapper = factory({ report: { ...REPORT, sent: true } });

        expect(wrapper.find('[data-testid="close-send"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="close-sent"]').text()).toContain('Closed and sent to 1st Platoon staff');
        expect(wrapper.get('[data-testid="close-sent"] a').attributes('href')).toBe('/reports/7/2026-11-14');
    });

    it('shows the notes and reasons read-only on a reopened report, pointing to the report page to change them (#1021)', async () => {
        const draft = { notes: 'Sent notes', unaccounted: [], reasons: [{ value: 'no_notice', label: 'No notice' }] };
        const troopers = [{ id: 3, display_name: 'Missed.M', status: 'missed', rollcall: 'signed' }];
        const wrapper = factory({ report: { ...REPORT, editing: true }, draft, troopers });

        expect(wrapper.get('[data-testid="close-notes"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('#close-reason-3').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="close-editing"]').text()).toContain('Change its notes and reasons on the report page');
        expect(wrapper.get('[data-testid="close-editing"] a').attributes('href')).toBe('/reports/7/2026-11-14');
        // The re-send stays reachable: it opens the report page's send dialog.
        expect(wrapper.get('[data-testid="close-send"]').attributes('disabled')).toBeUndefined();
        await wrapper.get('[data-testid="close-notes"]').setValue('Changed');
        expect(wrapper.emitted('update:draft')).toBeUndefined();

        const open = factory({ draft, troopers });
        expect(open.get('[data-testid="close-notes"]').attributes('disabled')).toBeUndefined();
        expect(open.get('#close-reason-3').attributes('disabled')).toBeUndefined();
        expect(open.find('[data-testid="close-editing"]').exists()).toBe(false);
    });

    it('draws the ringed check when the report is sent on this visit, not when the week opens closed', async () => {
        const opened = factory({ report: { ...REPORT, sent: true } });
        expect(opened.find('[data-testid="close-sent-check"]').exists()).toBe(false);

        const wrapper = factory({ confirmed: true });
        await wrapper.setProps({ report: { ...REPORT, sent: true } });
        await new Promise((resolve) => window.requestAnimationFrame(resolve));
        await wrapper.vm.$nextTick();
        expect(wrapper.find('[data-testid="close-sent-check"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="close-sent"]').classes()).toContain('animate-motion-rise');
    });
    it.each([
        ['a', false, true],
        ['c', false, false],
        ['d', true, false],
        ['e', false, false],
    ])('plays Closed variant %s on the send (ring %s, stamp %s)', async (variant, ring, stamp) => {
        const wrapper = factory({ confirmed: true, closedMotion: variant });
        await wrapper.setProps({ report: { ...REPORT, sent: true } });
        await new Promise((resolve) => window.requestAnimationFrame(resolve));
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-testid="close-sent-check"]').exists()).toBe(ring);
        expect(wrapper.find('.close-stamp').exists()).toBe(stamp);
        expect(wrapper.get('[data-testid="close-sent"]').classes().includes('animate-motion-rise')).toBe(variant !== 'e');
    });
});
