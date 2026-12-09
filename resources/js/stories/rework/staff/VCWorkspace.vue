<script setup>
import { computed } from 'vue';
import { PhCaretLeft, PhCaretRight, PhCheck, PhCheckCircle, PhLockSimple, PhPencilSimple, PhUserCheck, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel } from '../foundation/foundation.js';
import Sparkline from '../epic5/Sparkline.vue';
import { counts, groups, health, HELD, locked, ownWeeks, picker, PRESENCE, rows, sent, STATUS, week } from './data.js';

// Staff report, variant C "Workspace": the list stays on the left (every staff member you read, or your own weeks),
// the report you picked on the right, so a leader walks the HQs without going back. Writing a report is a checklist:
// each question folds to its answer once given, the open one below, and Send sits under the last.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'overview-empty', 'compose', 'compose-presence', 'sent', 'reader', 'locked'].includes(value) },
});

const composing = computed(() => props.screen.startsWith('compose'));
const presenceStep = computed(() => props.screen === 'compose-presence');
const focus = rows.find((row) => row.focus);
const TONE = { good: 'text-success', bad: 'text-destructive' };
const DOT = { sent: 'bg-success', notSent: 'bg-warning', notDue: 'bg-muted-foreground/50' };
const mine = computed(() => (props.screen === 'locked' ? { ...locked, officeHour: null, otherEvents: null } : sent));
const questions = computed(() => [
    { n: 1, q: 'Did you attend a section practice in Alpha Company, or an FTX?', a: 'Yes, a section practice', done: true },
    { n: 2, q: 'Which practices?', a: '2/1/A/1-7', done: presenceStep.value, open: !presenceStep.value },
    { n: 3, q: 'Public server hour or office hour?', a: null, done: false, open: presenceStep.value },
    { n: 4, q: 'Other events and notes', a: null, done: false, optional: true },
]);
</script>

