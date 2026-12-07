<script setup>
import { computed } from 'vue';
import { PhArrowLeft, PhArrowRight, PhCaretLeft, PhCaretRight, PhCheck, PhCheckCircle, PhLockSimple, PhPencilSimple, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel } from '../foundation/foundation.js';
import Sparkline from '../epic5/Sparkline.vue';
import { counts, groups, health, HELD, locked, picker, PRESENCE, rows, sent, STATUS, STEPS, week } from './data.js';

// Staff report, variant B "Guided": the overview reads as a brief (who has not sent, who missed the rule, where the
// game server disagrees) before the HQs as calm lists. Writing a report is one question at a time with the steps on the
// left and what is still missing beside Next, as in the picked roll call flow. A sent report reads as a short document.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'overview-empty', 'compose', 'compose-presence', 'sent', 'reader', 'locked'].includes(value) },
});

const composing = computed(() => props.screen.startsWith('compose'));
const step = computed(() => (props.screen === 'compose-presence' ? 4 : 3));
const focus = rows.find((row) => row.focus);
const notSent = rows.filter((row) => row.status === 'notSent' && !row.own);
const flagged = rows.filter((row) => row.discrepancy || row.conflict);
const missed = rows.filter((row) => row.rule === false);
const stepSub = (n) => ({ 1: 'Yes', 2: 'Section practice', 3: step.value > 3 ? '2/1/A/1-7' : 'Pick the sections', 4: step.value === 4 ? 'Office hour' : 'Server or office hour', 5: 'Optional' })[n];
const TONE = { good: 'text-success', bad: 'text-destructive', warn: 'text-warning' };
const doc = computed(() =>
    props.screen === 'reader'
        ? { attended: focus.attended, attendedNote: focus.discrepancy, attendedTone: 'warn', presence: focus.presence, presenceNote: `The public server shows ${focus.presenceCheck.text}.`, presenceTone: 'bad', otherEvents: null, notes: focus.notes }
        : props.screen === 'locked'
          ? { attended: locked.attended, attendedNote: locked.attendedCheck.text, attendedTone: 'good', presence: locked.presence, otherEvents: null, notes: null }
          : { attended: sent.attended, attendedNote: sent.attendedCheck.text, attendedTone: 'good', presence: sent.presence, presenceNote: sent.officeHour, otherEvents: sent.otherEvents, notes: sent.notes },
);
</script>

