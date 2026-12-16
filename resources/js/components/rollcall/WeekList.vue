<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhMagnifyingGlass, PhUsersThree } from '@phosphor-icons/vue';
import EmptyState from '@/components/EmptyState.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { forumDate, zuluTime } from '@/lib/forumDate';
import { STAGES } from '@/lib/rollcall';

// The roll call's week list (Story 10.12, the picked Epic 3 "C list"): a rail of weeks on the left, each saying what
// is left to do, and the week's sections on the right, grouped by platoon, with their practice, how many signed and
// are marked at SP, and the stage the week is at. Each row opens that section's roll call for the week. "New roll call"
// sits in the page head, as in the story (Story 10.12 story match).
const props = defineProps({
    // `[{ id, designation, name, platoon, label, progress, practiceAt, signed: [n, m] | null, marked, stage }]`.
    sections: { type: Array, required: true },
    // The week shown, as the page has it.
    week: { type: Object, required: true },
    // `[{ date, needs, current }]`, newest first.
    rail: { type: Array, default: () => [] },
});


// The story has no search: it shows only for a scope too long to scan (a battalion's staff), above the table.
const SEARCH_FROM = 13;
const searchable = computed(() => props.sections.length >= SEARCH_FROM);
const search = ref('');
// A section nobody is on, with nothing started for the week (`empty`, 11DEC26), is folded away under the list: a
// regiment has dozens of them and they owe nothing. A search still finds one.
const showEmpty = ref(false);
const emptyCount = computed(() => props.sections.filter((s) => s.empty).length);
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    if (q) return props.sections.filter((s) => `${s.designation} ${s.name} ${s.label ?? ''} ${s.platoon ?? ''} ${s.company ?? ''}`.toLowerCase().includes(q));

    return showEmpty.value ? props.sections : props.sections.filter((s) => !s.empty);
});
// Grouped by platoon. Across several companies, each platoon is headed by its company the first time that company comes up
// (11DEC26): platoon names repeat across companies ("1st Platoon 1/A/1-7", "1st Platoon 1/B/1-7").
const groups = computed(() => {
    const byPlatoon = new Map();
    for (const section of shown.value) {
        const key = section.platoon ?? 'No platoon';
        if (!byPlatoon.has(key)) byPlatoon.set(key, { name: section.platoonName ?? null, company: section.company ?? null, companyName: section.companyName ?? null, rows: [] });
        byPlatoon.get(key).rows.push(section);
    }

    // A company's own list is the story's, with no company heading: only a wider scope gets them.
    const several = new Set([...byPlatoon.values()].map((group) => group.company)).size > 1;
    let company = null;

    return [...byPlatoon].map(([platoon, group]) => {
        const opens = several && group.company !== null && group.company !== company;
        company = group.company;

        return { platoon, ...group, opensCompany: opens };
    });
});

// Whether any company heading shows, so the platoon headings sit one level under it.
const hasCompanyHeadings = computed(() => groups.value.some((group) => group.opensCompany));

// The links name their week unless it is the running one the bare URL opens.
const bareWeek = computed(() => (props.week.reporting ?? props.week.current) === props.week.current);
const weekParam = (date) => (date === props.week.current && bareWeek.value ? '' : `week=${date}`);
const sectionHref = (section) => {
    const param = weekParam(props.week.date);

    return `/rollcall/${section.id}${param ? `?${param}` : ''}`;
};
const railHref = (date) => {
    const param = weekParam(date);

    return `/rollcall?pick=1${param ? `&${param}` : ''}`;
};
// "This week", else the week by its first day ("28NOV26"), with its days under it, as in the story (Story 10.12 story match).
const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const DAY_MS = 86_400_000;
const railLabel = (item) => (item.current ? 'This week' : forumDate(`${item.date}T00:00:00Z`));
const railRange = (date) => {
    const start = Date.parse(`${date}T00:00:00Z`);

    return `Sat ${forumDate(start).slice(0, 5)} to Fri ${forumDate(start + 6 * DAY_MS).slice(0, 5)}`;
};
// The rail keeps the week shown even when it is older than the rail's five, and leads on to the week before its last.
const railItems = computed(() => (!props.rail.length || props.rail.some((item) => item.date === props.week.date) ? props.rail : [...props.rail, { date: props.week.date, needs: null, current: false }]));
const older = computed(() => {
    if (props.rail.length < 5) return null;
    const last = railItems.value.at(-1).date;

    return new Date(Date.parse(`${last}T00:00:00Z`) - 7 * DAY_MS).toISOString().slice(0, 10);
});
const railNote = (item) => {
    if (item.needs === null || item.needs === undefined) return { text: '', tone: null };
    if (!item.needs) return { text: 'All closed', tone: null };
    if (item.current) return { text: `${item.needs} need action`, tone: 'warn' };
    // A past week still inside its reporting Saturday is due, not late (Story 10.12 review findings).
    if (item.overdue === false) return { text: `${item.needs} to close`, tone: 'warn' };

    return { text: `${item.needs} not closed`, tone: 'bad' };
};

