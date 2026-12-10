<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { PhArrowSquareOut, PhArrowsClockwise, PhCheckCircle, PhCloudArrowDown, PhWarning } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import EmptyState from '@/components/EmptyState.vue';
import LoaSyncNote from '@/components/LoaSyncNote.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import Pagination from '@/components/patterns/Pagination.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { forumDate, forumDateTime, zuluTime } from '@/lib/forumDate';
import { onHttpException } from '@/lib/httpError';

// Administration › Roster sync (Story 10.8, the picked rework/epic2 Variant C sync screen and the Epic 4 LOA review):
// the runs the portal records in `sync_runs`, newest first on the left, and the picked one on the right. Two tabs: the
// roster (whole-roster and unit syncs, with the placements each run wrote) and the forum LOA threads (with the threads a
// run could not read and the leave posts kept for review). Everything here is read from the server; nothing is derived.
const props = defineProps({
    tab: { type: String, required: true },
    // `{ data: [run], page, lastPage, total }`; each run as `RosterSyncController::runRow()`.
    runs: { type: Object, required: true },
    // The picked run, plus `changes` (roster tab) or `loa` (`LoaSyncProblems::of()`, LOA tab); null with no runs yet.
    selected: { type: Object, default: null },
    // `{ roster: RosterSyncState, loa: LoaSyncState }`.
    sync: { type: Object, required: true },
    // LOA tab: `{ rows, total }`, the leave posts kept for review now.
    review: { type: Object, default: null },
    // `{ at, by }` of the last org import, from the audit log.
    lastImport: { type: Object, default: null },
    // The report of an import run a moment ago (the session's flash), null otherwise.
    importResult: { type: Object, default: null },
});

const page = usePage();
const forumBase = computed(() => String(page.props.forum?.baseUrl ?? '').replace(/\/+$/, ''));
const threadHref = (id) => (id && /^https?:\/\/[^/\s]+/i.test(forumBase.value) ? `${forumBase.value}/threads/${id}/` : null);

const STATUS = {
    success: { label: 'Succeeded', tone: 'good' },
    partial: { label: 'Partial', tone: 'warn' },
    failure: { label: 'Failed', tone: 'bad' },
    in_progress: { label: 'Running', tone: 'info' },
};
const status = (run) => STATUS[run.status] ?? { label: run.status, tone: 'neutral' };
const TRIGGER = { schedule: 'the schedule', admin: 'an Admin', leader: 'a unit leader' };

const at = (iso) => (iso ? `${forumDateTime(iso)}Z` : '');
const plural = (n, one, many = `${one}s`) => `${n.toLocaleString('en-US')} ${n === 1 ? one : many}`;
const changed = (run) => run.inserted + run.updated + run.inactivated;
function duration(seconds) {
    if (seconds === null) return null;

    return seconds < 120 ? `${seconds} s` : `${Math.round(seconds / 60)} min`;
}

function startedBy(run) {
    const who = run.by ? `${run.by}${run.trigger === 'leader' ? ', unit leader' : ''}` : TRIGGER[run.trigger];

    return run.unit ? `${who}, for ${run.unit}` : who;
}

// The list's second line: how much it changed, or why it did not finish.
function listNote(run) {
    if (run.status === 'in_progress') return 'Still running';
    if (run.status === 'failure') return run.error ? run.error.split('\n')[0] : 'Failed';
    if (props.tab === 'loa') return `${run.inserted} new · ${run.updated} updated · ${run.needsReview} in review`;

    return plural(changed(run), 'change');
}

// The picked run's summary line, from its record.
const summary = computed(() => {
    const run = props.selected;
    if (!run) return '';
    const took = duration(run.seconds);
    const head = run.status === 'in_progress' ? 'Running' : `${status(run).label}${took ? ` in ${took}` : ''}`;
    if (props.tab === 'loa') return `${head} · ${run.inserted} new · ${run.updated} updated · ${run.needsReview} in review · started by ${startedBy(run)}`;

    return `${head} · ${plural(run.inserted, 'trooper')} added, ${run.updated} updated, ${run.inactivated} left · started by ${startedBy(run)}`;
});

const CHANGE = {
    joined: { label: 'Joined', tone: 'info' },
    moved: { label: 'Moved', tone: 'neutral' },
    left: { label: 'Left', tone: 'neutral' },
};
const changeText = (change) => (change.kind === 'moved' ? `${change.from} to ${change.to}` : change.kind === 'joined' ? `Placed in ${change.to}` : `No longer in ${change.from}`);

