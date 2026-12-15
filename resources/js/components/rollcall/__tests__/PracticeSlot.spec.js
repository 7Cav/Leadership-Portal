import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import PracticeSlot from '../PracticeSlot.vue';
import { HAIR_SPACE } from '@/lib/forumDate';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';

vi.mock('vue-sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/postJson', () => ({ postJson: vi.fn() }));

import { postJson } from '@/lib/postJson';

enableAutoUnmount(afterEach);

const SLOT = { weekday: 4, startMinute: 120, week: { start: '2026-10-29T02:00:00Z', end: '2026-10-29T03:00:00Z', cancelled: false, moved: false, captured: false } };
const factory = (props = {}) => mount(PracticeSlot, { props: { sectionId: 3, week: '2026-10-24', slot: SLOT, ...props }, attachTo: document.body });

describe('PracticeSlot', () => {
    beforeEach(() => postJson.mockReset());

    it('shows the slot in Zulu with a local hint, and no edit control for a reader', () => {
        const wrapper = factory();

        expect(wrapper.text()).toContain('Practice Thu 02 00Z');
        expect(wrapper.find('[data-testid="practice-slot-local"]').text()).toContain('your time');
        expect(wrapper.find('[data-testid="practice-slot-edit"]').exists()).toBe(false);
    });

    it('opens its editor when the no-slot warning asks it to', async () => {
        const wrapper = factory({ slot: null, canEdit: true });

        wrapper.vm.startEditing();
        await flushPromises();
        expect(document.body.querySelector('[data-testid="practice-slot-form"]')).not.toBeNull();
    });

    it('says when the section has no slot, and when this week is cancelled or moved', () => {
        expect(factory({ slot: null }).find('[data-testid="practice-slot-none"]').exists()).toBe(true);
        expect(factory({ slot: { ...SLOT, week: { ...SLOT.week, cancelled: true, start: null } } }).text()).toContain('Cancelled this week');
        expect(factory({ slot: { ...SLOT, week: { ...SLOT.week, moved: true, start: '2026-10-30T01:00:00Z' } } }).text()).toContain('This week Fri 01 00Z');
    });

    it('disables the edit control with the reason', () => {
        const edit = factory({ canEdit: true, disabledReason: 'Read-only while viewing as' }).get('[data-testid="practice-slot-edit"]');

        expect(edit.attributes('disabled')).toBeDefined();
        expect(edit.attributes('title')).toBe('Read-only while viewing as');
    });

    it('saves the slot and emits the server answer', async () => {
        const answer = { ...SLOT, weekday: 3, startMinute: 1439 };
        postJson.mockResolvedValue({ ok: true, status: 200, data: { practiceSlot: answer } });
        const wrapper = factory({ canEdit: true });

        await wrapper.get('[data-testid="practice-slot-edit"]').trigger('click');
        await flushPromises();
        wrapper.findAllComponents(NativeSelect)[0].vm.$emit('update:modelValue', '3');
        wrapper.findAllComponents(Input)[0].vm.$emit('update:modelValue', '23:59');
        await flushPromises();
        document.querySelector('[data-testid="practice-slot-form"]').dispatchEvent(new Event('submit'));
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/rollcall/3/slot', { weekday: 3, start_minute: 1439, week: '2026-10-24' });
        expect(wrapper.emitted('updated')).toEqual([[answer]]);
    });

    it('stays editable on a sent week, says from which week a change applies, and hides the one-week change', async () => {
        const wrapper = factory({ canEdit: true, weekLockedReason: 'This week was sent', changesFrom: '2026-10-31' });
        const edit = wrapper.get('[data-testid="practice-slot-edit"]');

        expect(edit.attributes('disabled')).toBeUndefined();
        await edit.trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="practice-slot-changes-from"]').textContent).toContain('Takes effect from week 31OCT26 to 06NOV26');
        expect(document.body.querySelector('[data-testid="practice-week"]')).toBeNull();
    });

    it('names the first week a change affects on the current week', async () => {
        const wrapper = factory({ canEdit: true, changesFrom: '2026-10-24', currentWeek: '2026-10-24' });

        await wrapper.get('[data-testid="practice-slot-edit"]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="practice-slot-changes-from"]').textContent).toBe('Takes effect from week 24OCT26 to 30OCT26.');
    });

    it('says a change from a past week changes the weekly slot from then on', async () => {
        const wrapper = factory({ canEdit: true, week: '2026-10-10', changesFrom: '2026-10-24', currentWeek: '2026-10-24' });

        await wrapper.get('[data-testid="practice-slot-edit"]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="practice-slot-changes-from"]').textContent).toBe(
            'This is a past week, so it keeps what it had. Changes the weekly slot from week 24OCT26 to 30OCT26 on.',
        );
    });

    it('shows a slot that starts next week', () => {
        const slot = { weekday: 3, startMinute: 1439, effectiveFrom: '2026-10-31', week: { start: null, end: null, cancelled: false, moved: false, captured: false } };
        const wrapper = factory({ slot });

        expect(wrapper.text()).toContain('Practice Wed');
        expect(wrapper.text()).toContain('Z from 31OCT26');
        expect(wrapper.find('[data-testid="practice-slot-starts"]').text()).toBe('Starts next week');
    });
});

// 13DEC26: a platoon FTX standing in for this week's practice.
describe('PracticeSlot with a platoon FTX in place of the practice', () => {
    const FTX = { id: 9, title: 'Night raid', start: '2026-10-25T19:00:00Z', end: '2026-10-25T21:30:00Z', threadUrl: 'https://7cav.us/threads/1/' };

    it('names the FTX instead of a move, and offers no one-off move', async () => {
        const wrapper = factory({ canEdit: true, slot: { ...SLOT, week: { ...SLOT.week, start: FTX.start, end: FTX.end, ftx: FTX } } });

        expect(wrapper.get('[data-testid="practice-slot-ftx"]').text()).toContain(`Platoon FTX in place of SP: Night raid, Sun 19${HAIR_SPACE}00Z to 21${HAIR_SPACE}30Z`);
        expect(wrapper.find('[data-testid="practice-slot-week"]').exists()).toBe(false);
        wrapper.vm.startEditing();
        await flushPromises();
        expect(document.body.querySelector('[data-testid="practice-week"]')).toBeNull();
    });

    it('shows the FTX for a section with no slot of its own', () => {
        const wrapper = factory({ slot: { weekday: null, startMinute: null, effectiveFrom: null, week: { start: FTX.start, end: FTX.end, cancelled: false, moved: false, captured: false, ftx: FTX } } });

        expect(wrapper.find('[data-testid="practice-slot-none"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="practice-slot-ftx"]').text()).toContain('Night raid');
    });
});
