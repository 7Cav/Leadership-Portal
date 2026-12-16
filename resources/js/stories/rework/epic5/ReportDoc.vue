<script setup>
import { PhLockSimple } from '@phosphor-icons/vue';
import Delta from './Delta.vue';
import { delta, KPI, report, week } from './data.js';

// The weekly report as command sees it ("what lands", report-v1-document): the six KPIs with their change since last
// week, the training, who missed and why, and the leader's notes. Shared by the variants: it is the content. `sent`
// adds the frozen line; `empty` is a week with no attendance marked yet; `first` the unit's first report.
const props = defineProps({ sent: { type: Boolean, default: false }, empty: { type: Boolean, default: false }, first: { type: Boolean, default: false }, notes: { type: String, default: null }, hideNotes: { type: Boolean, default: false } });
const value = (key) => (props.empty && key !== 'strength' && key !== 'loa' ? null : report.now[key]);
</script>

<template>
    <article class="text-body">
        <header class="flex items-baseline justify-between gap-3 border-b border-border pb-3">
            <div>
                <p class="text-caption text-muted-foreground">Weekly report · {{ week.range }}</p>
                <h3 class="text-heading font-semibold">{{ report.unit }} <span class="font-mono text-compact font-normal text-muted-foreground">{{ report.designation }}</span></h3>
            </div>
            <p class="text-right text-caption text-muted-foreground">{{ report.leader }}</p>
        </header>

        <dl class="grid grid-cols-3 gap-x-6 gap-y-3 border-b border-border py-4">
            <div v-for="kpi in KPI" :key="kpi.key">
                <dt class="text-caption text-muted-foreground">{{ kpi.label }}</dt>
                <dd class="flex items-baseline gap-2">
                    <span class="text-heading font-semibold tabular-nums">{{ value(kpi.key) === null ? '–' : `${value(kpi.key)}${kpi.unit}` }}</span>
                    <Delta v-if="!empty" :value="delta(kpi.key)" :unit="kpi.unit" :worse-up="!!kpi.worseUp" :neutral="!!kpi.neutral" :first="first" />
                </dd>
            </div>
        </dl>

        <section class="border-b border-border py-4">
            <h4 class="mb-1 text-caption font-semibold text-muted-foreground">Training</h4>
            <p>{{ report.training }} · {{ report.practice }}</p>
            <p class="text-muted-foreground">{{ empty ? 'No attendance marked yet' : `Attended: ${report.attended}` }}</p>
        </section>

        <section v-if="!empty" class="border-b border-border py-4">
            <h4 class="mb-2 text-caption font-semibold text-muted-foreground">Missed practice</h4>
            <ul class="space-y-1.5">
                <li v-for="row in report.reasons" :key="row.name"><span class="font-medium">{{ row.name }}</span> <span class="text-muted-foreground">· {{ row.reason }}</span></li>
            </ul>
        </section>

        <section v-if="!hideNotes" class="py-4">
            <h4 class="mb-1 text-caption font-semibold text-muted-foreground">Notes from the section leader</h4>
            <p v-if="notes ?? report.notes" class="whitespace-pre-line">{{ notes ?? report.notes }}</p>
            <p v-else class="text-muted-foreground">No notes.</p>
        </section>

        <footer v-if="sent" class="flex items-center gap-2 border-t border-border pt-3 text-caption text-muted-foreground">
            <PhLockSimple class="size-3.5" aria-hidden="true" />Sent {{ report.sentAt }} by {{ report.sentBy }} · frozen, these numbers no longer change · {{ report.digest }}
        </footer>
    </article>
</template>
