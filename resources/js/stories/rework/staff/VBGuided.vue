<script setup>
import { computed } from 'vue';
import { PhArrowLeft, PhArrowRight, PhCheck, PhCheckCircle, PhLockSimple, PhPencilSimple } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel } from '../foundation/foundation.js';
import Sparkline from '../epic5/Sparkline.vue';
import { health, HELD, locked, picker, PRESENCE, rows, sent, STEPS, week } from './data.js';

// Staff report, the picked report from variant B "Guided" (the overview is variant A's). Writing a report is one
// question at a time with the steps on the left and what is still missing beside Next, as in the picked roll call
// flow. A sent report reads as a short document.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['compose', 'compose-presence', 'sent', 'reader', 'locked'].includes(value) },
});

const composing = computed(() => props.screen.startsWith('compose'));
const step = computed(() => (props.screen === 'compose-presence' ? 4 : 3));
const focus = rows.find((row) => row.focus);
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
    <!-- Writing the report, one question at a time -->
    <AppShell v-if="composing" active="reports" :crumbs="['Reports', 'Staff reports', week.forum]" title="Your staff report">
        <template #description>Alpha Company HQ · {{ week.label }} · due {{ week.due }}</template>
        <div class="grid grid-cols-[200px_minmax(0,1fr)] gap-8">
            <nav aria-label="Report steps">
                <ol class="space-y-1">
                    <li v-for="(label, index) in STEPS" :key="label">
                        <a href="#" class="flex gap-3 rounded-md px-2 py-2 hover:bg-muted" :class="index + 1 === step ? 'bg-muted' : ''" :aria-current="index + 1 === step ? 'step' : undefined">
                            <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-caption font-semibold" :class="index + 1 < step ? 'bg-success/15 text-success' : index + 1 === step ? 'bg-primary text-primary-foreground' : 'border border-border text-muted-foreground'">
                                <PhCheck v-if="index + 1 < step" class="size-3.5" weight="bold" aria-label="Done:" /><template v-else>{{ index + 1 }}</template>
                            </span>
                            <span><span class="block" :class="index + 1 === step ? 'font-semibold' : index + 1 > step ? 'text-muted-foreground' : ''">{{ label }}</span><span class="block text-caption text-muted-foreground">{{ stepSub(index + 1) }}</span></span>
                        </a>
                    </li>
                </ol>
            </nav>

            <div class="max-w-[720px] min-w-0">
                <template v-if="step === 3">
                    <h2 class="text-heading font-semibold">Which practices did you attend?</h2>
                    <p class="mt-1 text-muted-foreground">Sections of Alpha Company. A practice can be ticked once its time has passed.</p>
                    <div v-for="group in picker" :key="group.platoon" class="mt-5">
                        <h3 class="mb-1.5 text-compact font-semibold text-muted-foreground">{{ group.platoon }}</h3>
                        <ul :class="[panel, 'divide-y divide-border']">
                            <li v-for="section in group.sections" :key="section.id">
                                <label class="flex items-start gap-3 px-4 py-3" :class="HELD[section.held].claimable ? 'cursor-pointer hover:bg-muted/40' : 'text-muted-foreground'">
                                    <input type="checkbox" class="mt-0.5 size-4" :checked="section.picked" :disabled="!HELD[section.held].claimable" />
                                    <span class="min-w-0 flex-1">
                                        <span class="font-medium">{{ section.name }}</span> <span class="ml-1 font-mono text-caption text-muted-foreground">{{ section.label }}</span>
                                        <span class="block text-caption text-muted-foreground">{{ section.when }} · {{ HELD[section.held].short }}<template v-if="section.seen"> · <span class="text-success">the server saw you there</span></template></span>
                                        <span v-if="HELD[section.held].warn" class="mt-1 block text-caption text-warning">{{ HELD[section.held].warn }}</span>
                                    </span>
                                </label>
                            </li>
                        </ul>
                    </div>
                </template>
                <template v-else>
                    <h2 class="text-heading font-semibold">Did you do a public server hour or an office hour?</h2>
                    <p class="mt-1 text-muted-foreground">Presence this week, alongside the practice.</p>
                    <div class="mt-5 grid grid-cols-3 gap-3" role="radiogroup" aria-label="Presence">
                        <label v-for="option in PRESENCE" :key="option.value" class="flex cursor-pointer flex-col gap-0.5 rounded-md border px-4 py-3" :class="option.value === 'office_hour' ? 'border-foreground bg-primary/10' : 'border-input bg-card hover:bg-muted/40'">
                            <input type="radio" name="presence" class="sr-only" :checked="option.value === 'office_hour'" />
                            <span class="font-semibold">{{ option.label }}</span><span class="text-caption text-muted-foreground">{{ option.hint }}</span>
                        </label>
                    </div>
                    <div class="mt-5 grid grid-cols-[180px_minmax(0,1fr)] gap-4">
                        <label class="block"><span class="mb-1.5 block font-semibold">Date</span><input :class="input" type="date" value="2026-12-09" /></label>
                        <label class="block"><span class="mb-1.5 block font-semibold">What was it about?</span><input :class="input" placeholder="A few words" /><span class="mt-1 block text-caption text-destructive">Say in a few words what the office hour was.</span></label>
                    </div>
                </template>

                <div class="mt-10 flex items-center justify-between gap-4 border-t border-border pt-4">
                    <FButton variant="ghost"><PhArrowLeft class="size-4" aria-hidden="true" />{{ STEPS[step - 2] }}</FButton>
                    <div class="flex items-center gap-3">
                        <span v-if="step === 4" class="text-caption text-muted-foreground">Say what the office hour was first</span>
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
                <h2 class="text-compact font-semibold text-muted-foreground">Accountability</h2>
                <p class="mt-1 text-section">{{ doc.attended }}</p>
                <p class="mt-0.5 text-compact" :class="TONE[doc.attendedTone]">{{ doc.attendedNote }}</p>

                <h2 class="mt-6 text-compact font-semibold text-muted-foreground">Presence</h2>
                <p class="mt-1 text-section">{{ doc.presence }}</p>
                <p v-if="doc.presenceNote" class="mt-0.5 text-compact" :class="screen === 'reader' ? 'text-destructive' : 'text-muted-foreground'">{{ doc.presenceNote }}</p>

                <template v-if="doc.otherEvents">
                    <h2 class="mt-6 text-compact font-semibold text-muted-foreground">Other events</h2>
                    <p class="mt-1">{{ doc.otherEvents }}</p>
                </template>
                <template v-if="doc.notes">
                    <h2 class="mt-6 text-compact font-semibold text-muted-foreground">Notes</h2>
                    <p class="mt-1">{{ doc.notes }}</p>
                </template>
                <p class="mt-6 border-t border-border pt-4 text-compact"><span class="text-success">1 SP a week met.</span></p>
            </div>

            <section v-if="screen === 'locked'" class="mt-8" aria-labelledby="b-unlock">
                <h2 id="b-unlock" class="text-section font-semibold">You asked to unlock it</h2>
                <p class="mt-1 text-muted-foreground">To {{ locked.request.to }}, {{ locked.request.toBillet }}, on {{ locked.request.at }}. It opens for one edit once they agree.</p>
                <blockquote class="mt-3 border-l-2 border-border pl-4">{{ locked.request.reason }}</blockquote>
                <p class="mt-3 flex items-center gap-3"><FBadge tone="info">Waiting for a decision</FBadge><a href="#" class="text-compact underline underline-offset-2">Withdraw</a></p>
            </section>

            <section v-if="screen === 'reader'" class="mt-8" aria-labelledby="b-hq">
                <h2 id="b-hq" class="mb-2 text-section font-semibold">1st Platoon this week</h2>
                <dl :class="[panel, 'grid grid-cols-5 divide-x divide-border']">
                    <div v-for="tile in health.tiles" :key="tile.key" class="px-3 py-3">
                        <dt class="text-caption text-muted-foreground">{{ tile.label }}</dt>
                        <dd class="font-semibold tabular-nums">{{ tile.value }}</dd>
                        <dd class="mt-1 h-6"><Sparkline :points="tile.series" :label="tile.label" :width="104" :height="22" /></dd>
                    </div>
                </dl>
            </section>
        </div>
    </AppShell>
</template>
