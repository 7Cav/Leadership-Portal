<script setup>
import { computed } from 'vue';
import { PhArrowSquareOut, PhCaretDown, PhEnvelopeSimple, PhFunnel, PhLockSimple, PhUsersThree } from '@phosphor-icons/vue';
import ReadinessMark from '@/components/milpac/ReadinessMark.vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { panel, select, table } from '../foundation/foundation.js';
import AttendanceStrip from './AttendanceStrip.vue';
import MarkLegend from './MarkLegend.vue';
import { courses, coverage, emptyPlatoon, EVENT, platoon, records } from './data.js';

// Epic 6, variant A "Record console": the trooper's page as a record. A facts strip across the top (rank, MOS, time in
// service and grade, unit, milpac ID, each synced value naming its source), the weekly record and the service record in
// the main column, training and awards in a right rail. The matrix is a dense grid: sections as row groups, a sticky
// trooper column, coverage with a bar under every course, and a toolbar to narrow it.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['milpac', 'milpac-new', 'milpac-departed', 'denied', 'matrix', 'matrix-empty'].includes(value) },
});

const record = computed(() => records[props.screen] ?? null);
const person = computed(() => record.value?.person);
const facts = computed(() => [
    { label: 'Rank', value: person.value.rankFull },
    { label: 'MOS', value: person.value.mos ?? 'None yet' },
    { label: 'Time in service', value: person.value.tis, note: `Joined ${person.value.joined}` },
    { label: 'Time in grade', value: person.value.tig, note: person.value.promoted ? `Since ${person.value.promoted}` : null },
    { label: 'Unit', value: person.value.unitShort ?? person.value.unit ?? 'Not placed yet', muted: !person.value.unit, note: person.value.left ? 'Last held' : null },
    { label: 'Milpac ID', value: person.value.milpacId, mono: true },
]);
const SIGN_BAD = ['Unsigned', 'Will not attend'];
</script>

