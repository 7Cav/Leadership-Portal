<script setup>
import { computed } from 'vue';
import { PhArrowSquareOut, PhCaretDown, PhEnvelopeSimple, PhLockSimple, PhUsersThree, PhX } from '@phosphor-icons/vue';
import ReadinessMark from '@/components/milpac/ReadinessMark.vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { panel } from '../foundation/foundation.js';
import StatusPill from '../epic4/StatusPill.vue';
import AttendanceStrip from './AttendanceStrip.vue';
import MarkLegend from './MarkLegend.vue';
import { courses, coverage, emptyPlatoon, EVENT, holdersOf, platoon, records, section, STATUS } from './data.js';

// Epic 6, variant C "Workspace": the trooper's unit stays in a list on the left, so a leader walks the section without
// going back; the record on the right is a set of cards, with training drawn as the trooper's own row of the matrix
// (every course, held or not). The matrix is a heat grid of large marks: choosing a course pins a pane that names who
// holds it, who is on it and who still needs it.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['milpac', 'milpac-new', 'milpac-departed', 'denied', 'matrix', 'matrix-empty'].includes(value) },
});

const record = computed(() => records[props.screen] ?? null);
const person = computed(() => record.value?.person);

// The list beside the record: the section for a placed trooper, the unplaced queue for a recruit, recent leavers.
const lists = {
    milpac: { label: section.label, sub: section.designation, rows: section.troopers.map((trooper) => ({ id: trooper.id, name: `${trooper.rank} ${trooper.name}`, trooper, selected: trooper.id === 25 })) },
    'milpac-new': {
        label: 'Not placed yet',
        sub: 'Alpha Company',
        rows: [
            { id: 1, name: 'RCT K. Ostrowski', note: 'Joined 05Dec26', selected: true },
            { id: 2, name: 'RCT D. Achterberg', note: 'Joined 02Dec26' },
        ],
    },
    'milpac-departed': {
        label: 'Left in the last 90 days',
        sub: 'Alpha Company',
        rows: [
            { id: 1, name: 'SPC T. Wallace', note: 'Discharged 20Nov26', selected: true },
            { id: 2, name: 'PFC G. Moreau', note: 'Transferred to Bravo 03Oct26' },
        ],
    },
};
const list = computed(() => lists[props.screen]);
const statusOf = (courseId) => record.value?.groups.find((group) => group.courses.some((course) => course.id === courseId))?.status ?? 'none';
const awardedOf = (courseId) => record.value?.groups.flatMap((group) => group.courses).find((course) => course.id === courseId)?.awardedAt ?? null;

// The matrix pane: NCO Academy, the platoon's worst gap that a billet needs.
const picked = courses.find((course) => course.code === 'NCOA');
const sectionOf = (trooper) => platoon.sections.find((unit) => unit.troopers.some((row) => row.id === trooper.id))?.label;
const paneGroups = ['required', 'in_progress', 'qualified'].map((status) => ({ status, label: status === 'required' ? 'Still needs it' : STATUS[status].label, rows: holdersOf(picked.id, status) }));
const CELL = { qualified: 'bg-success/12', in_progress: 'bg-info/12', required: 'bg-destructive/12', none: '' };
</script>