<template>
    <!-- The overview, as a brief -->
    <AppShell v-if="screen === 'overview' || screen === 'overview-empty'" active="reports" :crumbs="['Reports', 'Staff reports']" title="Staff reports">
        <template #description>{{ week.label }} · due {{ week.due }}</template>
        <template #actions>
            <FButton variant="ghost" aria-label="Previous week"><PhCaretLeft class="size-4" aria-hidden="true" /></FButton>
            <FButton variant="ghost" disabled aria-label="Next week, not open yet"><PhCaretRight class="size-4" aria-hidden="true" /></FButton>
        </template>

        <div class="max-w-[820px]">
            <p v-if="screen === 'overview-empty'" class="text-[18px] leading-7">There are no HQ staff under you to read this week. Staff reports appear here for every platoon, company and battalion HQ staff member below Alpha Company.</p>
            <template v-else>
                <p class="text-[18px] leading-7">{{ counts.sent }} of {{ counts.all }} staff have sent their report. It is due {{ week.due }}, in {{ week.dueIn }}.</p>

                <div :class="[panel, 'mt-5 flex items-center gap-4 px-5 py-3']">
                    <span class="min-w-0 flex-1"><span class="font-semibold">Yours is not sent yet.</span> <span class="text-muted-foreground">Alpha Company HQ</span></span>
                    <FButton variant="primary">Write your staff report<PhArrowRight class="size-4" aria-hidden="true" /></FButton>
                </div>

                <h2 class="mt-8 mb-3 text-[16px] font-semibold">Worth a look</h2>
                <ol :class="[panel, 'divide-y divide-border']">
                    <li v-for="row in notSent" :key="row.id" class="flex items-center gap-3 px-5 py-3">
                        <span class="min-w-0 flex-1"><span class="font-medium">{{ row.name }}</span> has not sent this week's report<template v-if="row.owesPrevious">, nor last week's</template>.<span class="block text-[12px] text-muted-foreground">{{ row.billet }}, {{ row.hq }}</span></span>
                        <FBadge tone="warn">{{ row.owesPrevious ? '2 weeks' : 'Not sent' }}</FBadge>
                    </li>
                    <li v-for="row in flagged" :key="`f${row.id}`" class="flex items-center gap-3 px-5 py-3">
                        <PhWarning class="size-4 shrink-0 text-warning" weight="fill" aria-hidden="true" />
                        <span class="min-w-0 flex-1">{{ row.discrepancy ? `${row.name}: ${row.discrepancy.charAt(0).toLowerCase()}${row.discrepancy.slice(1)}` : row.conflict }}<span class="block text-[12px] text-muted-foreground">{{ row.hq }}</span></span>
                        <a href="#" class="text-[13px] underline underline-offset-2">Open</a>
                    </li>
                    <li v-for="row in missed" :key="`m${row.id}`" class="flex items-center gap-3 px-5 py-3">
                        <span class="min-w-0 flex-1"><span class="font-medium">{{ row.name }}</span> attended no section practice this week.<span class="block text-[12px] text-muted-foreground">{{ row.hq }}</span></span>
                        <FBadge tone="bad">Missed</FBadge>
                    </li>
                </ol>

                <template v-for="group in groups" :key="group.id">
                    <h2 class="mt-8 mb-2 text-[16px] font-semibold">{{ group.label }}</h2>
                    <ul class="divide-y divide-border border-y border-border">
                        <li v-for="row in group.rows" :key="row.id">
                            <a href="#" class="flex items-center gap-4 py-2.5 hover:bg-muted/40">
                                <span class="w-[220px] shrink-0"><span class="font-medium">{{ row.name }}</span><span class="block text-[12px] text-muted-foreground">{{ row.billet }}</span></span>
                                <span class="min-w-0 flex-1 truncate text-muted-foreground">{{ row.status === 'sent' ? `${row.attended} · ${row.presence}` : row.own ? 'Yours' : '' }}</span>
                                <FBadge :tone="STATUS[row.status].tone">{{ STATUS[row.status].label }}</FBadge>
                            </a>
                        </li>
                    </ul>
                </template>
            </template>
        </div>
    </AppShell>

    <!-- Writing the report, one question at a time -->
    <AppShell v-else-if="composing" active="reports" :crumbs="['Reports', 'Staff reports', week.forum]" title="Your staff report">
        <template #description>Alpha Company HQ · {{ week.label }} · due {{ week.due }}</template>
        <div class="grid grid-cols-[200px_minmax(0,1fr)] gap-8">
            <nav aria-label="Report steps">
                <ol class="space-y-1">
                    <li v-for="(label, index) in STEPS" :key="label">
                        <a href="#" class="flex gap-3 rounded-md px-2 py-2 hover:bg-muted" :class="index + 1 === step ? 'bg-muted' : ''" :aria-current="index + 1 === step ? 'step' : undefined">
                            <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-[12px] font-semibold" :class="index + 1 < step ? 'bg-success/15 text-success' : index + 1 === step ? 'bg-primary text-primary-foreground' : 'border border-border text-muted-foreground'">
                                <PhCheck v-if="index + 1 < step" class="size-3.5" weight="bold" aria-label="Done:" /><template v-else>{{ index + 1 }}</template>
                            </span>
                            <span><span class="block" :class="index + 1 === step ? 'font-semibold' : index + 1 > step ? 'text-muted-foreground' : ''">{{ label }}</span><span class="block text-[12px] text-muted-foreground">{{ stepSub(index + 1) }}</span></span>
                        </a>
                    </li>
                </ol>
            </nav>

            <div class="max-w-[720px] min-w-0">
                <template v-if="step === 3">
                    <h2 class="text-[18px] font-semibold">Which practices did you attend?</h2>
                    <p class="mt-1 text-muted-foreground">Sections of Alpha Company. A practice can be ticked once its time has passed.</p>
                    <div v-for="group in picker" :key="group.platoon" class="mt-5">
                        <h3 class="mb-1.5 text-[13px] font-semibold text-muted-foreground">{{ group.platoon }}</h3>
                        <ul :class="[panel, 'divide-y divide-border']">
                            <li v-for="section in group.sections" :key="section.id">
                                <label class="flex items-start gap-3 px-4 py-3" :class="HELD[section.held].claimable ? 'cursor-pointer hover:bg-muted/40' : 'text-muted-foreground'">
                                    <input type="checkbox" class="mt-0.5 size-4" :checked="section.picked" :disabled="!HELD[section.held].claimable" />
                                    <span class="min-w-0 flex-1">
                                        <span class="font-medium">{{ section.name }}</span> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ section.label }}</span>
                                        <span class="block text-[12px] text-muted-foreground">{{ section.when }} · {{ HELD[section.held].short }}<template v-if="section.seen"> · <span class="text-success">the server saw you there</span></template></span>
                                        <span v-if="HELD[section.held].warn" class="mt-1 block text-[12px] text-warning">{{ HELD[section.held].warn }}</span>
                                    </span>
                                </label>
                            </li>
                        </ul>
                    </div>
                </template>
                <template v-else>
                    <h2 class="text-[18px] font-semibold">Did you do a public server hour or an office hour?</h2>
                    <p class="mt-1 text-muted-foreground">Presence this week, alongside the practice.</p>
                    <div class="mt-5 grid grid-cols-3 gap-3" role="radiogroup" aria-label="Presence">
                        <label v-for="option in PRESENCE" :key="option.value" class="flex cursor-pointer flex-col gap-0.5 rounded-md border px-4 py-3" :class="option.value === 'office_hour' ? 'border-foreground bg-primary/10' : 'border-input bg-card hover:bg-muted/40'">
                            <input type="radio" name="presence" class="sr-only" :checked="option.value === 'office_hour'" />
                            <span class="font-semibold">{{ option.label }}</span><span class="text-[12px] text-muted-foreground">{{ option.hint }}</span>
                        </label>
                    </div>
                    <div class="mt-5 grid grid-cols-[180px_minmax(0,1fr)] gap-4">
                        <label class="block"><span class="mb-1.5 block font-semibold">Date</span><input :class="input" type="date" value="2026-12-09" /></label>
                        <label class="block"><span class="mb-1.5 block font-semibold">What was it about?</span><input :class="input" placeholder="A few words" /><span class="mt-1 block text-[12px] text-destructive">Say in a few words what the office hour was.</span></label>
                    </div>
                </template>

                <div class="mt-10 flex items-center justify-between gap-4 border-t border-border pt-4">
                    <FButton variant="ghost"><PhArrowLeft class="size-4" aria-hidden="true" />{{ STEPS[step - 2] }}</FButton>
                    <div class="flex items-center gap-3">
                        <span v-if="step === 4" class="text-[12px] text-muted-foreground">Say what the office hour was first</span>
                        <FButton variant="primary" :disabled="step === 4">Next: {{ STEPS[step].toLowerCase() }}<PhArrowRight class="size-4" aria-hidden="true" /></FButton>
                    </div>
                </div>
            </div>
        </div>
    </AppShell>

    <!-- A sent report, read as a document -->
    <AppShell v-else active="reports" :crumbs="['Reports', 'Staff reports', screen === 'locked' ? locked.week : week.forum, screen === 'reader' ? focus.name : 'Yours']" :title="screen === 'reader' ? focus.name : 'Your staff report'">
        <template #description>{{ screen === 'reader' ? `${focus.billet}, 1st Platoon HQ · sent ${focus.sentAt}` : screen === 'locked' ? `${locked.range} · sent ${locked.sentAt}` : `${week.range} · sent ${sent.sentAt}` }}</template>
        <template #actions><FButton v-if="screen === 'sent'"><PhPencilSimple class="size-4" aria-hidden="true" />Edit report</FButton></template>

        <div class="max-w-[760px]">
            <p v-if="screen === 'sent'" class="mb-5 flex items-center gap-2 text-success"><PhCheckCircle class="size-4" weight="fill" aria-hidden="true" />Sent, and copied to the sheet. You can change it until {{ sent.editableUntil }}.</p>
            <p v-else-if="screen === 'locked'" class="mb-5 flex items-center gap-2 text-muted-foreground"><PhLockSimple class="size-4" aria-hidden="true" />Locked since its deadline, {{ locked.lockedAt }}.</p>

            <div :class="[panel, 'px-8 py-6']">
                <h2 class="text-[13px] font-semibold text-muted-foreground">Accountability</h2>
                <p class="mt-1 text-[16px]">{{ doc.attended }}</p>
                <p class="mt-0.5 text-[13px]" :class="TONE[doc.attendedTone]">{{ doc.attendedNote }}</p>

                <h2 class="mt-6 text-[13px] font-semibold text-muted-foreground">Presence</h2>
                <p class="mt-1 text-[16px]">{{ doc.presence }}</p>
                <p v-if="doc.presenceNote" class="mt-0.5 text-[13px]" :class="screen === 'reader' ? 'text-destructive' : 'text-muted-foreground'">{{ doc.presenceNote }}</p>

                <template v-if="doc.otherEvents">
                    <h2 class="mt-6 text-[13px] font-semibold text-muted-foreground">Other events</h2>
                    <p class="mt-1">{{ doc.otherEvents }}</p>
                </template>
                <template v-if="doc.notes">
                    <h2 class="mt-6 text-[13px] font-semibold text-muted-foreground">Notes</h2>
                    <p class="mt-1">{{ doc.notes }}</p>
                </template>
                <p class="mt-6 border-t border-border pt-4 text-[13px]"><span class="text-success">1 SP a week met.</span></p>
            </div>

            <section v-if="screen === 'locked'" class="mt-8" aria-labelledby="b-unlock">
                <h2 id="b-unlock" class="text-[16px] font-semibold">You asked to unlock it</h2>
                <p class="mt-1 text-muted-foreground">To {{ locked.request.to }}, {{ locked.request.toBillet }}, on {{ locked.request.at }}. It opens for one edit once they agree.</p>
                <blockquote class="mt-3 border-l-2 border-border pl-4">{{ locked.request.reason }}</blockquote>
                <p class="mt-3 flex items-center gap-3"><FBadge tone="info">Waiting for a decision</FBadge><a href="#" class="text-[13px] underline underline-offset-2">Withdraw</a></p>
            </section>

            <section v-if="screen === 'reader'" class="mt-8" aria-labelledby="b-hq">
                <h2 id="b-hq" class="mb-2 text-[16px] font-semibold">1st Platoon this week</h2>
                <dl :class="[panel, 'grid grid-cols-5 divide-x divide-border']">
                    <div v-for="tile in health.tiles" :key="tile.key" class="px-3 py-3">
                        <dt class="text-[12px] text-muted-foreground">{{ tile.label }}</dt>
                        <dd class="font-semibold tabular-nums">{{ tile.value }}</dd>
                        <dd class="mt-1 h-6"><Sparkline :points="tile.series" :label="tile.label" :width="104" :height="22" /></dd>
                    </div>
                </dl>
            </section>
        </div>
    </AppShell>
</template>
