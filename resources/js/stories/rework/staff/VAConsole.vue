<script setup>
import { PhCaretDown, PhCaretLeft, PhCaretRight, PhUserCheck, PhWarning } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { panel, table } from '../foundation/foundation.js';
import Sparkline from '../epic5/Sparkline.vue';
import { counts, groups, health, owed, sent, STATUS, week } from './data.js';

// Staff report, variant A "Console": the overview is one table per HQ with the same columns down the page, the HQ's
// unit health as a strip of figures with their 8-week lines, and filter tabs for who has not sent or missed the rule.
// Only the overview was picked from A; writing and reading a report are variant B's.
defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'overview-empty'].includes(value) },
});

const TONE = { good: 'text-success', bad: 'text-destructive' };
</script>

<template>
    <!-- The overview: every HQ staff member the viewer reads, for one Cav week -->
    <AppShell active="reports" :crumbs="['Reports', 'Staff reports']" title="Staff reports">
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
                    <p class="text-caption text-muted-foreground">Not sent yet · due {{ week.due }}</p>
                </div>
                <FButton variant="primary">Send your staff report</FButton>
            </div>

            <FNotice tone="warning" :title="`${owed.count} staff member has not sent the report for ${owed.week}`" class="mb-4">1LT K. Ito, marked below. <a href="#" class="underline underline-offset-2">Open {{ owed.week }}</a></FNotice>

            <section :class="[panel, 'mb-5']" aria-labelledby="a-health">
                <header class="flex items-center justify-between border-b border-border px-4 py-2.5">
                    <h2 id="a-health" class="text-body font-semibold">{{ health.unit }} this week</h2>
                    <FButton size="sm" variant="ghost">{{ health.unit }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton>
                </header>
                <dl class="grid grid-cols-5 divide-x divide-border">
                    <div v-for="tile in health.tiles" :key="tile.key" class="px-4 py-3">
                        <dt class="text-caption text-muted-foreground">{{ tile.label }}</dt>
                        <dd class="mt-0.5 text-heading font-semibold tabular-nums">{{ tile.value }}</dd>
                        <dd class="mt-1 h-6"><Sparkline :points="tile.series" :label="tile.label" :width="120" :height="22" /></dd>
                    </div>
                </dl>
            </section>

            <div class="mb-3 flex items-center gap-1 border-b border-border" role="tablist">
                <button v-for="tab in [{ label: 'All', n: counts.all, on: true }, { label: 'Not sent', n: counts.notSent }, { label: 'Missed the rule', n: counts.missed }]" :key="tab.label" type="button" role="tab" :aria-selected="!!tab.on" class="-mb-px flex h-9 items-center gap-1.5 border-b-2 px-3" :class="tab.on ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                    {{ tab.label }} <span class="text-caption text-muted-foreground tabular-nums">{{ tab.n }}</span>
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
                                <td :class="[table.td, 'py-2.5']"><a href="#" class="font-medium hover:underline">{{ row.name }}</a><span class="block text-caption text-muted-foreground">{{ row.billet }}</span></td>
                                <td :class="[table.td, 'py-2.5']">
                                    <span class="flex flex-col items-start gap-1"><FBadge :tone="STATUS[row.status].tone">{{ STATUS[row.status].label }}</FBadge><FBadge v-if="row.owesPrevious" tone="warn">Last week not sent</FBadge></span>
                                </td>
                                <td :class="[table.td, 'py-2.5']">
                                    <template v-if="row.status === 'sent'">
                                        <span class="flex items-center gap-1.5">{{ row.attended }}<PhWarning v-if="row.discrepancy || row.conflict" class="size-4 text-warning" weight="fill" :aria-label="row.discrepancy ?? row.conflict" /></span>
                                        <span class="block text-caption text-muted-foreground">Presence: {{ row.presence }}<template v-if="row.presenceCheck"> · <span :class="TONE[row.presenceCheck.tone]">{{ row.presenceCheck.text }}</span></template></span>
                                        <span v-if="row.notes" class="block truncate text-caption text-muted-foreground">Notes: {{ row.notes }}</span>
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
</template>
