import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import RollcallCreate from '../RollcallCreate.vue';

vi.mock('vue-sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/postJson', () => ({ postJson: vi.fn() }));

import { toast } from 'vue-sonner';
import { postJson } from '@/lib/postJson';

enableAutoUnmount(afterEach);

// Wednesdays 2300Z; this week (14NOV26 to 20NOV26) on the slot.
const SLOT = { weekday: 3, startMinute: 1380, effectiveFrom: null, week: { start: '2026-11-18T23:00:00Z', end: '2026-11-19T00:00:00Z', cancelled: false, moved: false, captured: false } };
const TRAINING = { subject: null, enforced: false, platoon: null, canEdit: true };
const ANSWER = { flow: { version: 2, created: { at: '2026-11-14T18:00:00+00:00', by: 'Practice.L' } }, training: TRAINING, practiceSlot: SLOT };
const factory = (props = {}) => mount(RollcallCreate, { props: { sectionId: 7, week: '2026-11-14', slot: SLOT, training: TRAINING, editable: true, ...props } });

describe('RollcallCreate (#703)', () => {
    beforeEach(() => {
        postJson.mockReset().mockResolvedValue({ ok: true, status: 200, data: ANSWER });
        toast.error.mockReset();
    });

    it('prefills the date from the slot, offering the days of this Cav week only', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="create-day"] input:checked').element.value).toBe('3');
        expect(wrapper.get('[data-testid="create-time"]').element.value).toBe('2300');
        expect(wrapper.findAll('[data-testid="create-day"] label').map((o) => o.text())).toEqual([
            'Sat14NOV', 'Sun15NOV', 'Mon16NOV', 'Tue17NOV', 'Wed18NOV', 'Thu19NOV', 'Fri20NOV',
        ]);
        expect(wrapper.text()).toContain('Another day or time moves this week only.');
    });

    it('labels the topic field "Topic", with a placeholder saying what goes in it', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="create-topic"]').attributes('placeholder')).toBe("Type this week's training topic");
        expect(wrapper.get('label[for="create-topic"]').text()).toBe('Topic');
    });

    it('keeps a typed topic when the practice slot is set, and takes the date from the new slot', async () => {
        const wrapper = factory({ slot: null });

        await wrapper.get('[data-testid="create-topic"]').setValue('Land navigation');
        // Setting the slot reloads the page's props: the slot, and the training as the server has it (no topic yet).
        await wrapper.setProps({ slot: SLOT, training: { ...TRAINING } });

        expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('Land navigation');
        expect(wrapper.get('[data-testid="create-day"] input:checked').element.value).toBe('3');
    });

    it('takes a new topic from the platoon when nothing was typed, and always shows an enforced one', async () => {
        const wrapper = factory();

        await wrapper.setProps({ training: { ...TRAINING, subject: 'Radio', platoon: '1/C/ACD' } });
        expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('Radio');

        await wrapper.get('[data-testid="create-topic"]').setValue('Mine');
        await wrapper.setProps({ training: { ...TRAINING, subject: 'Convoy', platoon: '1/C/ACD', enforced: true } });
        expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('Convoy');
    });

    it('creates the roll call with the date as offered and the typed topic', async () => {
        const wrapper = factory();

        await wrapper.get('[data-testid="create-topic"]').setValue('  Land navigation ');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith('/rollcall/7/create', { week: '2026-11-14', moved_to: '2026-11-18T23:00:00.000Z', cancelled: false, subject: 'Land navigation' });
        expect(wrapper.emitted('created')[0]).toEqual([ANSWER]);
    });

    it('sends a changed date as this week\'s new start', async () => {
        const wrapper = factory();

        await wrapper.get('[data-testid="create-day"] input[value="4"]').setValue(true);
        await wrapper.get('[data-testid="create-time"]').setValue('2030');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(postJson.mock.calls[0][1].moved_to).toBe('2026-11-19T20:30:00.000Z');
    });

    it('locks a topic the platoon enforces, names the platoon, and sends no topic for it', async () => {
        const wrapper = factory({ training: { subject: 'Land navigation: map and compass', enforced: true, platoon: '1st Platoon', canEdit: false } });

        expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('Land navigation: map and compass');
        expect(wrapper.get('[data-testid="create-topic"]').attributes('readonly')).toBeDefined();
        expect(wrapper.get('[data-testid="create-topic-source"]').text()).toBe("Set by 1st Platoon, which enforces it, so it can't be changed here.");
        expect(wrapper.find('[data-testid="create-no-topic"]').exists()).toBe(false);

        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(postJson.mock.calls[0][1]).not.toHaveProperty('subject');
    });

    it('leaves the topic empty and editable with no platoon topic, and says so', () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('');
        expect(wrapper.get('[data-testid="create-topic"]').attributes('readonly')).toBeUndefined();
        expect(wrapper.find('[data-testid="create-no-topic"]').exists()).toBe(true);
    });

    it('cancels this week\'s practice with "Practice will not take place"', async () => {
        const wrapper = factory();

        await wrapper.get('[data-testid="create-not-held"]').trigger('click');
        await flushPromises();

        expect(postJson.mock.calls[0][1]).toMatchObject({ moved_to: null, cancelled: true });
    });

    it('offers to set a slot when the section has none, and creates without a date', async () => {
        const wrapper = factory({ slot: null });

        expect(wrapper.find('[data-testid="create-day"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="create-not-held"]').exists()).toBe(false);
        await wrapper.get('[data-testid="create-no-slot"] button').trigger('click');
        expect(wrapper.emitted('set-slot')).toHaveLength(1);

        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(postJson.mock.calls[0][1].moved_to).toBeNull();
    });

    it('says why a create failed and stays on the form', async () => {
        postJson.mockResolvedValue({ ok: false, status: 422, data: { message: 'The practice was already captured.' } });
        const wrapper = factory();

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(toast.error).toHaveBeenCalled();
        expect(wrapper.emitted('created')).toBeUndefined();
    });

    it('asks the page to reload when the week was sent meanwhile', async () => {
        postJson.mockResolvedValue({ ok: false, status: 409, data: { locked: true, message: 'Locked' } });
        const wrapper = factory();

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.emitted('locked')).toHaveLength(1);
    });

    it('creates the week without a date when the slot only starts in a later week', async () => {
        const wrapper = factory({ slot: { ...SLOT, effectiveFrom: '2026-11-21', week: { ...SLOT.week, start: null, end: null } } });

        expect(wrapper.find('[data-testid="create-day"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="create-not-held"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="create-slot-later"]').exists()).toBe(true);
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(postJson.mock.calls[0][1]).toMatchObject({ moved_to: null, cancelled: false });
    });

    describe('last week\'s topic (0.9.0)', () => {
        const LAST = { subject: 'Land navigation', week: '2026-11-07' };

        it('offers last week\'s topic without filling the field, and fills it on click', async () => {
            const wrapper = factory({ lastTopic: LAST });

            expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('');
            expect(wrapper.get('[data-testid="create-last-topic"]').text()).toBe('Last week: Land navigation. Use it again');

            await wrapper.get('[data-testid="create-last-topic"] button').trigger('click');
            expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('Land navigation');
            expect(wrapper.find('[data-testid="create-last-topic"]').exists()).toBe(false);

            await wrapper.get('form').trigger('submit');
            await flushPromises();
            expect(postJson.mock.calls[0][1].subject).toBe('Land navigation');
        });

        it('replaces a typed or platoon topic only on click', async () => {
            const wrapper = factory({ lastTopic: LAST, training: { ...TRAINING, subject: 'Radio', platoon: '1st Platoon' } });

            expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('Radio');
            await wrapper.get('[data-testid="create-topic"]').setValue('Convoy');
            expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('Convoy');

            await wrapper.get('[data-testid="create-last-topic"] button').trigger('click');
            expect(wrapper.get('[data-testid="create-topic"]').element.value).toBe('Land navigation');
        });

        it('names an older week by its date', () => {
            const wrapper = factory({ lastTopic: { ...LAST, week: '2026-10-24' } });

            expect(wrapper.get('[data-testid="create-last-topic"]').text()).toBe('Week of 24OCT26: Land navigation. Use it again');
        });

        it('offers nothing with no earlier topic, a topic the platoon enforces, or one the field already holds', () => {
            expect(factory().find('[data-testid="create-last-topic"]').exists()).toBe(false);
            expect(factory({ lastTopic: LAST, training: { subject: 'Radio', enforced: true, platoon: '1st Platoon', canEdit: false } }).find('[data-testid="create-last-topic"]').exists()).toBe(false);
            expect(factory({ lastTopic: LAST, training: { ...TRAINING, subject: 'Land navigation', platoon: '1st Platoon' } }).find('[data-testid="create-last-topic"]').exists()).toBe(false);
        });

        it('cannot be picked on a read-only screen', () => {
            expect(factory({ lastTopic: LAST, editable: false }).get('[data-testid="create-last-topic"] button').attributes('disabled')).toBeDefined();
        });
    });

    it('creates nothing on a read-only screen', () => {
        expect(factory({ editable: false }).get('[data-testid="create-rollcall"]').attributes('disabled')).toBeDefined();
    });
});