// The practice as the story writes it, day, date and Zulu time, in the portal's date style: "Sat 05DEC26 20 00Z".
const practiceLabel = (at) => (at ? `${WEEKDAYS[new Date(at).getUTCDay()]} ${forumDate(at)} ${zuluTime(at)}` : null);
const bar = (pair) => (pair && pair[1] ? Math.round((pair[0] / pair[1]) * 100) : 0);
const COLS = 'md:grid-cols-[minmax(0,1.4fr)_minmax(0,0.8fr)_7rem_7rem_11rem] md:items-center md:gap-4';
// Below md a row is a small card instead of a table row scrolling sideways (the Signed, SP and Stage columns sat off the
// right edge of a phone, 13DEC26): the section and its stage on top, the practice under it, then Signed and SP marked.
const PHONE_ROW = 'grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1.5';
</script>

<template>
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-[240px_minmax(0,1fr)]" data-testid="week-list">
        <nav v-if="rail.length" class="self-start rounded-md border border-border bg-card" aria-label="Weeks" data-testid="week-rail">
            <ul class="py-1">
                <li v-for="item in railItems" :key="item.date">
                    <Link
                        :href="railHref(item.date)"
                        class="relative block px-4 py-2.5 hover:bg-muted/60"
                        :class="item.date === week.date && 'bg-muted before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-r before:bg-primary'"
                        :aria-current="item.date === week.date ? 'page' : undefined"
                        :data-week="item.date"
                    >
                        <span class="flex items-center justify-between gap-2">
                            <span class="whitespace-nowrap" :class="item.date === week.date && 'font-semibold'">{{ railLabel(item) }}</span>
                            <span
                                class="text-caption whitespace-nowrap"
                                :class="railNote(item).tone === 'bad' ? 'text-destructive' : railNote(item).tone === 'warn' ? 'text-warning' : 'text-muted-foreground'"
                                data-testid="rail-note"
                                >{{ railNote(item).text }}</span
                            >
                        </span>
                        <span class="block truncate text-caption text-muted-foreground" data-testid="rail-range">{{ railRange(item.date) }}</span>
                    </Link>
                </li>
            </ul>
            <Link v-if="older" :href="railHref(older)" class="block border-t border-border px-4 py-2 text-caption text-muted-foreground hover:bg-muted/60 hover:text-foreground" data-testid="rail-older">Earlier weeks</Link>
        </nav>

        <div class="min-w-0">
            <div v-if="searchable" class="mb-3 flex flex-wrap items-center gap-2">
                <label class="relative w-full max-w-xs">
                    <span class="sr-only">Find a section</span>
                    <PhMagnifyingGlass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Find a section"
                        class="h-8 w-full rounded-md border border-input bg-card pr-2.5 pl-8 text-compact outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                        data-testid="section-search"
                    />
                </label>
            </div>

            <EmptyState v-if="!sections.length" :icon="PhUsersThree" title="No sections in your scope" class="py-12">
                Roll calls are kept per section. Once you lead a section, or hold a grant over one, it is listed here.
            </EmptyState>
            <div v-else class="overflow-x-auto rounded-md border border-border bg-card">
                <div class="md:min-w-[44rem]">
                    <div :class="[COLS, 'hidden border-b border-border bg-muted px-4 py-2.5 text-caption font-semibold text-muted-foreground md:grid']" aria-hidden="true">
                        <span>Section</span><span>Practice</span><span>Signed</span><span>SP marked</span><span>Stage</span>
                    </div>
                    <p v-if="!groups.length" class="px-4 py-6 text-center text-compact text-muted-foreground" data-testid="search-empty">
                        {{ search.trim() ? 'No section in your scope matches.' : 'Nobody is on any section in your scope this week.' }}
                    </p>
                    <!-- Each platoon stands apart (live review 11DEC26): a band of page background between platoons, and a tinted
                         heading, so the last section of one platoon never runs into the next platoon's heading. -->
                    <section v-for="group in groups" :key="group.platoon" :aria-label="group.name ?? group.platoon" class="border-t-8 border-background first-of-type:border-t-0" data-testid="platoon-group">
                        <!-- Headings follow the page's h1: companies h2, platoons under them h3 (h2 with no company above). -->
                        <h2 v-if="group.opensCompany" class="border-b border-border bg-muted px-4 pt-3 pb-2 text-body font-semibold" data-testid="company-heading">
                            <template v-if="group.companyName && group.companyName !== group.company">{{ group.companyName }} <span class="ml-1 font-mono text-caption font-normal text-muted-foreground">{{ group.company }}</span></template>
                            <template v-else>{{ group.company }}</template>
                        </h2>
                        <!-- The platoon by name, its callsign beside it in grey (Story 10.12 review findings). -->
                        <component :is="hasCompanyHeadings ? 'h3' : 'h2'" class="border-b border-border bg-muted/40 px-4 pt-3 pb-2 text-compact font-semibold" data-testid="platoon-heading">
                            <template v-if="group.name && group.name !== group.platoon">{{ group.name }} <span class="ml-1 font-mono font-normal text-muted-foreground">{{ group.platoon }}</span></template>
                            <span v-else class="text-muted-foreground">{{ group.platoon }}</span>
                        </component>
                        <Link
                            v-for="section in group.rows"
                            :key="section.id"
                            :href="sectionHref(section)"
                            :class="[PHONE_ROW, COLS, 'border-b border-border px-4 py-3 last:border-b-0 hover:bg-muted/50 md:py-2.5']"
                            :data-section="section.id"
                        >
                            <span class="order-1 col-span-2 min-w-0 md:order-none md:col-span-1">
                                <span class="font-medium">{{ section.name }}</span>
                                <span class="ml-2 font-mono text-caption text-muted-foreground max-md:whitespace-nowrap">{{ section.designation }}</span>
                                <span v-if="section.label" class="ml-2 rounded-sm border border-border px-1 text-micro font-semibold tracking-wide text-muted-foreground">{{ section.label }}</span>
                                <span v-if="section.leader" class="block truncate text-caption text-muted-foreground" data-testid="list-leader">{{ section.leader }}</span>
                            </span>
                            <span
                                class="order-3 col-span-3 tabular-nums max-md:text-caption md:order-none md:col-span-1"
                                :class="!section.practiceAt && 'text-muted-foreground max-md:hidden'"
                                data-testid="list-practice"
                                >{{ practiceLabel(section.practiceAt) ?? '–' }}</span
                            >
                            <!-- On a phone each figure names itself (the header row is hidden there), from a data attribute so the text
                                 stays the figure alone. -->
                            <span
                                v-for="(pair, index) in [section.signed, section.marked]"
                                :key="index"
                                class="order-4 flex items-center gap-2 text-caption whitespace-nowrap tabular-nums max-md:before:text-muted-foreground max-md:before:content-[attr(data-label)] md:order-none"
                                :class="index && 'max-md:col-span-2'"
                                :data-label="index ? 'SP' : 'Signed'"
                                :data-testid="index ? 'list-marked' : 'list-signed'"
                            >
                                <template v-if="pair">
                                    <span class="h-1.5 w-12 shrink-0 overflow-hidden rounded-full bg-muted max-md:hidden" aria-hidden="true"><span class="block h-full bg-foreground/60" :style="{ width: `${bar(pair)}%` }" /></span>{{ pair[0] }}/{{ pair[1] }}
                                </template>
                                <span v-else class="text-muted-foreground">–</span>
                            </span>
                            <span class="order-2 justify-self-end md:order-none md:justify-self-auto">
                                <StatusLabel v-if="STAGES[section.stage]" :tone="STAGES[section.stage].tone" :data-stage="section.stage" testid="stage">{{ STAGES[section.stage].label }}</StatusLabel>
                                <StatusLabel
                                    v-if="section.progress?.postFlagged && section.stage !== 'closed'"
                                    tone="warn"
                                    class="ml-1"
                                    hint="The roll call post in the linked thread needs a look: open the roll call to see why"
                                    data-testid="post-flagged"
                                    >Check the thread</StatusLabel
                                >
                            </span>
                        </Link>
                    </section>
                    <button
                        v-if="emptyCount && !search.trim()"
                        type="button"
                        class="w-full border-t border-border px-4 py-2.5 text-left text-caption text-muted-foreground hover:bg-muted/50 hover:text-foreground"
                        :aria-expanded="showEmpty"
                        data-testid="toggle-empty"
                        @click="showEmpty = !showEmpty"
                    >
                        {{ showEmpty ? 'Hide the empty sections' : `Show ${emptyCount} empty ${emptyCount === 1 ? 'section' : 'sections'}` }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
