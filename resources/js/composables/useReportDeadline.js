import { computed, getCurrentScope, onScopeDispose, ref, toValue } from 'vue';
import { PhClockCountdown, PhWarningOctagon } from '@phosphor-icons/vue';
import { forumDateTime } from '@/lib/forumDate';
import { reportDeadline } from '@/lib/reportDeadline';

// The report-deadline Notice on the rollcall and report screens (Story 10.3, was ReportDeadlineBanner): once the week's
// report is due within 24 hours, or overdue for a recent week (until `overdueUntil`), and not sent. Null otherwise.
// `{ tone, icon, state, text, dueLabel }`: due is a `warning` with a countdown clock, overdue is `critical`.
//
// Its own thirty-second clock (plenty for an hours display; it also moves the line from "due" to "overdue"), started only
// inside a component or effect scope and stopped with it; outside one the value is worked out once and never ticks.
export function useReportDeadline(due, { sent = false, overdueUntil = null } = {}) {
    const now = ref(Date.now());
    if (getCurrentScope()) {
        const clock = setInterval(() => (now.value = Date.now()), 30_000);
        onScopeDispose(() => clearInterval(clock));
    }

    return computed(() => {
        const deadline = reportDeadline(toValue(due), now.value, toValue(sent), toValue(overdueUntil));
        if (!deadline) return null;

        return {
            tone: deadline.overdue ? 'critical' : 'warning',
            icon: deadline.overdue ? PhWarningOctagon : PhClockCountdown,
            state: deadline.overdue ? 'overdue' : 'due',
            text: deadline.text,
            dueLabel: `${forumDateTime(toValue(due))}Z`,
        };
    });
}