// ── Navigation: a visit, since another tab, page or run is other data ─────────────────────────────────────────────
const href = (query) => {
    const params = new URLSearchParams(Object.entries(query).filter(([, value]) => value !== null && value !== undefined && value !== 'roster'));
    const search = params.toString();

    return `/settings/roster-sync${search ? `?${search}` : ''}`;
};
const tabModel = computed({
    get: () => props.tab,
    set: (value) => router.get(href({ tab: value })),
});
const listPage = ref(props.runs.page);
watch(
    () => props.runs.page,
    (value) => (listPage.value = value),
);
watch(listPage, (value) => {
    if (value !== props.runs.page) router.get(href({ tab: props.tab, page: value }), {}, { preserveScroll: true });
});

// ── Actions ───────────────────────────────────────────────────────────────────────────────────────────────────────
const syncing = ref(false);
function syncNow() {
    syncing.value = true;
    router.post(
        '/settings/roster-sync',
        {},
        {
            preserveScroll: true,
            onSuccess: () => toast.success('Roster sync started', { description: 'Reload in a minute to see the run.' }),
            onHttpException: (response) => {
                toast.error('Could not start the roster sync', {
                    description:
                        response.status === 409
                            ? 'A roster sync is already queued or running. Reload in a minute to see it.'
                            : response.status === 429
                              ? 'Too many requests; wait a few minutes and try again.'
                              : response.status === 419
                                ? 'Your session expired; reload the page and try again.'
                                : response.status === 403
                                  ? 'Only an Admin can start a roster sync.'
                                  : `(error ${response.status}). Try again.`,
                });

                return false;
            },
            onFinish: () => (syncing.value = false),
        },
    );
}

const importing = ref(false);
const importError = ref(null);
const reportOpen = ref(false);
function runImport() {
    importError.value = null;
    importing.value = true;
    router.post(
        '/settings/org-structure/import',
        {},
        {
            preserveScroll: true,
            onSuccess: () => (reportOpen.value = props.importResult !== null),
            onError: (errors) => (importError.value = errors.import ?? Object.values(errors)[0] ?? 'The import did not run. Try again.'),
            onHttpException: onHttpException('The import did not run', (message) => (importError.value = message)),
            onFinish: () => (importing.value = false),
        },
    );
}

const rosterState = computed(() => props.sync.roster);
const lastGood = computed(() => (rosterState.value.lastSuccessAt ? `${forumDate(rosterState.value.lastSuccessAt)} ${zuluTime(new Date(rosterState.value.lastSuccessAt))}` : 'never'));
</script>

