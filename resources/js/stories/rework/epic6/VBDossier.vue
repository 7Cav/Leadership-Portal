<script setup>
import { computed } from 'vue';
import { PhArrowRight, PhArrowSquareOut, PhCaretDown, PhEnvelopeSimple, PhLockSimple } from '@phosphor-icons/vue';
import ReadinessMark from '@/components/milpac/ReadinessMark.vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { panel } from '../foundation/foundation.js';
import AttendanceStrip from './AttendanceStrip.vue';
import MarkLegend from './MarkLegend.vue';
import { courses, coverage, emptyPlatoon, EVENT, holdersOf, platoon, platoonTroopers, records } from './data.js';

// Epic 6, variant B "Dossier": the Epic 4 trooper page (picked, variant B) carried on down one calm column. It reads
// like a file: who they are in one sentence, what needs the leader, the weeks, then training said in words, awards and
// the service record, and the record facts last. The matrix leads with the gaps: every course as a row, worst coverage
// first, naming who still needs it; the full grid follows for anyone who wants it.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['milpac', 'milpac-new', 'milpac-departed', 'denied', 'matrix', 'matrix-empty'].includes(value) },
});

const record = computed(() => records[props.screen] ?? null);
const person = computed(() => record.value?.person);
const SIGN_BAD = ['Unsigned', 'Will not attend'];

const group = (status) => record.value?.groups.find((item) => item.status === status)?.courses ?? [];
const list = (items) => items.map((item) => item.name).join(' and ');
const trainingLine = computed(() => {
    if (!record.value?.count.total) return null;
    const parts = [`Qualified on ${record.value.count.qualified} of the ${record.value.count.total} courses on record.`];
    if (group('in_progress').length) parts.push(`Working on ${list(group('in_progress'))}.`);
    if (group('required').length) parts.push(`Still needs ${list(group('required'))}.`);

    return parts.join(' ');
});

// The courses, worst coverage first, with who still needs each and who is on it.
const byCourse = [...courses].sort((a, b) => coverage[a.id].percent - coverage[b.id].percent);
const names = (rows) => rows.map((trooper) => `${trooper.rank} ${trooper.name}`).join(', ');
const short = courses.filter((course) => coverage[course.id].percent < 30);
</script>

