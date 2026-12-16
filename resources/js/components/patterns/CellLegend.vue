<script setup>
import { ref } from 'vue';
import WeekCell from './WeekCell.vue';

// What each half of a week cell means (roster-s3.html `#legend`, and the Epic 4 mockup's legend). Shared by every view
// that draws week cells (Story 10.4), so a cell reads the same in each.
defineProps({
    aggregate: { type: Boolean, default: false },
    // One line under the grid, as in the picked attendance grid (Story 10.9), with the full key behind "Full legend".
    compact: { type: Boolean, default: false },
});

const full = ref(false);

// The compact line's keys: what most cells are.
const SHORT = [
    ['ok', 'Attended'],
    ['mk', 'Make-up'],
    ['bad', 'Missed or unsigned'],
    ['ex', 'Excused'],
    ['loa', 'LOA'],
    ['out', 'Not in the section'],
];

const RC = [
    ['ok', 'Will attend'],
    ['cn', 'Will not attend'],
    ['mr', 'Make-up requested'],
    ['bad', 'Unsigned'],
    ['open', 'Unsigned (roll call open)'],
    ['nil', 'No roll call posted'],
];
const SP = [
    ['ok', 'Attended'],
    ['mk', 'Make-up complete'],
    ['bad', 'Not attended'],
    ['open', 'Not marked yet'],
    ['nil', 'No SP held'],
];
// Line HQ staff are on no section's roll call: a week they were on the HQ reads their staff report, the top half
// whether it was sent, the bottom half whether it met the rule.
const STAFF_SENT = [
    ['staff-sent', 'Sent'],
    ['staff-notSent', 'Not sent'],
    ['staff-open', 'Not sent yet (this week)'],
];
const STAFF_MET = [
    ['staff-met', 'Met the rule'],
    ['staff-short', 'Fell short or not sent'],
    ['staff-na', 'Not applicable'],
];
</script>

<template>
    <div v-if="compact" id="roster-legend" class="px-3 py-2.5 text-caption text-muted-foreground sm:px-4" data-testid="legend-compact">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5">
            <span class="inline-flex items-center gap-1.5"><WeekCell rc="ok" sp="ok" size="sm" aria-hidden="true" />Top roll call, bottom SP</span>
            <span v-for="[state, label] in SHORT" :key="state" class="inline-flex items-center gap-1.5">
                <span class="roster-h inline-block w-2.5" :class="`roster-h--${state}`" aria-hidden="true" />{{ label }}
            </span>
            <span class="inline-flex items-center gap-1.5"><WeekCell rc="nil" sp="nil" size="sm" current aria-hidden="true" />This week</span>
            <button type="button" class="underline underline-offset-2 hover:text-foreground" :aria-expanded="full" aria-controls="roster-legend-full" data-testid="legend-more" @click="full = !full">
                {{ full ? 'Hide the full legend' : 'Full legend' }}
            </button>
        </div>
    </div>
    <div v-show="!compact || full" :id="compact ? 'roster-legend-full' : 'roster-legend'" class="grid items-start gap-2 px-3 py-2.5 text-caption text-muted-foreground sm:px-4 lg:grid-cols-[auto_1fr] lg:gap-x-6">
        <div class="flex items-center gap-2.5">
            <span aria-hidden="true"><WeekCell rc="ok" sp="mk" /></span>
            <span class="leading-tight">Each cell is one Cav week, Sat to Fri.<br />Top half roll call, bottom half SP.<br />HQ staff: top half report sent, bottom half rule met.</span>
        </div>
        <div class="space-y-1.5">
            <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                <span class="w-full font-medium text-foreground sm:w-20">Roll call</span>
                <span v-for="[state, label] in RC" :key="state" class="inline-flex items-center gap-1.5">
                    <span class="roster-h inline-block w-[1.125rem]" :class="`roster-h--${state}`" aria-hidden="true" />{{ label }}
                </span>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                <span class="w-full font-medium text-foreground sm:w-20">SP</span>
                <span v-for="[state, label] in SP" :key="state" class="inline-flex items-center gap-1.5">
                    <span class="roster-h inline-block w-[1.125rem]" :class="`roster-h--${state}`" aria-hidden="true" />{{ label }}
                </span>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5" data-testid="legend-staff-sent">
                <span class="w-full font-medium text-foreground sm:w-20">HQ report</span>
                <span v-for="[state, label] in STAFF_SENT" :key="state" class="inline-flex items-center gap-1.5">
                    <span class="roster-h inline-block w-[1.125rem]" :class="`roster-h--${state}`" aria-hidden="true" />{{ label }}
                </span>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5" data-testid="legend-staff-met">
                <span class="w-full font-medium text-foreground sm:w-20">HQ rule</span>
                <span v-for="[state, label] in STAFF_MET" :key="state" class="inline-flex items-center gap-1.5">
                    <span class="roster-h inline-block w-[1.125rem]" :class="`roster-h--${state}`" aria-hidden="true" />{{ label }}
                </span>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                <span class="w-full font-medium text-foreground sm:w-20">Both</span>
                <span class="inline-flex items-center gap-1.5"><span class="roster-h roster-h--loa inline-block w-[1.125rem]" aria-hidden="true" />LOA</span>
                <span class="inline-flex items-center gap-1.5"><span class="roster-h roster-h--ex inline-block w-[1.125rem]" aria-hidden="true" />Excused</span>
                <span class="inline-flex items-center gap-1.5"><span class="roster-h roster-h--out inline-block w-[1.125rem]" aria-hidden="true" />Not in the unit yet, no section that week, or left the Cav</span>
                <span class="inline-flex items-center gap-1.5"><span class="roster-cc roster-cc--auto w-[1.125rem]" aria-hidden="true"><span class="roster-h roster-h--ok" /></span>Auto capture, game server</span>
                <span class="inline-flex items-center gap-1.5" data-testid="legend-current"><WeekCell rc="nil" sp="nil" size="sm" current aria-hidden="true" />This week</span>
                <span v-if="aggregate" class="inline-flex items-center gap-1.5">
                    <span class="roster-h roster-h--g4 inline-block w-3" aria-hidden="true" /><span class="roster-h roster-h--g3 inline-block w-3" aria-hidden="true" />
                    <span class="roster-h roster-h--g2 inline-block w-3" aria-hidden="true" /><span class="roster-h roster-h--g1 inline-block w-3" aria-hidden="true" />
                    Section rows: 85%+, 70%+, 55%+, below
                </span>
            </div>
        </div>
    </div>
</template>