<template>
    <!-- Out of scope -->
    <AppShell v-if="screen === 'denied'" active="roster" :crumbs="['Roster', 'Trooper']" title="Trooper record">
        <div :class="[panel, 'grid max-w-[720px] grid-cols-[auto_1fr] gap-4 px-6 py-5']">
            <span class="grid size-10 place-items-center rounded-full bg-muted"><PhLockSimple class="size-5 text-muted-foreground" aria-hidden="true" /></span>
            <div>
                <h2 class="text-[16px] font-semibold">Outside your command</h2>
                <p class="mt-1 text-muted-foreground">This trooper serves in Bravo Company. Your scope is Alpha Company, so their record stays closed to you, wherever you opened it from.</p>
                <div class="mt-4 flex gap-2"><FButton href="#">Back to roster</FButton><FButton variant="ghost" href="#">Public milpac <PhArrowSquareOut class="size-4" aria-hidden="true" /></FButton></div>
            </div>
        </div>
    </AppShell>

    <!-- The training-readiness matrix as a heat grid, a course pinned on the right -->
    <AppShell
        v-else-if="screen === 'matrix' || screen === 'matrix-empty'"
        active="roster"
        :crumbs="['Roster', 'Alpha Company', screen === 'matrix' ? platoon.label : emptyPlatoon.label, 'Training']"
        :title="`Training readiness, ${screen === 'matrix' ? platoon.label : emptyPlatoon.label}`"
        :aside-width="screen === 'matrix' ? 320 : 0"
    >
        <template #description>{{ screen === 'matrix' ? 'Choose a course to see who still needs it' : `${emptyPlatoon.designation} · no troopers placed yet` }}</template>
        <template #actions><FButton variant="ghost">{{ screen === 'matrix' ? platoon.label : emptyPlatoon.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div :class="[panel, 'overflow-x-auto']">
            <table class="w-full border-separate border-spacing-0 text-[14px]" aria-label="Training readiness matrix">
                <thead>
                    <tr>
                        <th scope="col" class="w-[200px] border-b border-border px-4 py-2 text-left text-[12px] font-semibold text-muted-foreground">Trooper</th>
                        <th v-for="course in courses" :key="course.id" scope="col" class="border-b border-border p-1" :class="screen === 'matrix' && course.id === picked.id ? 'bg-primary/10' : ''">
                            <button type="button" class="w-full rounded px-1 py-1 font-mono text-[12px] font-semibold hover:bg-muted" :title="course.name" :aria-pressed="screen === 'matrix' && course.id === picked.id">{{ course.code }}<span class="sr-only"> ({{ course.name }})</span></button>
                        </th>
                    </tr>
                </thead>
                <template v-if="screen === 'matrix'">
                    <tbody v-for="unit in platoon.sections" :key="unit.id">
                        <tr><th scope="rowgroup" :colspan="courses.length + 1" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-[12px] font-semibold">{{ unit.label }}</th></tr>
                        <tr v-for="trooper in unit.troopers" :key="trooper.id">
                            <th scope="row" class="truncate border-b border-border px-4 py-1 text-left font-normal"><a href="#" class="hover:underline">{{ trooper.rank }} {{ trooper.name }}</a></th>
                            <td v-for="course in courses" :key="course.id" class="border-b border-l border-border p-0 text-center" :class="[CELL[trooper.statuses[course.id]], course.id === picked.id ? 'outline-1 -outline-offset-1 outline-primary/40' : '']">
                                <span class="grid h-8 place-items-center"><ReadinessMark :status="trooper.statuses[course.id]" size="sm" /></span>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row" class="px-4 py-2 text-left text-[13px] font-semibold">Coverage</th>
                            <td v-for="course in courses" :key="course.id" class="border-l border-border px-1 py-2 text-center font-mono text-[12px] tabular-nums" :class="coverage[course.id].percent < 30 ? 'font-semibold text-destructive' : 'text-muted-foreground'">{{ coverage[course.id].percent }}%</td>
                        </tr>
                    </tfoot>
                </template>
            </table>
            <div v-if="screen === 'matrix-empty'" class="flex flex-col items-center gap-1 px-6 py-12 text-center">
                <PhUsersThree class="size-6 text-muted-foreground" aria-hidden="true" />
                <p class="font-medium">No troopers placed in {{ emptyPlatoon.label }}</p>
                <p class="text-muted-foreground">The courses stay as columns. Rows appear once the Cav roster places troopers here.</p>
            </div>
        </div>
        <div class="mt-3"><MarkLegend /></div>

        <template v-if="screen === 'matrix'" #aside>
            <div class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div>
                        <p class="font-mono text-[12px] text-muted-foreground">{{ picked.code }}</p>
                        <h2 class="text-[16px] font-semibold">{{ picked.name }}</h2>
                        <p class="mt-1 text-muted-foreground"><span class="font-semibold text-destructive">{{ coverage[picked.id].percent }}%</span> · {{ coverage[picked.id].qualified }} of 18 qualified</p>
                    </div>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <div class="flex-1 overflow-y-auto px-5 py-4">
                    <section v-for="group in paneGroups" :key="group.status" class="mb-5">
                        <h3 class="mb-1.5 flex items-center gap-2 text-[12px] font-semibold text-muted-foreground"><ReadinessMark :status="group.status" size="sm" decorative />{{ group.label }} · {{ group.rows.length }}</h3>
                        <ul class="divide-y divide-border border-y border-border">
                            <li v-for="trooper in group.rows" :key="trooper.id" class="flex items-center justify-between gap-2 py-2">
                                <a href="#" class="hover:underline">{{ trooper.rank }} {{ trooper.name }}</a>
                                <span class="text-[12px] text-muted-foreground">{{ sectionOf(trooper) }}</span>
                            </li>
                        </ul>
                    </section>
                    <p class="text-[12px] text-muted-foreground">{{ 18 - paneGroups.reduce((sum, group) => sum + group.rows.length, 0) }} more do not hold it, and their billet does not need it.</p>
                </div>
            </div>
        </template>
    </AppShell>

    <!-- The trooper, with their unit beside them -->
    <AppShell v-else active="roster" :crumbs="['Roster', person.unit ? '1st Platoon' : 'Alpha Company', person.displayName]" :title="person.displayName">
        <template #description>
            {{ person.billet ?? 'No billet yet' }} · {{ person.unit ?? 'Not placed in a unit yet' }}
            <FBadge :tone="person.status.tone" class="ml-2 align-middle">{{ person.status.label }}</FBadge>
        </template>
        <template #actions>
            <FButton v-if="record.makeup"><PhEnvelopeSimple class="size-4" aria-hidden="true" />Send make-up PM</FButton>
            <FButton v-for="action in record.actions" :key="action.key">{{ action.label }}</FButton>
            <FButton variant="ghost">7cav.us <PhArrowSquareOut class="size-4" aria-hidden="true" /></FButton>
        </template>
        <div class="grid grid-cols-[250px_minmax(0,1fr)] items-start gap-5">
            <nav :class="[panel, 'overflow-hidden']" :aria-label="list.label">
                <header class="border-b border-border px-4 py-2.5">
                    <p class="font-semibold">{{ list.label }}</p>
                    <p class="font-mono text-[12px] text-muted-foreground">{{ list.sub }}</p>
                </header>
                <ul class="divide-y divide-border">
                    <li v-for="row in list.rows" :key="row.id">
                        <a href="#" class="relative flex flex-col gap-0.5 px-4 py-2.5 hover:bg-muted/50" :class="row.selected ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''" :aria-current="row.selected ? 'page' : undefined">
                            <span :class="row.selected ? 'font-semibold' : ''">{{ row.name }}</span>
                            <span v-if="row.trooper"><StatusPill :trooper="row.trooper" quiet-clear /></span>
                            <span v-else class="text-[12px] text-muted-foreground">{{ row.note }}</span>
                        </a>
                    </li>
                </ul>
            </nav>

            <div class="min-w-0 space-y-4">
                <FNotice :tone="record.notice.tone" :title="record.notice.title">{{ record.notice.body }}</FNotice>

                <div class="grid grid-cols-2 items-start gap-4">
                    <section :class="[panel, 'col-span-2 px-5 py-4']" aria-labelledby="c-att">
                        <h3 id="c-att" class="mb-3 text-[14px] font-semibold">Attendance, 20 weeks</h3>
                        <p v-if="!record.sp" class="text-muted-foreground">No weeks yet: not placed in a section.</p>
                        <AttendanceStrip v-else :rc="record.rc" :sp="record.sp" :to="record.to" :size="20" />
                    </section>

                    <section :class="[panel, 'px-5 py-4']" aria-labelledby="c-crs">
                        <h3 id="c-crs" class="mb-3 flex items-baseline justify-between text-[14px] font-semibold">Training <span v-if="record.count.total" class="text-[12px] font-normal text-muted-foreground">{{ record.count.qualified }} of {{ record.count.total }} qualified</span></h3>
                        <p v-if="!record.groups.length" class="mb-2 text-muted-foreground">No courses on record.</p>
                        <ul v-if="record.groups.length" class="space-y-1.5">
                            <li v-for="course in courses" :key="course.id" class="flex items-center gap-2.5" :class="statusOf(course.id) === 'none' ? 'text-muted-foreground' : ''">
                                <ReadinessMark :status="statusOf(course.id)" size="sm" />
                                <span class="w-11 font-mono text-[12px]">{{ course.code }}</span>
                                <span class="min-w-0 flex-1 truncate">{{ course.name }}</span>
                                <span class="font-mono text-[12px] text-muted-foreground">{{ awardedOf(course.id) ?? '' }}</span>
                            </li>
                        </ul>
                    </section>

                    <div class="space-y-4">
                        <section :class="[panel, 'px-5 py-4']" aria-labelledby="c-awd">
                            <h3 id="c-awd" class="mb-2 text-[14px] font-semibold">Awards</h3>
                            <p v-if="!record.awards.length" class="text-muted-foreground">No awards on record.</p>
                            <ul v-else class="space-y-1.5">
                                <li v-for="award in record.awards" :key="award.name" class="flex items-baseline justify-between gap-3"><span class="truncate" :title="award.citation ?? undefined">{{ award.name }}</span><span class="font-mono text-[12px] text-muted-foreground">{{ award.awardedAt }}</span></li>
                            </ul>
                        </section>
                        <section :class="[panel, 'px-5 py-4']" aria-labelledby="c-id">
                            <h3 id="c-id" class="mb-2 text-[14px] font-semibold">Record</h3>
                            <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                                <div><dt class="text-[12px] text-muted-foreground">Rank</dt><dd>{{ person.rankFull }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">MOS</dt><dd>{{ person.mos ?? 'None yet' }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Time in service</dt><dd>{{ person.tis }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Time in grade</dt><dd>{{ person.tig }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Milpac ID</dt><dd class="font-mono">{{ person.milpacId }}</dd></div>
                                <div><dt class="text-[12px] text-muted-foreground">Joined</dt><dd>{{ person.joined }}</dd></div>
                            </dl>
                            <p class="mt-3 text-[12px]" :class="record.sync.stale ? 'text-warning' : 'text-muted-foreground'">{{ record.sync.source }}, synced {{ record.sync.at }}</p>
                        </section>
                    </div>

                    <section :class="[panel, 'col-span-2 px-5 py-4']" aria-labelledby="c-rec">
                        <h3 id="c-rec" class="mb-3 flex items-baseline justify-between text-[14px] font-semibold">
                            Service record
                            <span class="flex gap-3 text-[12px] font-normal text-muted-foreground"><span v-for="(item, type) in EVENT" :key="type" class="flex items-center gap-1.5"><span class="size-2 rounded-full" :class="item.dot" aria-hidden="true" />{{ item.label }}</span></span>
                        </h3>
                        <ol class="columns-2 gap-8">
                            <li v-for="(entry, index) in record.timeline" :key="index" class="mb-2.5 flex break-inside-avoid items-start gap-3">
                                <span class="mt-[7px] size-2 shrink-0 rounded-full" :class="EVENT[entry.type].dot" aria-hidden="true" />
                                <span class="w-[68px] shrink-0 font-mono text-[12px] leading-[21px] text-muted-foreground">{{ entry.date }}</span>
                                <span class="min-w-0"><span class="sr-only">{{ EVENT[entry.type].label }}: </span>{{ entry.title }}<span v-if="entry.detail" class="block truncate text-[12px] text-muted-foreground" :title="entry.detail">{{ entry.detail }}</span></span>
                            </li>
                        </ol>
                    </section>
                </div>
            </div>
        </div>
    </AppShell>
</template>
