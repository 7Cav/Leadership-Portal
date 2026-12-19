<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhArrowRight, PhCaretLeft, PhCaretRight, PhChatText, PhCheck, PhPaperPlaneTilt, PhUsersThree } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import EmptyState from '@/components/EmptyState.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import PlatoonFtxes from '@/components/reports/PlatoonFtxes.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { usePageTrail } from '@/composables/usePageTrail';
import { weekLabel } from '@/lib/forumDate';
import { onHttpException } from '@/lib/httpError';
import { unitLabel } from '@/lib/report';
import { lockedNote, planHistory, planNextStep, planStatus, subjectsOf } from '@/lib/trainingPlan';

// Monthly training plans (#380). On a platoon: one training subject per Cav week of the month, written by the
// platoon's chain of command and approved or sent back by the company's. Once approved, each week's subject fills in
// every section's report (TrainingPlanController). Above a platoon: the month's plans of every platoon beneath.
// Story 10.25 brings it onto the Field manual: PageHeader with the month arrows on the meta line, the weeks as a table
// (one row per Cav week), the plan's state as a StatusLabel, a sent-back comment as a Notice.
const props = defineProps({
    unit: { type: Object, required: true },
    // `{ value: 'YYYY-MM', label, previous, next }`; previous and next are null outside the plan window.
    month: { type: Object, required: true },
    // A platoon's page: `[{ start, subject, locked: null|'sent'|'floor', reportUrl }]`.
    weeks: { type: Array, default: null },
    plan: { type: Object, default: null },
    canEdit: { type: Boolean, default: false },
    canReview: { type: Boolean, default: false },
    company: { type: Object, default: null },
    // Above a platoon: `[{ id, name, callsign, type, status, weeksPlanned }]`.
    platoons: { type: Array, default: null },
    // A platoon's FTXs this month (13DEC26, `PlatoonFtxController::props()`).
    ftxes: { type: Array, default: () => [] },
    ftxWeeks: { type: Object, default: () => ({}) },
    ftxGame: { type: String, default: null },
    canScheduleFtx: { type: Boolean, default: false },
});

const page = usePage();
const viewAs = computed(() => page.props.viewAs ?? null);
const label = computed(() => unitLabel(props.unit));
const monthUrl = (month) => `/reports/${props.unit.id}/plans/${month}`;
const planUrl = computed(() => monthUrl(props.month.value));
// The shell's breadcrumb names the unit after Reports (Story 10.25), as the report pages do.
usePageTrail(computed(() => [{ label: label.value }]));

// ---- The writer's form ----
const values = reactive({});
const enforced = ref(false);
const busy = ref(false);
const error = ref(null);

function reset() {
    for (const week of props.weeks ?? []) values[week.start] = week.subject ?? '';
    enforced.value = props.plan?.enforced ?? false;
}
reset();
watch(() => [props.weeks, props.plan], reset);

const saved = computed(() => subjectsOf(props.weeks ?? [], Object.fromEntries((props.weeks ?? []).map((w) => [w.start, w.subject ?? '']))));
const current = computed(() => subjectsOf(props.weeks ?? [], values));
const changed = computed(
    () => JSON.stringify(current.value) !== JSON.stringify(saved.value) || enforced.value !== (props.plan?.enforced ?? false),
);
// A plan sent back goes up again as it stands; anything else only when something changed.
const canSend = computed(() => Object.keys(current.value).length > 0 && (changed.value || props.plan?.status === 'returned'));

const status = computed(() => planStatus(props.plan?.status ?? 'none'));
const history = computed(() => planHistory(props.plan));
const nextStep = computed(() => planNextStep(props.plan, enforced.value));

function options(done, failed) {
    return {
        preserveScroll: true,
        onSuccess: () => toast.success(done),
        onError: (errors) => (error.value = errors.plan ?? errors.comment ?? Object.values(errors)[0]),
        onHttpException: onHttpException(failed, (message) => (error.value = message)),
        onNetworkError: () => {
            error.value = 'Could not reach the portal. Try again.';

            return false;
        },
        onFinish: () => (busy.value = false),
    };
}

function send() {
    busy.value = true;
    error.value = null;
    router.put(planUrl.value, { subjects: { ...values }, enforced: enforced.value }, options('Plan sent for approval', 'The plan was not sent'));
}

