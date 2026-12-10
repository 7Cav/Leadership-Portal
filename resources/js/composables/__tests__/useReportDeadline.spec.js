import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import { useReportDeadline } from '../useReportDeadline';

enableAutoUnmount(afterEach);

const DUE = '2026-10-10T23:59:00+00:00';
const UNTIL = '2026-10-31T00:00:00+00:00';

// A host that holds the composable the way a page does.
function host(options = {}) {
    let deadline;
    const wrapper = mount(
        defineComponent({
            setup() {
                deadline = useReportDeadline(DUE, { overdueUntil: UNTIL, ...options });

                return () => h('div');
            },
        }),
    );

    return { wrapper, deadline: () => deadline.value };
}

describe('useReportDeadline', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('appears 24 hours out as a warning, counts down, and turns critical at the deadline', async () => {
        vi.setSystemTime(new Date('2026-10-09T20:00:00Z'));
        const { deadline } = host();
        expect(deadline()).toBeNull();

        await vi.advanceTimersByTimeAsync(4 * 3_600_000);
        expect(deadline()).toMatchObject({ tone: 'warning', state: 'due', text: 'Report due in 23 h', dueLabel: '10OCT26 23 59Z' });

        await vi.advanceTimersByTimeAsync(23 * 3_600_000 + 30 * 60_000);
        expect(deadline().text).toBe('Report due in 29 min');

        await vi.advanceTimersByTimeAsync(3 * 3_600_000);
        expect(deadline()).toMatchObject({ tone: 'critical', state: 'overdue', text: 'Report overdue by 2 h' });
    });

    it('drops the overdue line when the week leaves the 4-week window', async () => {
        vi.setSystemTime(new Date('2026-10-30T23:59:00Z'));
        const { deadline } = host();
        expect(deadline().text).toBe('Report overdue by 20 d');

        await vi.advanceTimersByTimeAsync(60_000);
        expect(deadline()).toBeNull();
    });

    it('says nothing for a sent report, before and after the deadline, and follows a ref', async () => {
        vi.setSystemTime(new Date('2026-10-10T18:00:00Z'));
        const sent = ref(true);
        const { deadline } = host({ sent });
        expect(deadline()).toBeNull();

        sent.value = false;
        expect(deadline().text).toBe('Report due in 5 h');

        vi.setSystemTime(new Date('2026-10-12T18:00:00Z'));
        sent.value = true;
        expect(deadline()).toBeNull();
    });

    it('stops its clock with the component', () => {
        vi.setSystemTime(new Date('2026-10-10T18:00:00Z'));
        const { wrapper } = host();
        expect(vi.getTimerCount()).toBe(1);

        wrapper.unmount();
        expect(vi.getTimerCount()).toBe(0);
    });
});