<template>
    <Head title="Roster sync · 7Cav Leadership Portal" />

    <PageHeader title="Roster sync" :crumbs="[{ label: 'Administration' }, { label: 'Roster sync' }]">
        <template #meta>
            <template v-if="tab === 'loa'">Forum LOA threads, every hour · last good {{ sync.loa.lastSyncedAt ? at(sync.loa.lastSyncedAt) : 'never' }}</template>
            <template v-else>
                The portal copies the Cav roster every hour. The forum stays the record; nothing is written back. Last good copy
                <span :class="rosterState.stale && 'font-semibold text-warning'" data-testid="sync-last-good">{{ lastGood }}</span>.
            </template>
        </template>
        <template v-if="tab === 'roster'" #actions>
            <Button :disabled="importing" data-testid="import-from-cav" @click="runImport"><PhCloudArrowDown />{{ importing ? 'Importing' : 'Import org structure' }}</Button>
            <Button variant="primary" :disabled="syncing" data-testid="roster-sync-now" @click="syncNow">
                <PhArrowsClockwise :class="syncing && 'motion-safe:animate-spin'" />{{ syncing ? 'Starting sync' : 'Sync now' }}
            </Button>
        </template>
        <template v-if="importError && tab === 'roster'" #notice>
            <Notice tone="critical" data-testid="import-error">{{ importError }}</Notice>
        </template>
        <template #tabs>
            <Tabs v-model="tabModel">
                <TabsList aria-label="Sync">
                    <TabsTrigger value="roster" data-testid="tab-roster">Roster</TabsTrigger>
                    <TabsTrigger value="loa" data-testid="tab-loa">LOA threads</TabsTrigger>
                </TabsList>
            </Tabs>
        </template>
    </PageHeader>

    <section v-if="!runs.total" class="rounded-md border border-border bg-card py-14" data-testid="no-runs">
        <EmptyState :icon="PhArrowsClockwise" :title="tab === 'loa' ? 'No LOA sync has run yet' : 'No roster sync has run yet'">
            Runs show up here once the schedule or someone starts one.
        </EmptyState>
    </section>

    <div v-else class="grid items-start gap-6 lg:grid-cols-[340px_minmax(0,1fr)]">
        <nav class="overflow-clip rounded-md border border-border bg-card" aria-labelledby="runs-title" data-testid="runs">
            <h2 id="runs-title" class="border-b border-border px-4 py-3 text-[14px] font-semibold">Runs</h2>
            <ul>
                <li v-for="run in runs.data" :key="run.id">
                    <Link
                        :href="href({ tab, page: runs.page > 1 ? runs.page : null, run: run.id })"
                        preserve-scroll
                        class="relative flex items-center gap-3 border-b border-border px-4 py-2.5 text-[14px] last:border-b-0"
                        :class="run.id === selected?.id ? 'bg-muted before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-r before:bg-primary' : 'hover:bg-muted/50'"
                        :aria-current="run.id === selected?.id ? 'true' : undefined"
                        :data-testid="`run-${run.id}`"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block font-mono text-[13px]">{{ at(run.startedAt) }}</span>
                            <span class="block truncate text-[12px] text-muted-foreground">{{ startedBy(run) }} · {{ listNote(run) }}</span>
                        </span>
                        <StatusLabel :tone="status(run).tone">{{ status(run).label }}</StatusLabel>
                    </Link>
                </li>
            </ul>
            <Pagination v-if="runs.lastPage > 1" v-model:page="listPage" :per-page="20" :sizes="[20]" :total="runs.total" />
        </nav>

        <section v-if="selected" class="min-w-0" aria-labelledby="run-title" data-testid="run-detail">
            <h2 id="run-title" class="text-[16px] font-semibold">{{ at(selected.startedAt) }}</h2>
            <p class="text-[14px] text-muted-foreground" data-testid="run-summary">{{ summary }}</p>

            <Notice v-if="selected.status === 'failure' && selected.error" tone="critical" :title="selected.internal ? 'The portal broke while syncing' : 'The run stopped'" class="mt-4" data-testid="run-error">
                {{ selected.error }}
            </Notice>
            <Notice v-else-if="selected.status === 'partial' && selected.error && tab === 'roster'" tone="warning" :title="`${plural(selected.errored, 'row')} skipped`" class="mt-4" data-testid="run-error">
                {{ selected.error }}
            </Notice>

            <!-- Roster: what the run moved. -->
            <template v-if="tab === 'roster'">
                <div class="mt-4 overflow-x-auto rounded-md border border-border bg-card">
                    <table class="w-full text-[14px]" data-testid="run-changes">
                        <thead>
                            <tr class="border-b border-border text-left text-[12px] text-muted-foreground">
                                <th scope="col" class="h-9 w-24 px-3 font-medium">Change</th>
                                <th scope="col" class="h-9 px-3 font-medium">What</th>
                                <th scope="col" class="h-9 px-3 font-medium">Trooper</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(change, index) in selected.changes" :key="index" class="border-b border-border/60 last:border-0">
                                <td class="px-3 py-2"><StatusLabel :tone="CHANGE[change.kind].tone">{{ CHANGE[change.kind].label }}</StatusLabel></td>
                                <td class="px-3 py-2">{{ changeText(change) }}</td>
                                <td class="px-3 py-2"><Link :href="`/troopers/${change.trooperId}`" class="hover:underline">{{ change.trooper }}</Link></td>
                            </tr>
                            <tr v-if="!selected.changes?.length">
                                <td colspan="3" class="px-3 py-8 text-center text-muted-foreground" data-testid="no-changes">
                                    {{ selected.status === 'failure' ? 'The run stopped before it changed anything.' : 'This run moved nobody between units.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-[12px] text-muted-foreground">Lists the moves between units the run wrote. Rank and billet changes are kept on each trooper, not per run.</p>
            </template>

            <!-- LOA threads: what the run could not read, and the posts kept for review now. -->
            <template v-else>
                <div v-if="selected.loa?.problems.length" class="mt-4 rounded-md border border-border bg-card" data-testid="loa-unread">
                    <h3 class="border-b border-border px-4 py-2.5 text-[14px] font-semibold">Threads this run could not read</h3>
                    <ul class="divide-y divide-border text-[14px]">
                        <li v-for="problem in selected.loa.problems" :key="problem.text" class="flex items-center gap-4 px-4 py-2">
                            <span class="min-w-0 flex-1">{{ problem.text }}</span>
                            <a v-if="threadHref(problem.threadId)" :href="threadHref(problem.threadId)" target="_blank" rel="noopener noreferrer" class="inline-flex shrink-0 items-center gap-1 text-[13px] underline underline-offset-2">
                                Thread <PhArrowSquareOut class="size-3.5" aria-hidden="true" />
                            </a>
                        </li>
                    </ul>
                    <p v-if="selected.loa.unread > selected.loa.problems.length" class="border-t border-border px-4 py-2 text-[12px] text-muted-foreground">{{ selected.loa.unread - selected.loa.problems.length }} more not listed.</p>
                </div>
            </template>
        </section>
    </div>

    <!-- LOA: the posts kept for review, whichever run read them. -->
    <section v-if="tab === 'loa' && review" class="mt-6 rounded-md border border-border bg-card" aria-labelledby="review-title" data-testid="loa-review">
        <header class="border-b border-border px-4 py-3">
            <h2 id="review-title" class="flex items-center gap-2 text-[14px] font-semibold">
                <PhWarning v-if="review.total" class="size-4 text-warning" weight="fill" aria-hidden="true" />Not read, kept for review
                <span class="font-normal text-muted-foreground tabular-nums">{{ review.total }}</span>
            </h2>
            <p class="mt-0.5 text-[12px] text-muted-foreground">LOAs are never guessed and never counted as absence. A thread fixed on the forum is read on the next run.</p>
        </header>
        <EmptyState v-if="!review.rows.length" :icon="PhCheckCircle" title="Nothing kept for review" class="py-10" data-testid="review-none">Every leave post the sync found could be read.</EmptyState>
        <ul v-else class="divide-y divide-border text-[14px]">
            <li v-for="row in review.rows" :key="row.id" class="grid grid-cols-1 items-center gap-2 px-4 py-2.5 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)_auto] sm:gap-4" data-testid="review-row">
                <span>
                    <span class="font-medium">{{ row.trooper }}</span>
                    <span class="block font-mono text-[12px] text-muted-foreground">{{ [row.unit, row.type].filter(Boolean).join(' · ') }}</span>
                </span>
                <span>
                    <span v-if="row.raw" class="font-mono text-[13px]">{{ row.raw }}</span>
                    <span class="block text-[12px] text-muted-foreground">{{ row.why ?? 'The dates could not be read' }}</span>
                </span>
                <a v-if="threadHref(row.threadId)" :href="threadHref(row.threadId)" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-[13px] underline underline-offset-2">
                    Thread <PhArrowSquareOut class="size-3.5" aria-hidden="true" />
                </a>
            </li>
        </ul>
        <p v-if="review.total > review.rows.length" class="border-t border-border px-4 py-2 text-[12px] text-muted-foreground">{{ review.total - review.rows.length }} more not listed.</p>
    </section>
    <LoaSyncNote v-if="tab === 'loa'" :sync="sync.loa" class="mt-4" />

    <!-- The last org import, and the full report of one run a moment ago. -->
    <p v-if="tab === 'roster'" class="mt-6 text-[14px] text-muted-foreground" data-testid="last-import">
        <template v-if="lastImport">Last org import {{ at(lastImport.at) }}<template v-if="lastImport.by"> by {{ lastImport.by }}</template>.</template>
        <template v-else>The org structure has not been imported from the Cav roster yet.</template>
        <button v-if="importResult" type="button" class="ml-1 text-foreground underline underline-offset-2" data-testid="open-import-report" @click="reportOpen = true">Open import report</button>
    </p>

    <Dialog v-if="importResult" v-model:open="reportOpen">
        <DialogContent class="sm:max-w-lg" data-testid="import-report">
            <DialogTitle>Import report</DialogTitle>
            <DialogDescription>What the import from the Cav roster just did.</DialogDescription>
            <ul class="space-y-1.5 text-[14px]">
                <li>{{ plural(importResult.unitsCreated, 'node') }} and {{ plural(importResult.mappingsCreated, 'placement mapping') }} created.</li>
                <li v-if="importResult.mappingsRepointed">{{ plural(importResult.mappingsRepointed, 'mapping') }} moved to the unit the Cav now lists.</li>
                <li v-if="importResult.mappingsDiffering">
                    {{ plural(importResult.mappingsDiffering, 'existing mapping') }} at a different unit than the Cav now lists but not set by the import, kept as they are.
                </li>
                <li v-if="importResult.commandMappingsCreated !== undefined">
                    {{ plural(importResult.commandMappingsCreated, 'command mapping') }} created, {{ importResult.commandMappingsRepointed ?? 0 }} repointed and {{ importResult.commandMappingsRemoved ?? 0 }} removed.
                </li>
                <li v-if="importResult.skippedTitles?.length">
                    {{ plural(importResult.skippedTitles.length, 'position title') }} skipped (designation not recognized):
                    <span class="font-mono text-[12px] text-muted-foreground">{{ importResult.skippedTitles.join(', ') }}</span>
                </li>
            </ul>
        </DialogContent>
    </Dialog>
</template>