<template>
    <!-- Out of scope -->
    <AppShell v-if="screen === 'denied'" active="roster" :crumbs="['Roster', 'Trooper']" title="You can't open this record">
        <div class="max-w-[640px]">
            <p class="text-[16px] leading-7">This trooper serves in Bravo Company, which is outside Alpha Company, your command. Their record is open to their own chain of command and to staff with a grant for it.</p>
            <p class="mt-4 flex items-center gap-2 text-muted-foreground"><PhLockSimple class="size-4" aria-hidden="true" />Nothing from their record was sent to your browser.</p>
            <div class="mt-6 flex gap-2"><FButton href="#">Back to roster</FButton><FButton variant="link" href="#">Their public milpac on 7cav.us</FButton></div>
        </div>
    </AppShell>

    <!-- The training-readiness matrix, gaps first -->
    <AppShell v-else-if="screen === 'matrix' || screen === 'matrix-empty'" active="roster" :crumbs="['Roster', 'Alpha Company', screen === 'matrix' ? platoon.label : emptyPlatoon.label, 'Training']" :title="`${screen === 'matrix' ? platoon.label : emptyPlatoon.label} training`">
        <template #description>{{ screen === 'matrix' ? `${platoon.designation} · 18 troopers` : `${emptyPlatoon.designation} · no troopers placed yet` }}</template>
        <template #actions><FButton variant="ghost">{{ screen === 'matrix' ? platoon.label : emptyPlatoon.label }} <PhCaretDown class="size-3.5" aria-hidden="true" /></FButton></template>

        <div class="max-w-[960px]">
            <template v-if="screen === 'matrix-empty'">
                <p class="text-[16px] leading-7">Nobody is placed in {{ emptyPlatoon.label }} yet, so there is nothing to cover. Troopers appear here once the Cav roster places them in its sections.</p>
                <h2 class="mt-8 mb-2 text-[16px] font-semibold">Courses it will be measured on</h2>
                <p class="text-muted-foreground">{{ courses.map((course) => course.name).join(', ') }}.</p>
            </template>
            <template v-else>
                <p class="text-[16px] leading-7">
                    {{ platoon.label }} is short on {{ short.length }} courses:
                    <template v-for="(course, index) in short" :key="course.id"><strong class="font-semibold">{{ course.name }}</strong> ({{ coverage[course.id].qualified ? `${coverage[course.id].qualified} of 18` : 'nobody yet' }}){{ index < short.length - 1 ? ' and ' : '.' }}</template>
                    {{ platoonTroopers.filter((trooper) => Object.values(trooper.statuses).includes('required')).length }} troopers are missing a course their billet needs.
                </p>

                <h2 class="mt-8 mb-2 text-[16px] font-semibold">By course</h2>
                <ul :class="[panel, 'divide-y divide-border']">
                    <li v-for="course in byCourse" :key="course.id" class="grid grid-cols-[220px_170px_minmax(0,1fr)] items-start gap-5 px-5 py-3">
                        <span><span class="font-medium">{{ course.name }}</span> <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ course.code }}</span></span>
                        <span>
                            <span class="flex items-center gap-2">
                                <span class="block h-1.5 w-20 overflow-hidden rounded-full bg-border" aria-hidden="true"><span class="block h-full" :class="coverage[course.id].percent < 30 ? 'bg-destructive' : 'bg-foreground/60'" :style="{ width: `${coverage[course.id].percent}%` }" /></span>
                                <span class="tabular-nums">{{ coverage[course.id].percent }}%</span>
                            </span>
                            <span class="block text-[12px] text-muted-foreground">{{ coverage[course.id].qualified }} of 18 qualified</span>
                        </span>
                        <span class="text-[13px]">
                            <span v-if="holdersOf(course.id, 'required').length" class="block"><span class="text-destructive">Still needs it:</span> {{ names(holdersOf(course.id, 'required')) }}</span>
                            <span v-if="holdersOf(course.id, 'in_progress').length" class="block"><span class="text-info">On it now:</span> {{ names(holdersOf(course.id, 'in_progress')) }}</span>
                            <span v-if="!holdersOf(course.id, 'required').length && !holdersOf(course.id, 'in_progress').length" class="text-muted-foreground">{{ coverage[course.id].qualified ? 'No billet in the platoon is missing it' : 'Nobody holds it and no billet needs it yet' }}</span>
                        </span>
                    </li>
                </ul>

                <div class="mt-10 mb-2 flex items-end justify-between gap-4">
                    <h2 class="text-[16px] font-semibold">Everyone</h2>
                    <MarkLegend />
                </div>
                <div :class="[panel, 'overflow-x-auto']">
                    <table class="w-full text-[14px]" aria-label="Training readiness matrix">
                        <thead>
                            <tr class="border-b border-border">
                                <th scope="col" class="px-5 py-2 text-left text-[12px] font-semibold text-muted-foreground">Trooper</th>
                                <th v-for="course in courses" :key="course.id" scope="col" class="px-2 py-2 text-center font-mono text-[12px] font-semibold text-muted-foreground" :title="course.name">{{ course.code }}<span class="sr-only"> ({{ course.name }})</span></th>
                            </tr>
                        </thead>
                        <tbody v-for="unit in platoon.sections" :key="unit.id">
                            <tr><th scope="rowgroup" :colspan="courses.length + 1" class="px-5 pt-3 pb-1 text-left text-[12px] font-semibold text-muted-foreground">{{ unit.label }}</th></tr>
                            <tr v-for="trooper in unit.troopers" :key="trooper.id" class="hover:bg-muted/40">
                                <th scope="row" class="px-5 py-1.5 text-left font-normal"><a href="#" class="hover:underline">{{ trooper.rank }} {{ trooper.name }}</a></th>
                                <td v-for="course in courses" :key="course.id" class="px-2 py-1.5 text-center"><ReadinessMark :status="trooper.statuses[course.id]" size="sm" /></td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-border">
                                <th scope="row" class="px-5 py-2 text-left text-[13px] font-semibold">Coverage</th>
                                <td v-for="course in courses" :key="course.id" class="px-2 py-2 text-center font-mono text-[12px] tabular-nums" :class="coverage[course.id].percent < 30 ? 'font-semibold text-destructive' : 'text-muted-foreground'">{{ coverage[course.id].percent }}%</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="mt-3 text-[12px] text-muted-foreground">Coverage is the share of the 18 troopers who hold each course. A plain ratio for spotting bottlenecks, not a reported figure.</p>
            </template>
        </div>
    </AppShell>

    <!-- The trooper's page -->
    <AppShell v-else active="roster" :crumbs="['Roster', person.unit ? '1st Platoon' : 'Unplaced', person.displayName]" :title="person.displayName">
        <template #description>{{ person.billet ?? 'No billet yet' }}{{ person.unit ? `, ${person.unit}` : ', not placed in a unit yet' }}</template>
        <template #actions>
            <FButton v-if="record.makeup"><PhEnvelopeSimple class="size-4" aria-hidden="true" />Send make-up PM</FButton>
            <FButton>Open milpac <PhArrowSquareOut class="size-4" aria-hidden="true" /></FButton>
        </template>

        <div class="max-w-[880px]">
            <p class="mb-5 text-[16px] leading-7">
                {{ person.rankFull }}{{ person.mos ? `, ${person.mos}` : '' }}. Joined {{ person.joined }} ({{ person.tis.toLowerCase() }}){{ person.promoted ? `, in grade since ${person.promoted} (${person.tig})` : '' }}.
                <template v-if="person.left"> Left the 7th Cavalry {{ person.left }}.</template>
            </p>

            <FNotice :tone="record.notice.tone" :title="record.notice.title" class="mb-6">{{ record.notice.body }}</FNotice>

            <template v-if="record.sp">
                <h2 class="mb-2 text-[16px] font-semibold">Last 20 weeks</h2>
                <div :class="[panel, 'px-5 py-4']"><AttendanceStrip :rc="record.rc" :sp="record.sp" :to="record.to" /></div>

                <div class="mt-8 mb-2 flex items-baseline justify-between gap-4">
                    <h2 class="text-[16px] font-semibold">{{ person.left ? 'Last weeks served' : 'Last 8 weeks' }}</h2>
                    <a v-if="record.actions.length" href="#" class="inline-flex items-center gap-1 text-[13px] underline underline-offset-2">Open in roll call <PhArrowRight class="size-3.5" aria-hidden="true" /></a>
                </div>
                <ul :class="[panel, 'divide-y divide-border']">
                    <li v-for="row in record.weeks" :key="row.week" class="grid grid-cols-[110px_160px_180px_minmax(0,1fr)] items-center px-5 py-2.5">
                        <span class="font-mono text-[13px]">{{ row.week }}</span>
                        <span :class="SIGN_BAD.includes(row.rc) ? 'text-destructive' : ''">{{ row.rc }}</span>
                        <span :class="row.sp === 'Not attended' ? 'font-semibold text-destructive' : row.sp === 'Not marked yet' ? 'text-muted-foreground' : ''">{{ row.sp }}</span>
                        <span class="text-[12px] text-muted-foreground">{{ row.source ?? '' }}</span>
                    </li>
                </ul>
            </template>

            <div class="mt-8 mb-2 flex items-baseline justify-between gap-4">
                <h2 class="text-[16px] font-semibold">Training</h2>
                <a v-if="record.actions.length" href="#" class="inline-flex items-center gap-1 text-[13px] underline underline-offset-2">1st Platoon training <PhArrowRight class="size-3.5" aria-hidden="true" /></a>
            </div>
            <p v-if="!trainingLine" class="text-muted-foreground">No courses on record.</p>
            <template v-else>
                <p class="mb-3">{{ trainingLine }}</p>
                <ul :class="[panel, 'divide-y divide-border']">
                    <template v-for="item in record.groups" :key="item.status">
                        <li v-for="course in item.courses" :key="course.id" class="grid grid-cols-[minmax(0,1fr)_150px_90px] items-center px-5 py-2.5">
                            <span>{{ course.name }} <span class="ml-1 font-mono text-[12px] text-muted-foreground">{{ course.code }}</span></span>
                            <span class="flex items-center gap-2 text-[13px]" :class="item.status === 'required' ? 'text-destructive' : item.status === 'in_progress' ? 'text-info' : ''"><ReadinessMark :status="item.status" size="sm" decorative />{{ item.label }}</span>
                            <span class="text-right font-mono text-[12px] text-muted-foreground">{{ course.awardedAt ?? '' }}</span>
                        </li>
                    </template>
                </ul>
            </template>

            <h2 class="mt-8 mb-2 text-[16px] font-semibold">Awards</h2>
            <p v-if="!record.awards.length" class="text-muted-foreground">No awards on record.</p>
            <ul v-else :class="[panel, 'divide-y divide-border']">
                <li v-for="award in record.awards" :key="award.name" class="grid grid-cols-[minmax(0,1fr)_90px] items-baseline gap-4 px-5 py-2.5">
                    <span>{{ award.name }}<span v-if="award.citation" class="block text-[12px] text-muted-foreground">{{ award.citation }}</span></span>
                    <span class="text-right font-mono text-[12px] text-muted-foreground">{{ award.awardedAt }}</span>
                </li>
            </ul>

            <div class="mt-8 mb-3 flex items-baseline justify-between gap-4">
                <h2 class="text-[16px] font-semibold">Service record</h2>
                <ul class="flex gap-4 text-[12px] text-muted-foreground">
                    <li v-for="(item, type) in EVENT" :key="type" class="flex items-center gap-1.5"><span class="size-2 rounded-full" :class="item.dot" aria-hidden="true" />{{ item.label }}</li>
                </ul>
            </div>
            <ol class="relative ml-[104px] border-l border-border">
                <li v-for="(entry, index) in record.timeline" :key="index" class="relative pb-4 pl-5 last:pb-0">
                    <time class="absolute top-0 -left-[104px] w-[88px] text-right font-mono text-[12px] leading-[21px] text-muted-foreground">{{ entry.date }}</time>
                    <span class="absolute top-[6px] -left-[5px] size-[9px] rounded-full ring-2 ring-background" :class="EVENT[entry.type].dot" aria-hidden="true" />
                    <p><span class="sr-only">{{ EVENT[entry.type].label }}: </span>{{ entry.title }}</p>
                    <p v-if="entry.detail" class="text-[12px] text-muted-foreground">{{ entry.detail }}</p>
                </li>
            </ol>

            <dl class="mt-10 grid grid-cols-[1fr_1fr_1fr_1.6fr] gap-6 border-t border-border pt-5">
                <div><dt class="text-[12px] text-muted-foreground">Milpac ID</dt><dd class="font-mono">{{ person.milpacId }}</dd></div>
                <div><dt class="text-[12px] text-muted-foreground">Joined 7Cav</dt><dd>{{ person.joined }}</dd></div>
                <div><dt class="text-[12px] text-muted-foreground">Time in grade</dt><dd>{{ person.tig }}</dd></div>
                <div><dt class="text-[12px] text-muted-foreground">Source</dt><dd :class="record.sync.stale ? 'text-warning' : ''">{{ record.sync.source }}, synced {{ record.sync.at }}</dd></div>
            </dl>
        </div>
    </AppShell>
</template>