// ---- The reviewer's panel ----
const comment = ref('');
const reviewing = computed(() => props.canReview && props.plan?.status === 'pending');

function approve() {
    busy.value = true;
    error.value = null;
    router.post(`${planUrl.value}/approve`, { revision: props.plan.revision }, options('Plan approved', 'The plan was not approved'));
}

function sendBack() {
    busy.value = true;
    error.value = null;
    router.post(`${planUrl.value}/return`, { revision: props.plan.revision, comment: comment.value.trim() }, {
        ...options('Plan sent back', 'The plan was not sent back'),
        onSuccess: () => {
            comment.value = '';
            toast.success('Plan sent back');
        },
    });
}
</script>

<template>
    <Head :title="`${unitLabel(unit)} training plan & FTX, ${month.label} · 7Cav Leadership Portal`" />

    <div data-testid="training-plan-page">
        <PageHeader :title="`${label} training plan & FTX`">
            <template #meta>
                <span class="inline-flex flex-wrap items-center gap-2 align-middle">
                    <StatusLabel v-if="weeks" :tone="status.variant" data-testid="plan-status">{{ status.label }}</StatusLabel>
                    <span class="inline-flex items-center gap-0.5" role="navigation" aria-label="Choose month">
                        <Button v-if="month.previous" variant="ghost" size="icon-sm" as-child>
                            <Link :href="monthUrl(month.previous)" aria-label="Previous month"><PhCaretLeft /></Link>
                        </Button>
                        <Button v-else variant="ghost" size="icon-sm" disabled aria-label="Previous month, too far back"><PhCaretLeft /></Button>
                        <span class="px-1 font-medium text-foreground" data-testid="plan-month">{{ month.label }}</span>
                        <Button v-if="month.next" variant="ghost" size="icon-sm" as-child>
                            <Link :href="monthUrl(month.next)" aria-label="Next month" data-testid="next-month"><PhCaretRight /></Link>
                        </Button>
                        <Button v-else variant="ghost" size="icon-sm" disabled aria-label="Next month, too far ahead"><PhCaretRight /></Button>
                    </span>
                    <span v-if="weeks" data-testid="plan-history">{{ history ?? 'No plan for this month yet.' }}</span>
                </span>
            </template>
            <template v-if="plan?.status === 'returned' && plan.comment" #notice>
                <Notice tone="warning" :icon="PhChatText" title="Sent back">
                    <p class="whitespace-pre-line wrap-anywhere" data-testid="plan-comment">{{ plan.comment }}</p>
                </Notice>
            </template>
        </PageHeader>

        <!-- Above a platoon: where each platoon's plan stands. -->
        <section v-if="platoons" class="overflow-clip rounded-md border border-border bg-card" aria-label="Platoon plans" data-testid="platoon-plans">
            <EmptyState v-if="!platoons.length" :icon="PhUsersThree" title="No platoons" class="border-0 py-10">No platoon under this unit has troopers placed in it, so there are no plans to review.</EmptyState>
            <Table v-else class="text-body">
                <TableHeader>
                    <TableRow>
                        <TableHead>Platoon</TableHead>
                        <TableHead>Plan</TableHead>
                        <TableHead class="text-right">Weeks planned</TableHead>
                        <TableHead class="w-12"><span class="sr-only">Open</span></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="platoon in platoons" :key="platoon.id" :data-testid="`platoon-${platoon.id}`">
                        <TableCell class="font-semibold">{{ unitLabel(platoon) }}</TableCell>
                        <TableCell><StatusLabel :tone="planStatus(platoon.status).variant">{{ planStatus(platoon.status).label }}</StatusLabel></TableCell>
                        <TableCell class="text-right tabular-nums">{{ platoon.weeksPlanned }}</TableCell>
                        <TableCell class="text-right">
                            <Button variant="ghost" size="sm" as-child>
                                <Link :href="`/reports/${platoon.id}/plans/${month.value}`">Open<PhArrowRight aria-hidden="true" /></Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>

        <!-- A platoon: its plan for the month, one row per Cav week. -->
        <div v-else class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <section class="min-w-0" aria-labelledby="weeks-title">
                <h2 id="weeks-title" class="mb-3 text-section leading-6 font-semibold">Training subject for each week</h2>
                <div class="overflow-clip rounded-md border border-border bg-card">
                    <table class="w-full border-collapse text-left text-body">
                        <thead>
                            <tr class="bg-muted text-caption text-muted-foreground">
                                <th scope="col" class="h-10 w-48 border-b border-border px-4 font-semibold whitespace-nowrap">Cav week</th>
                                <th scope="col" class="h-10 border-b border-border px-4 font-semibold whitespace-nowrap">Subject</th>
                                <th scope="col" class="h-10 w-28 border-b border-border px-4"><span class="sr-only">Report</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="week in weeks" :key="week.start" class="border-b border-border align-top last:border-b-0 hover:bg-muted/50" :data-testid="`plan-week-${week.start}`">
                                <td class="px-4 py-3"><Label :for="`week-${week.start}`" class="font-normal tabular-nums">{{ weekLabel(week.start) }}</Label></td>
                                <td class="px-4 py-1.5">
                                    <Input
                                        :id="`week-${week.start}`"
                                        v-model="values[week.start]"
                                        :disabled="!canEdit || !!week.locked || busy"
                                        maxlength="255"
                                        autocomplete="off"
                                        :aria-describedby="week.locked ? `week-${week.start}-note` : undefined"
                                    />
                                    <p v-if="week.locked" :id="`week-${week.start}-note`" class="mt-1 text-caption text-muted-foreground">{{ lockedNote(week.locked) }}</p>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link v-if="week.reportUrl" :href="week.reportUrl" class="font-semibold hover:underline">Open report</Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="canEdit" class="mt-4 space-y-2">
                    <div class="flex items-center gap-2 text-compact">
                        <Checkbox id="plan-enforced" v-model="enforced" :disabled="busy" data-testid="plan-enforced" />
                        <Label for="plan-enforced" class="text-compact font-normal">Lock these subjects, so sections cannot change them</Label>
                    </div>
                    <p class="text-caption text-muted-foreground" data-testid="plan-next-step">{{ nextStep }}</p>
                    <Button variant="primary" :disabled="busy || !canSend" data-testid="plan-send" @click="send"><PhPaperPlaneTilt aria-hidden="true" />Send for approval</Button>
                </div>
                <p v-else-if="viewAs" class="mt-3 text-caption text-muted-foreground" data-testid="plan-read-only">Read-only while viewing as {{ viewAs.label }}</p>
                <p v-else class="mt-3 text-caption text-muted-foreground" data-testid="plan-read-only">
                    Read-only: only the platoon's chain of command writes this plan.
                    <template v-if="plan">{{ plan.enforced ? 'Once approved, its subjects are locked on every section report.' : 'Once approved, each section can change the subject on its report.' }}</template>
                </p>

                <p v-if="error" class="mt-2 text-compact text-destructive" role="alert" data-testid="plan-error">{{ error }}</p>

                <PlatoonFtxes :unit-id="unit.id" :platoon-name="label" :ftxes="ftxes" :weeks="ftxWeeks" :game="ftxGame" :can-edit="canScheduleFtx" />
            </section>

            <section v-if="reviewing" class="space-y-3 rounded-md border border-border bg-card p-4" aria-labelledby="review-title" data-testid="plan-review">
                <div>
                    <h2 id="review-title" class="text-section leading-6 font-semibold">Review for {{ unitLabel(company) || 'the company' }}</h2>
                    <p class="text-compact text-muted-foreground">
                        Approving fills in each week's subject on the platoon's section reports. A week whose report is already sent keeps its subject.
                    </p>
                </div>
                <Button variant="primary" :disabled="busy" data-testid="plan-approve" @click="approve"><PhCheck aria-hidden="true" />Approve</Button>
                <div class="space-y-1.5">
                    <Label for="plan-return-comment" class="text-compact">What should change</Label>
                    <Textarea id="plan-return-comment" v-model="comment" maxlength="1000" rows="3" :disabled="busy" />
                </div>
                <Button variant="secondary" :disabled="busy || !comment.trim()" data-testid="plan-return" @click="sendBack">Send back</Button>
            </section>
        </div>
    </div>
</template>
