<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCaretLeft, PhCaretRight, PhCheck, PhLockSimple, PhPencilSimple, PhUserCheck, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { input, panel, table } from '../foundation/foundation.js';
import Sparkline from '../epic5/Sparkline.vue';
import { counts, groups, health, HELD, locked, owed, picker, PRESENCE, rows, sent, STATUS, TYPES, week } from './data.js';

// Staff report, variant A "Console": the overview is one table per HQ with the same columns down the page, the HQ's
// unit health as a strip of figures with their 8-week lines, and filter tabs for who has not sent or missed the rule.
// Writing a report is one form, the questions as numbered sections, with the report as it will read on the right and
// one Send. A sent report is a record page: each answer with what the game server saw beside it.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'overview-empty', 'compose', 'compose-presence', 'sent', 'reader', 'locked'].includes(value) },
});

const composing = computed(() => props.screen.startsWith('compose'));
const presenceStep = computed(() => props.screen === 'compose-presence');
const focus = rows.find((row) => row.focus);
const TONE = { good: 'text-success', bad: 'text-destructive' };
const record = computed(() => (props.screen === 'locked' ? { ...locked, officeHour: null, otherEvents: null, sheet: 'Sent to the sheet' } : sent));
</script>

<template>
    <!-- The overview: every HQ staff member the viewer reads, for one Cav week -->
    <AppShell v-if="screen === 'overview' || screen === 'overview-empty'" active="reports" :crumbs="['Reports', 'Staff reports']"  title="Staff reports">
        <template #description>{{ week.label }} · {{ week.range }} · due {{ week.due }}, in {{ week.dueIn }}</template>
        <template #actions>
            <FButton variant="ghost" aria-label="Previous week"><PhCaretLeft class="size-4" aria-hidden="true" /></FButton>
            <FButton variant="ghost" disabled aria-label="Next week, not open yet"><PhCaretRight class="size-4" aria-hidden="true" /></FButton>
        </template>

        <template v-if="screen === 'overview-empty'">
            <div :class="[panel, 'flex flex-col items-center gap-1 px-6 py-12 text-center']">
                <PhUserCheck class="size-6 text-muted-foreground" aria-hidden="true" />
                <p class="font-medium">No HQ staff to read this week</p>
                <p class="text-muted-foreground">Staff reports appear here for every platoon, company and battalion HQ staff member under you.</p>
            </div>
        </template>
        <template v-else>
            <div :class="[panel, 'mb-4 flex items-center gap-4 px-4 py-3']">
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">Your staff report, Alpha Company HQ</p>
                    <p class="text-[12px] text-muted-foreground">Not sent yet · due {{ week.due }}</p>
                </div>
                <FButton variant="primary">Send your staff report</FButton>
            </div>

            <FNotice tone="warning" :title="`${owed.count} staff member has not sent the report for ${owed.week}`" class="mb-4">1LT K. Ito, marked below. <a href="#" class="underline underline-offset-2">Open {{ owed.week }}</a></FNotice>

            <section :class="[panel, 'mb-5']" aria-labelledby="a-health">
                <header class="flex items-center justify-between border-b border-border px-4 py-2.5">
                    <h2 id="a-health" class="text-[14px] font-semibold">{{ health.unit }} this week</h2>
                    <FButton size="sm" variant="ghost">{{ health.unit }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
                </header>
                <dl class="grid grid-cols-5 divide-x divide-border">
                    <div v-for="tile in health.tiles" :key="tile.key" class="px-4 py-3">
                        <dt class="text-[12px] text-muted-foreground">{{ tile.label }}</dt>
                        <dd class="mt-0.5 text-[18px] font-semibold tabular-nums">{{ tile.value }}</dd>
                        <dd class="mt-1 h-6"><Sparkline :points="tile.series" :label="tile.label" :width="120" :height="22" /></dd>
                    </div>
                </dl>
            </section>

            <div class="mb-3 flex items-center gap-1 border-b border-border" role="tablist">
                <button v-for="tab in [{ label: 'All', n: counts.all, on: true }, { label: 'Not sent', n: counts.notSent }, { label: 'Missed the rule', n: counts.missed }]" :key="tab.label" type="button" role="tab" :aria-selected="!!tab.on" class="-mb-px flex h-9 items-center gap-1.5 border-b-2 px-3" :class="tab.on ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                    {{ tab.label }} <span class="text-[12px] text-muted-foreground tabular-nums">{{ tab.n }}</span>
                </button>
            </div>

            <div class="space-y-4">
                <div v-for="group in groups" :key="group.id" :class="table.wrap">
                    <table :class="[table.table, 'table-fixed']">
                        <caption class="border-b border-border px-4 py-2 text-left font-semibold">{{ group.label }}</caption>
                        <colgroup><col class="w-[26%]" /><col class="w-[150px]" /><col /><col class="w-[120px]" /></colgroup>
                        <thead><tr :class="table.headRow"><th :class="table.th">Name</th><th :class="table.th">Status</th><th :class="table.th">Reported</th><th :class="table.th">1 SP a week</th></tr></thead>
                        <tbody>
                            <tr v-for="row in group.rows" :key="row.id" :class="[table.row, 'h-auto']">
                                <td :class="[table.td, 'py-2.5']"><a href="#" class="font-medium hover:underline">{{ row.name }}</a><span class="block text-[12px] text-muted-foreground">{{ row.billet }}</span></td>
                                <td :class="[table.td, 'py-2.5']">
                                    <span class="flex flex-col items-start gap-1"><FBadge :tone="STATUS[row.status].tone">{{ STATUS[row.status].label }}</FBadge><FBadge v-if="row.owesPrevious" tone="warn">Last week not sent</FBadge></span>
                                </td>
                                <td :class="[table.td, 'py-2.5']">
                                    <template v-if="row.status === 'sent'">
                                        <span class="flex items-center gap-1.5">{{ row.attended }}<PhWarning v-if="row.discrepancy || row.conflict" class="size-4 text-warning" weight="fill" :aria-label="row.discrepancy ?? row.conflict" /></span>
                                        <span class="block text-[12px] text-muted-foreground">Presence: {{ row.presence }}<template v-if="row.presenceCheck"> · <span :class="TONE[row.presenceCheck.tone]">{{ row.presenceCheck.text }}</span></template></span>
                                        <span v-if="row.notes" class="block truncate text-[12px] text-muted-foreground">Notes: {{ row.notes }}</span>
                                    </template>
                                    <span v-else class="text-muted-foreground">{{ row.own ? 'Yours, not sent yet' : '–' }}</span>
                                </td>
                                <td :class="[table.td, 'py-2.5']"><FBadge v-if="row.rule === true" tone="good">Met</FBadge><FBadge v-else-if="row.rule === false" tone="bad">Missed</FBadge></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </AppShell>

    <!-- Writing the report: one form, the report as it will read beside it -->
    <AppShell v-else-if="composing" active="reports" :crumbs="['Reports', 'Staff reports', week.forum]" title="Your staff report" :description="`Alpha Company HQ · ${week.range} · due ${week.due}`">
        <div class="grid grid-cols-[minmax(0,1fr)_320px] items-start gap-6">
            <form class="space-y-4" @submit.prevent>
                <section :class="[panel, 'px-5 py-4']">
                    <h2 class="font-semibold">1 · Did you attend a section practice in Alpha Company, or an FTX?</h2>
                    <div class="mt-3 flex gap-2"><FButton :class="'border-foreground'"><PhCheck class="size-4" aria-hidden="true" />Yes</FButton><FButton variant="ghost">No</FButton></div>
                    <div class="mt-4 flex gap-2" role="radiogroup" aria-label="What it was">
                        <label v-for="(option, index) in TYPES" :key="option.value" class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2" :class="index === 0 ? 'border-foreground bg-primary/10' : 'border-input'"><input type="radio" name="type" class="size-4" :checked="index === 0" />{{ option.label }}</label>
                    </div>
                </section>

                <section :class="[panel, 'px-5 py-4', presenceStep ? 'opacity-90' : '']">
                    <div class="flex items-baseline justify-between"><h2 class="font-semibold">2 · Which practices?</h2><span class="text-[12px] text-muted-foreground">Only practices whose time has passed can be ticked</span></div>
                    <div v-for="group in picker" :key="group.platoon" class="mt-3">
                        <p class="mb-1 text-[12px] font-semibold text-muted-foreground">{{ group.platoon }}</p>
                        <ul class="divide-y divide-border rounded-md border border-border">
                            <li v-for="section in group.sections" :key="section.id">
                                <label class="flex items-center gap-3 px-3 py-2" :class="HELD[section.held].claimable ? 'cursor-pointer hover:bg-muted/50' : 'text-muted-foreground'">
                                    <input type="checkbox" class="size-4" :checked="section.picked" :disabled="!HELD[section.held].claimable" />
                                    <span class="w-[92px] font-mono text-[13px]">{{ section.label }}</span>
                                    <span class="flex-1 text-[13px]">{{ section.when }}</span>
                                    <span v-if="section.seen" class="text-[12px] text-success">Seen on the server</span>
                                    <FBadge :tone="section.held === 'held' ? 'good' : section.held === 'not_held' ? 'warn' : 'neutral'">{{ HELD[section.held].short }}</FBadge>
                                </label>
                            </li>
                        </ul>
                    </div>
                </section>

                <section :class="[panel, 'px-5 py-4']">
                    <h2 class="font-semibold">3 · Did you do a public server hour or an office hour?</h2>
                    <div class="mt-3 flex gap-2" role="radiogroup" aria-label="Presence">
                        <label v-for="option in PRESENCE" :key="option.value" class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2" :class="presenceStep && option.value === 'office_hour' ? 'border-foreground bg-primary/10' : 'border-input'"><input type="radio" name="presence" class="size-4" :checked="presenceStep && option.value === 'office_hour'" />{{ option.label }}</label>
                    </div>
                    <div v-if="presenceStep" class="mt-4 grid grid-cols-[160px_minmax(0,1fr)] gap-3">
                        <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Date</span><input :class="input" type="date" value="2026-12-09" /></label>
                        <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">What was it about?</span><input :class="input" :value="sent.officeHour" /></label>
                    </div>
                </section>

                <section :class="[panel, 'px-5 py-4']">
                    <h2 class="font-semibold">4 · Anything else <span class="font-normal text-muted-foreground">(optional)</span></h2>
                    <label class="mt-3 block"><span class="mb-1.5 block text-[13px] font-semibold">Other events you attended</span><input :class="input" :value="presenceStep ? sent.otherEvents : ''" /></label>
                    <label class="mt-3 block"><span class="mb-1.5 block text-[13px] font-semibold">Notes</span><textarea :class="[input, 'h-20 py-2']" /></label>
                </section>
            </form>

            <aside :class="[panel, 'sticky top-6']" aria-label="Your report as it will read">
                <h2 class="border-b border-border px-4 py-3 text-[14px] font-semibold">As it will read</h2>
                <dl class="space-y-3 px-4 py-4 text-[13px]">
                    <div><dt class="text-[12px] text-muted-foreground">Accountability</dt><dd>Yes: 2/1/A/1-7</dd></div>
                    <div><dt class="text-[12px] text-muted-foreground">Presence</dt><dd :class="presenceStep ? '' : 'text-muted-foreground'">{{ presenceStep ? 'Office hour (09Dec26)' : 'Not answered yet' }}</dd></div>
                    <div><dt class="text-[12px] text-muted-foreground">1 SP a week</dt><dd class="text-success">Met</dd></div>
                </dl>
                <div class="border-t border-border px-4 py-3">
                    <FButton variant="primary" block :disabled="!presenceStep">Send report</FButton>
                    <p class="mt-2 text-[12px] text-muted-foreground">{{ presenceStep ? 'You can still edit it until the deadline.' : 'Answer the presence question first.' }}</p>
                </div>
            </aside>
        </div>
    </AppShell>

    <!-- A sent report: yours (sent, locked) or a staff member's (reader) -->
    <AppShell
        v-else
        active="reports"
        :crumbs="['Reports', 'Staff reports', screen === 'locked' ? locked.week : week.forum, screen === 'reader' ? focus.name : 'Yours']"
        :title="screen === 'reader' ? `${focus.name}, staff report` : 'Your staff report'"
    >
        <template #description>
            <FBadge tone="good">Sent</FBadge>
            <span class="ml-2">{{ screen === 'reader' ? `1st Platoon HQ · sent ${focus.sentAt}` : screen === 'locked' ? `Alpha Company HQ · ${locked.range} · sent ${locked.sentAt}` : `Alpha Company HQ · ${week.range} · sent ${sent.sentAt}` }}</span>
        </template>
        <template #actions>
            <FButton v-if="screen === 'sent'"><PhPencilSimple class="size-4" aria-hidden="true" />Edit report</FButton>
            <FButton v-if="screen === 'locked'" disabled><PhLockSimple class="size-4" aria-hidden="true" />Locked</FButton>
        </template>

        <div class="grid grid-cols-[minmax(0,1fr)_320px] items-start gap-6">
            <div class="space-y-4">
                <FNotice v-if="screen === 'reader'" tone="warning" title="The game server disagrees with this report">{{ focus.discrepancy }} The public server hour shows {{ focus.presenceCheck.text }}.</FNotice>
                <FNotice v-else-if="screen === 'locked'" tone="info" title="Locked since the deadline, Fri 4 Dec 23:59Z">You asked {{ locked.request.to }} to unlock it on {{ locked.request.at }}. It opens for one edit once they agree.</FNotice>

                <dl :class="[panel, 'divide-y divide-border']">
                    <div class="grid grid-cols-[170px_minmax(0,1fr)_200px] items-baseline gap-4 px-5 py-3">
                        <dt class="text-muted-foreground">Accountability</dt>
                        <dd>{{ screen === 'reader' ? focus.attended : record.attended }}</dd>
                        <dd class="text-right text-[12px]" :class="screen === 'reader' ? 'text-warning' : 'text-success'">{{ screen === 'reader' ? '3/1/A/1-7 not seen' : record.attendedCheck.text }}</dd>
                    </div>
                    <div class="grid grid-cols-[170px_minmax(0,1fr)_200px] items-baseline gap-4 px-5 py-3">
                        <dt class="text-muted-foreground">Presence</dt>
                        <dd>{{ screen === 'reader' ? focus.presence : record.presence }}<span v-if="screen !== 'reader' && record.officeHour" class="block text-[12px] text-muted-foreground">{{ record.officeHour }}</span></dd>
                        <dd class="text-right text-[12px]" :class="screen === 'reader' ? 'text-destructive' : 'text-muted-foreground'">{{ screen === 'reader' ? focus.presenceCheck.text : '' }}</dd>
                    </div>
                    <div class="grid grid-cols-[170px_minmax(0,1fr)_200px] items-baseline gap-4 px-5 py-3">
                        <dt class="text-muted-foreground">Other events</dt><dd :class="(screen === 'reader' ? null : record.otherEvents) ? '' : 'text-muted-foreground'">{{ (screen === 'reader' ? null : record.otherEvents) ?? 'None' }}</dd><dd />
                    </div>
                    <div class="grid grid-cols-[170px_minmax(0,1fr)_200px] items-baseline gap-4 px-5 py-3">
                        <dt class="text-muted-foreground">Notes</dt><dd :class="(screen === 'reader' ? focus.notes : record.notes) ? '' : 'text-muted-foreground'">{{ (screen === 'reader' ? focus.notes : record.notes) || 'None' }}</dd><dd />
                    </div>
                    <div class="grid grid-cols-[170px_minmax(0,1fr)_200px] items-baseline gap-4 px-5 py-3">
                        <dt class="text-muted-foreground">1 SP a week</dt><dd class="text-success">Met</dd><dd class="text-right text-[12px] text-muted-foreground">{{ record.sheet }}</dd>
                    </div>
                </dl>
                <p v-if="screen === 'sent'" class="text-[12px] text-muted-foreground">You can edit it until {{ sent.editableUntil }}; an edit asks for a reason and keeps the earlier version.</p>
            </div>

            <aside v-if="screen === 'reader'" :class="panel" aria-labelledby="a-hq">
                <h2 id="a-hq" class="border-b border-border px-4 py-3 text-[14px] font-semibold">1st Platoon this week</h2>
                <dl class="divide-y divide-border">
                    <div v-for="tile in health.tiles" :key="tile.key" class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <div><dt class="text-[12px] text-muted-foreground">{{ tile.label }}</dt><dd class="font-semibold tabular-nums">{{ tile.value }}</dd></div>
                        <Sparkline :points="tile.series" :label="tile.label" :width="96" :height="22" />
                    </div>
                </dl>
            </aside>
            <aside v-else-if="screen === 'locked'" :class="[panel, 'px-4 py-4']" aria-labelledby="a-req">
                <h2 id="a-req" class="text-[14px] font-semibold">Your request to unlock</h2>
                <p class="mt-1 text-[12px] text-muted-foreground">To {{ locked.request.to }}, {{ locked.request.toBillet }} · {{ locked.request.at }}</p>
                <blockquote class="mt-3 border-l-2 border-border pl-3">{{ locked.request.reason }}</blockquote>
                <p class="mt-3 flex items-center gap-3"><FBadge tone="info">Waiting for a decision</FBadge><a href="#" class="text-[13px] underline underline-offset-2">Withdraw</a></p>
            </aside>
        </div>
    </AppShell>
</template>