<template>
    <!-- Out of scope: the page still opens, the record does not -->
    <AppShell v-if="screen === 'denied'" active="roster" :crumbs="['Roster', 'Trooper']" title="Trooper record">
        <div :class="[panel, 'max-w-[640px] px-6 py-6']">
            <PhLockSimple class="size-6 text-muted-foreground" aria-hidden="true" />
            <h2 class="mt-3 text-section font-semibold">This trooper is outside your command</h2>
            <p class="mt-1 text-muted-foreground">You lead Alpha Company, and this trooper serves in Bravo Company. Their record is open to their own chain of command and to staff with a grant for it.</p>
            <dl class="mt-5 grid grid-cols-[140px_1fr] gap-y-2 border-t border-border pt-4 text-compact">
                <dt class="text-muted-foreground">Your scope</dt><dd>Alpha Company, A/1-7</dd>
                <dt class="text-muted-foreground">Who can open it</dt><dd>Bravo Company leadership, S1 staff</dd>
            </dl>
            <div class="mt-5 flex gap-2"><FButton href="#">Back to roster</FButton><FButton variant="ghost" href="#">Their public milpac on 7cav.us <PhArrowSquareOut class="size-4" aria-hidden="true" /></FButton></div>
        </div>
    </AppShell>

    <!-- The training-readiness matrix -->
    <AppShell v-else-if="screen === 'matrix' || screen === 'matrix-empty'" active="roster" :crumbs="['Roster', 'Alpha Company', screen === 'matrix' ? platoon.label : emptyPlatoon.label, 'Training']" :title="`Training readiness, ${screen === 'matrix' ? platoon.label : emptyPlatoon.label}`">
        <template #description>{{ screen === 'matrix' ? `${platoon.designation} · 18 troopers · ${courses.length} courses` : `${emptyPlatoon.designation} · no troopers placed yet` }}</template>
        <template #actions><FButton variant="ghost">{{ screen === 'matrix' ? platoon.label : emptyPlatoon.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="mb-3 flex items-center gap-2">
            <label class="w-[180px]"><span class="sr-only">Section</span><select :class="select"><option>All sections</option><option>1st Section</option><option>2nd Section</option><option>3rd Section</option></select></label>
            <FButton size="sm"><PhFunnel class="size-4" aria-hidden="true" />Only troopers with a gap</FButton>
            <span class="ml-auto"><MarkLegend /></span>
        </div>

        <div :class="[table.wrap, 'overflow-x-auto']">
            <table :class="table.table" aria-label="Training readiness matrix">
                <thead>
                    <tr :class="table.headRow">
                        <th scope="col" :class="[table.th, 'sticky left-0 z-10 w-[260px] min-w-[260px] border-r bg-muted']">Trooper</th>
                        <th v-for="course in courses" :key="course.id" scope="col" :class="[table.th, 'px-2 text-center']" :title="course.name">
                            <span class="font-mono">{{ course.code }}</span><span class="sr-only"> ({{ course.name }})</span>
                        </th>
                    </tr>
                </thead>
                <tbody v-if="screen === 'matrix'">
                    <template v-for="group in platoon.sections" :key="group.id">
                        <tr class="bg-muted/40">
                            <th scope="rowgroup" :colspan="courses.length + 1" class="sticky left-0 h-8 border-b border-border px-4 text-left text-caption font-semibold">
                                {{ group.label }} <span class="ml-1 font-mono font-normal text-muted-foreground">{{ group.designation }}</span>
                            </th>
                        </tr>
                        <tr v-for="trooper in group.troopers" :key="trooper.id" class="border-b border-border last:border-b-0 hover:bg-muted/50">
                            <th scope="row" class="sticky left-0 border-r border-border bg-card px-4 py-1.5 text-left font-normal">
                                <a href="#" class="block truncate font-medium hover:underline">{{ trooper.rank }} {{ trooper.name }}</a>
                                <span class="block truncate text-caption leading-4 text-muted-foreground">{{ trooper.billet }}</span>
                            </th>
                            <td v-for="course in courses" :key="course.id" class="px-2 text-center"><ReadinessMark :status="trooper.statuses[course.id]" /></td>
                        </tr>
                    </template>
                </tbody>
                <tfoot v-if="screen === 'matrix'">
                    <tr class="bg-muted/40">
                        <th scope="row" class="sticky left-0 border-t border-r border-border bg-muted px-4 py-2.5 text-left text-compact font-semibold">Coverage</th>
                        <td v-for="course in courses" :key="course.id" class="border-t border-border px-2 py-2.5 text-center">
                            <span class="block font-mono text-caption tabular-nums" :class="coverage[course.id].percent < 30 ? 'font-semibold text-destructive' : ''">{{ coverage[course.id].percent }}%</span>
                            <span class="mx-auto mt-1 block h-1 w-10 overflow-hidden rounded-full bg-border" aria-hidden="true"><span class="block h-full bg-foreground/60" :style="{ width: `${coverage[course.id].percent}%` }" /></span>
                        </td>
                    </tr>
                </tfoot>
            </table>
            <div v-if="screen === 'matrix-empty'" class="flex flex-col items-center gap-1 border-t border-border px-6 py-12 text-center">
                <PhUsersThree class="size-6 text-muted-foreground" aria-hidden="true" />
                <p class="font-medium">No troopers in {{ emptyPlatoon.label }} yet</p>
                <p class="text-muted-foreground">Rows appear once the Cav roster places troopers in its sections. The courses stay as columns so nothing drops out of sight.</p>
            </div>
        </div>
        <p class="mt-3 text-caption text-muted-foreground">Coverage is the share of the troopers shown who hold each course. A plain ratio for spotting bottlenecks, not a reported figure.</p>
    </AppShell>

    <!-- The trooper's record -->
    <AppShell v-else active="roster" :crumbs="['Roster', person.unit ? '1st Platoon' : 'Unplaced', person.displayName]" :title="person.displayName">
        <template #description>
            {{ person.billet ?? 'No billet yet' }}<template v-if="person.unit"> · {{ person.unit }}</template>
            <FBadge :tone="person.status.tone" class="ml-2 align-middle">{{ person.status.label }}</FBadge>
        </template>
        <template #actions>
            <FButton v-for="action in record.actions" :key="action.key">{{ action.label }}</FButton>
            <FButton v-if="record.makeup"><PhEnvelopeSimple class="size-4" aria-hidden="true" />Send make-up PM</FButton>
            <FButton variant="ghost">7cav.us <PhArrowSquareOut class="size-4" aria-hidden="true" /></FButton>
        </template>

        <dl :class="[panel, 'grid grid-cols-6 divide-x divide-border']">
            <div v-for="fact in facts" :key="fact.label" class="min-w-0 px-4 py-3">
                <dt class="text-caption text-muted-foreground">{{ fact.label }}</dt>
                <dd class="mt-0.5 truncate font-medium" :class="[fact.mono ? 'font-mono' : '', fact.muted ? 'font-normal text-muted-foreground' : '']" :title="fact.value">{{ fact.value }}</dd>
                <dd v-if="fact.note" class="text-caption text-muted-foreground">{{ fact.note }}</dd>
            </div>
        </dl>
        <p class="mt-1.5 mb-5 text-caption" :class="record.sync.stale ? 'text-warning' : 'text-muted-foreground'">{{ record.sync.source }} · last synced {{ record.sync.at }}</p>

        <div class="grid grid-cols-[minmax(0,1fr)_340px] items-start gap-6">
            <div class="min-w-0 space-y-6">
                <FNotice :tone="record.notice.tone" :title="record.notice.title">{{ record.notice.body }}</FNotice>

                <section :class="panel" aria-labelledby="a-att">
                    <h2 id="a-att" class="border-b border-border px-5 py-3 text-body font-semibold">Attendance</h2>
                    <p v-if="!record.sp" class="px-5 py-6 text-muted-foreground">No weeks yet: not placed in a section.</p>
                    <template v-else>
                        <div class="px-5 py-4"><AttendanceStrip :rc="record.rc" :sp="record.sp" :to="record.to" :size="18" /></div>
                        <table :class="[table.table, 'border-t border-border']">
                            <thead><tr :class="table.headRow"><th :class="table.th">Week</th><th :class="table.th">Roll call</th><th :class="table.th">Section practice</th><th :class="table.th">Source</th></tr></thead>
                            <tbody>
                                <tr v-for="row in record.weeks" :key="row.week" class="h-9 border-b border-border last:border-b-0">
                                    <td :class="[table.td, 'font-mono text-compact']">{{ row.week }}</td>
                                    <td :class="[table.td, SIGN_BAD.includes(row.rc) ? 'text-destructive' : '']">{{ row.rc }}</td>
                                    <td :class="[table.td, row.sp === 'Not attended' ? 'font-semibold text-destructive' : row.sp === 'Not marked yet' ? 'text-muted-foreground' : '']">{{ row.sp }}</td>
                                    <td :class="[table.td, 'text-caption text-muted-foreground']">{{ row.source ?? '' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </template>
                </section>

                <section :class="panel" aria-labelledby="a-rec">
                    <header class="flex items-center justify-between border-b border-border px-5 py-3">
                        <h2 id="a-rec" class="text-body font-semibold">Service record</h2>
                        <ul class="flex gap-3 text-caption text-muted-foreground">
                            <li v-for="(item, type) in EVENT" :key="type" class="flex items-center gap-1.5"><span class="size-2 rounded-full" :class="item.dot" aria-hidden="true" />{{ item.label }}</li>
                        </ul>
                    </header>
                    <table :class="table.table">
                        <tbody>
                            <tr v-for="(entry, index) in record.timeline" :key="index" :class="[table.row, 'h-auto']">
                                <td :class="[table.td, 'w-[96px] py-2.5 font-mono text-caption text-muted-foreground']">{{ entry.date }}</td>
                                <td :class="[table.td, 'w-[100px] py-2.5']"><span class="flex items-center gap-1.5 text-caption text-muted-foreground"><span class="size-2 rounded-full" :class="EVENT[entry.type].dot" aria-hidden="true" />{{ EVENT[entry.type].label }}</span></td>
                                <td :class="[table.td, 'py-2.5']"><span class="font-medium">{{ entry.title }}</span><span v-if="entry.detail" class="block text-caption text-muted-foreground">{{ entry.detail }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>

            <div class="space-y-6">
                <section :class="panel" aria-labelledby="a-crs">
                    <header class="flex items-center justify-between border-b border-border px-4 py-3">
                        <h2 id="a-crs" class="text-body font-semibold">Courses</h2>
                        <span v-if="record.count.total" class="text-caption text-muted-foreground tabular-nums">{{ record.count.qualified }} of {{ record.count.total }} qualified</span>
                    </header>
                    <p v-if="!record.groups.length" class="px-4 py-5 text-muted-foreground">No courses on record.</p>
                    <div v-for="group in record.groups" :key="group.status">
                        <h3 class="border-b border-border bg-muted/40 px-4 py-1 text-caption font-semibold text-muted-foreground">{{ group.label }}</h3>
                        <ul class="divide-y divide-border">
                            <li v-for="course in group.courses" :key="course.id" class="flex items-center gap-2.5 px-4 py-2">
                                <ReadinessMark :status="group.status" size="sm" decorative />
                                <span class="min-w-0 flex-1 truncate">{{ course.name }}</span>
                                <span class="font-mono text-caption text-muted-foreground">{{ course.awardedAt ?? course.code }}</span>
                            </li>
                        </ul>
                    </div>
                </section>

                <section :class="panel" aria-labelledby="a-awd">
                    <header class="flex items-center justify-between border-b border-border px-4 py-3">
                        <h2 id="a-awd" class="text-body font-semibold">Awards</h2>
                        <span class="text-caption text-muted-foreground">From the Cav roster</span>
                    </header>
                    <p v-if="!record.awards.length" class="px-4 py-5 text-muted-foreground">No awards on record.</p>
                    <ul v-else class="divide-y divide-border">
                        <li v-for="award in record.awards" :key="award.name" class="px-4 py-2">
                            <span class="flex items-baseline justify-between gap-2"><span>{{ award.name }}</span><span class="font-mono text-caption text-muted-foreground">{{ award.awardedAt }}</span></span>
                            <span v-if="award.citation" class="block text-caption text-muted-foreground">{{ award.citation }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </AppShell>
</template>