<template>
    <!-- Reading: everyone on the left, the picked report on the right -->
    <AppShell v-if="screen === 'overview' || screen === 'overview-empty' || screen === 'reader'" active="reports" :crumbs="['Reports', 'Staff reports']" title="Staff reports">
        <template #description>{{ week.label }} · {{ counts.sent }} of {{ counts.all }} sent · due {{ week.due }}</template>
        <template #actions>
            <FButton variant="ghost" aria-label="Previous week"><PhCaretLeft class="size-4" aria-hidden="true" /></FButton>
            <FButton variant="ghost" disabled aria-label="Next week, not open yet"><PhCaretRight class="size-4" aria-hidden="true" /></FButton>
        </template>

        <div v-if="screen === 'overview-empty'" :class="[panel, 'flex max-w-[640px] flex-col items-center gap-1 px-6 py-12 text-center']">
            <PhUserCheck class="size-6 text-muted-foreground" aria-hidden="true" />
            <p class="font-medium">No HQ staff to read this week</p>
            <p class="text-muted-foreground">Staff reports appear here for every HQ staff member under you.</p>
        </div>
        <div v-else class="grid grid-cols-[300px_minmax(0,1fr)] items-start gap-5">
            <nav :class="[panel, 'overflow-hidden']" aria-label="Staff">
                <div class="flex gap-1 border-b border-border p-2" role="radiogroup" aria-label="Show">
                    <button v-for="tab in [{ label: 'All', n: counts.all, on: true }, { label: 'Not sent', n: counts.notSent }, { label: 'Missed', n: counts.missed }]" :key="tab.label" type="button" role="radio" :aria-checked="!!tab.on" class="flex h-7 items-center gap-1 rounded px-2 text-[13px]" :class="tab.on ? 'bg-muted font-semibold' : 'text-muted-foreground hover:bg-muted'">{{ tab.label }} <span class="text-[12px] tabular-nums text-muted-foreground">{{ tab.n }}</span></button>
                </div>
                <div v-for="group in groups" :key="group.id">
                    <p class="border-b border-border bg-muted/40 px-4 py-1 text-[12px] font-semibold">{{ group.label }}</p>
                    <ul class="divide-y divide-border border-b border-border">
                        <li v-for="row in group.rows" :key="row.id">
                            <a href="#" class="relative flex items-center gap-3 px-4 py-2 hover:bg-muted/50" :class="screen === 'reader' && row.focus ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''" :aria-current="screen === 'reader' && row.focus ? 'page' : undefined">
                                <span class="size-2 shrink-0 rounded-full" :class="DOT[row.status]" :aria-label="STATUS[row.status].label" />
                                <span class="min-w-0 flex-1"><span class="block truncate" :class="screen === 'reader' && row.focus ? 'font-semibold' : ''">{{ row.name }}{{ row.own ? ' (you)' : '' }}</span><span class="block truncate text-[12px] text-muted-foreground">{{ row.billet }}</span></span>
                                <PhWarning v-if="row.discrepancy || row.conflict" class="size-4 text-warning" weight="fill" aria-label="The report and the server or section disagree" />
                                <FBadge v-if="row.rule === false" tone="bad">Missed</FBadge>
                                <FBadge v-else-if="row.owesPrevious" tone="warn">2 weeks</FBadge>
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Nobody picked: the HQ's week -->
            <section v-if="screen === 'overview'" class="space-y-4" aria-labelledby="c-hq">
                <div :class="[panel, 'flex items-center gap-4 px-5 py-3']">
                    <span class="min-w-0 flex-1"><span class="font-semibold">Your staff report is not sent.</span> <span class="text-muted-foreground">Alpha Company HQ, due {{ week.due }}</span></span>
                    <FButton variant="primary">Write it</FButton>
                </div>
                <div :class="panel">
                    <h2 id="c-hq" class="border-b border-border px-5 py-3 font-semibold">{{ health.unit }} this week</h2>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-4 px-5 py-4">
                        <div v-for="tile in health.tiles" :key="tile.key" class="flex items-center justify-between gap-3">
                            <div><dt class="text-[12px] text-muted-foreground">{{ tile.label }}</dt><dd class="text-[18px] font-semibold tabular-nums">{{ tile.value }}</dd></div>
                            <Sparkline :points="tile.series" :label="tile.label" :width="140" :height="26" />
                        </div>
                    </dl>
                </div>
                <p class="text-[13px] text-muted-foreground">Pick a staff member on the left to read their report.</p>
            </section>

            <!-- A staff member's report -->
            <article v-else :class="panel" aria-labelledby="c-who">
                <header class="flex items-start justify-between gap-4 border-b border-border px-5 py-4">
                    <div>
                        <h2 id="c-who" class="text-[18px] font-semibold">{{ focus.name }}</h2>
                        <p class="text-muted-foreground">{{ focus.billet }}, 1st Platoon HQ · sent {{ focus.sentAt }}</p>
                    </div>
                    <FBadge tone="good">Sent</FBadge>
                </header>
                <dl class="divide-y divide-border">
                    <div class="px-5 py-3"><dt class="text-[12px] text-muted-foreground">Accountability</dt><dd class="mt-0.5">{{ focus.attended }}</dd><dd class="mt-1 flex items-start gap-1.5 text-[13px] text-warning"><PhWarning class="mt-0.5 size-3.5 shrink-0" weight="fill" aria-hidden="true" />{{ focus.discrepancy }}</dd></div>
                    <div class="px-5 py-3"><dt class="text-[12px] text-muted-foreground">Presence</dt><dd class="mt-0.5">{{ focus.presence }} <span class="ml-1 text-[13px] text-destructive">· {{ focus.presenceCheck.text }}</span></dd></div>
                    <div class="px-5 py-3"><dt class="text-[12px] text-muted-foreground">Notes</dt><dd class="mt-0.5">{{ focus.notes }}</dd></div>
                    <div class="flex items-center justify-between px-5 py-3"><span class="text-success">1 SP a week met</span><span class="text-[12px] text-muted-foreground">Sent to the sheet</span></div>
                </dl>
                <footer class="flex justify-between border-t border-border px-5 py-3"><FButton size="sm" variant="ghost"><PhCaretLeft class="size-4" aria-hidden="true" />1LT S. Varga</FButton><FButton size="sm" variant="ghost">SSG R. Dunn<PhCaretRight class="size-4" aria-hidden="true" /></FButton></footer>
            </article>
        </div>
    </AppShell>

    <!-- Writing: a checklist that folds as it is answered -->
    <AppShell v-else-if="composing" active="reports" :crumbs="['Reports', 'Staff reports', week.forum]" title="Your staff report">
        <template #description>Alpha Company HQ · {{ week.label }} · due {{ week.due }}</template>
        <ol class="max-w-[760px] space-y-2">
            <li v-for="item in questions" :key="item.n" :class="[panel, item.open ? 'border-foreground/40' : '']">
                <div class="flex items-center gap-3 px-5 py-3">
                    <span class="grid size-6 shrink-0 place-items-center rounded-full text-[12px] font-semibold" :class="item.done ? 'bg-success/15 text-success' : item.open ? 'bg-primary text-primary-foreground' : 'border border-border text-muted-foreground'"><PhCheck v-if="item.done" class="size-3.5" weight="bold" aria-label="Answered:" /><template v-else>{{ item.n }}</template></span>
                    <span class="min-w-0 flex-1"><span :class="item.open ? 'font-semibold' : item.done ? '' : 'text-muted-foreground'">{{ item.q }}</span><span v-if="item.optional" class="ml-1 text-[12px] text-muted-foreground">optional</span></span>
                    <span v-if="item.done" class="text-muted-foreground">{{ item.a }}</span>
                    <button v-if="item.done" type="button" class="grid size-7 place-items-center rounded hover:bg-muted" :aria-label="`Change: ${item.q}`"><PhPencilSimple class="size-3.5" aria-hidden="true" /></button>
                </div>

                <div v-if="item.open && item.n === 2" class="border-t border-border px-5 py-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div v-for="group in picker" :key="group.platoon">
                            <p class="mb-1.5 text-[12px] font-semibold text-muted-foreground">{{ group.platoon }}</p>
                            <ul class="space-y-1.5">
                                <li v-for="section in group.sections" :key="section.id">
                                    <label class="flex items-center gap-2.5 rounded-md border px-3 py-2" :class="[section.picked ? 'border-foreground bg-primary/10' : 'border-input', HELD[section.held].claimable ? 'cursor-pointer' : 'border-dashed text-muted-foreground']" :title="HELD[section.held].warn">
                                        <input type="checkbox" class="size-4" :checked="section.picked" :disabled="!HELD[section.held].claimable" />
                                        <span class="min-w-0 flex-1"><span class="font-mono text-[13px]">{{ section.label }}</span><span class="block text-[12px]" :class="section.held === 'not_held' ? 'text-warning' : 'text-muted-foreground'">{{ HELD[section.held].short }}{{ section.seen ? ' · server saw you' : '' }}</span></span>
                                    </label>
                                </li>
                            </ul>
                        </div>
                    </div>
                    <div class="mt-4 flex justify-end"><FButton variant="primary" size="sm">Done</FButton></div>
                </div>

                <div v-if="item.open && item.n === 3" class="border-t border-border px-5 py-4">
                    <div class="flex gap-2" role="radiogroup" aria-label="Presence">
                        <label v-for="option in PRESENCE" :key="option.value" class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2" :class="option.value === 'office_hour' ? 'border-foreground bg-primary/10' : 'border-input'"><input type="radio" name="presence" class="size-4" :checked="option.value === 'office_hour'" />{{ option.label }}</label>
                    </div>
                    <div class="mt-4 grid grid-cols-[160px_minmax(0,1fr)] gap-3">
                        <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Date</span><input :class="input" type="date" value="2026-12-09" /></label>
                        <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">What was it about?</span><input :class="input" placeholder="A few words" /></label>
                    </div>
                    <div class="mt-4 flex justify-end"><FButton variant="primary" size="sm" disabled>Done</FButton></div>
                </div>
            </li>
        </ol>
        <div class="mt-5 flex max-w-[760px] items-center justify-end gap-3">
            <span class="text-[12px] text-muted-foreground">{{ presenceStep ? 'Say what the office hour was first' : 'Answer the presence question first' }}</span>
            <FButton variant="primary" disabled>Send report</FButton>
        </div>
    </AppShell>

    <!-- Your own reports: your weeks on the left -->
    <AppShell v-else active="reports" :crumbs="['Reports', 'Staff reports', 'Yours']" title="Your staff reports">
        <template #description>Alpha Company HQ</template>
        <div class="grid grid-cols-[260px_minmax(0,1fr)] items-start gap-5">
            <nav :class="[panel, 'overflow-hidden']" aria-label="Your weeks">
                <ul class="divide-y divide-border">
                    <li v-for="item in ownWeeks" :key="item.week">
                        <a href="#" class="relative flex items-center gap-3 px-4 py-2.5 hover:bg-muted/50" :class="(screen === 'locked' ? item.week === '28Nov26' : item.week === '05Dec26') ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''">
                            <span class="min-w-0 flex-1"><span class="block font-mono text-[13px]">{{ item.week }}</span><span class="block text-[12px] text-muted-foreground">{{ item.note }}</span></span>
                            <PhLockSimple v-if="item.locked" class="size-4 text-muted-foreground" aria-label="Locked" />
                            <PhCheckCircle v-else class="size-4 text-success" weight="fill" aria-label="Sent" />
                        </a>
                    </li>
                </ul>
            </nav>

            <article :class="panel" aria-labelledby="c-own">
                <header class="flex items-start justify-between gap-4 border-b border-border px-5 py-4">
                    <div>
                        <h2 id="c-own" class="text-[18px] font-semibold">{{ screen === 'locked' ? `Week of ${locked.week}` : week.label }}</h2>
                        <p class="text-muted-foreground">Sent {{ mine.sentAt }}{{ screen === 'locked' ? ` · locked ${locked.lockedAt}` : ` · editable until ${sent.editableUntil}` }}</p>
                    </div>
                    <FButton v-if="screen === 'sent'" size="sm"><PhPencilSimple class="size-4" aria-hidden="true" />Edit</FButton>
                </header>
                <dl class="divide-y divide-border">
                    <div class="px-5 py-3"><dt class="text-[12px] text-muted-foreground">Accountability</dt><dd class="mt-0.5">{{ mine.attended }} <span class="ml-1 text-[13px]" :class="TONE[mine.attendedCheck.tone]">· {{ mine.attendedCheck.text }}</span></dd></div>
                    <div class="px-5 py-3"><dt class="text-[12px] text-muted-foreground">Presence</dt><dd class="mt-0.5">{{ mine.presence }}<span v-if="mine.officeHour" class="block text-[13px] text-muted-foreground">{{ mine.officeHour }}</span></dd></div>
                    <div v-if="mine.otherEvents" class="px-5 py-3"><dt class="text-[12px] text-muted-foreground">Other events</dt><dd class="mt-0.5">{{ mine.otherEvents }}</dd></div>
                    <div v-if="mine.notes" class="px-5 py-3"><dt class="text-[12px] text-muted-foreground">Notes</dt><dd class="mt-0.5">{{ mine.notes }}</dd></div>
                    <div class="flex items-center justify-between px-5 py-3"><span class="text-success">1 SP a week met</span><span class="text-[12px] text-muted-foreground">Sent to the sheet</span></div>
                </dl>
                <footer v-if="screen === 'locked'" class="border-t border-border bg-muted/40 px-5 py-4">
                    <p class="font-semibold">Unlock asked of {{ locked.request.to }} · {{ locked.request.at }}</p>
                    <p class="mt-1 text-muted-foreground">"{{ locked.request.reason }}"</p>
                    <p class="mt-2 flex items-center gap-3"><FBadge tone="info">Waiting for a decision</FBadge><a href="#" class="text-[13px] underline underline-offset-2">Withdraw</a></p>
                </footer>
            </article>
        </div>
    </AppShell>
</template>
