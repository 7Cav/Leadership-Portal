<script setup>
import { computed, useId } from 'vue';
import { PhArrowsClockwise, PhWarning } from '@phosphor-icons/vue';
import { formatKpi } from '@/lib/report';
import { hasTrend, tileChange, tileSeries, TILES } from '@/lib/home';
import { forumDateTime } from '@/lib/forumDate';
import { loaSyncText } from '@/lib/loaStatus';
import Figure from '@/components/patterns/Figure.vue';
import FiguresRow from '@/components/patterns/FiguresRow.vue';
import LoaSyncNote from '@/components/LoaSyncNote.vue';
import TimeAgo from '@/components/TimeAgo.vue';
import Sparkline from '@/components/patterns/Sparkline.vue';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

// "Last 30 days" on Home (Story 5.9; one quiet figures band since Story 10.15): the six canonical KPIs for the viewer's
// scope, live from the shared KPI service, each with its change since the last sent week and a sparkline of the trailing
// sent snapshots. Strength is synced from the milpac roster, and on LOA and at risk move with leave synced from the
// forum, so each of those figures names its source and freshness in its tooltip (AD-20). A source in trouble (a failed,
// partial, overdue or missing sync) is said in words under the band as well, so a stale number is never read as current.
const props = defineProps({
    // `{ current, history, roster, loaSync }` from HomeController; `loaSync` is `LoaSyncState::toArray()`.
    kpis: { type: Object, required: true },
});

const tiles = computed(() =>
    TILES.map((kpi) => {
        const series = tileSeries(kpi, props.kpis.current, props.kpis.history);

        return {
            kpi,
            value: formatKpi(props.kpis.current, kpi),
            format: (value) => (kpi.rate ? `${value}%` : String(value)),
            series,
            trend: hasTrend(series),
            change: tileChange(kpi, series),
            // Which source note the figure's tooltip carries.
            note: { strength: 'roster', atRisk: 'loa', onLoa: 'loa' }[kpi.key] ?? null,
        };
    }),
);

const roster = computed(() => props.kpis.roster);
const rosterProblem = computed(() => ['failed', 'partial', 'stale', 'never'].includes(roster.value.state));
const loaProblem = computed(() => Boolean(props.kpis.loaSync && (props.kpis.loaSync.stale || props.kpis.loaSync.neverSynced)));
// The sentence around the sync time: `[before, after]`, or `[text]` when there is no time to show.
const rosterText = computed(() => {
    const at = roster.value.syncedAt;
    const source = roster.value.source;

    return {
        ok: [`Roster synced from ${source} `, ''],
        stale: [`Roster last synced from ${source} `, ', overdue'],
        partial: at ? ['Last roster sync was incomplete. Roll call figures are from ', ''] : ['Last roster sync was incomplete'],
        failed: at ? ['Last roster sync failed. Roll call figures are from ', ''] : ['The roster sync failed. Roll call figures are not yet available'],
        never: ['The roster has not synced yet'],
    }[roster.value.state];
});
const rosterAt = computed(() => (roster.value.syncedAt && rosterText.value.length === 2 ? forumDateTime(roster.value.syncedAt) : null));

// What a figure with a source says in its tooltip, ahead of the source line.
const ABOUT = {
    strength: 'The troopers in roll call, whom the rates are over. The headcount adds HQ staff and groups.',
    atRisk: 'Troopers who missed too many recent practices. Leave keeps a trooper off this list.',
    onLoa: 'Troopers whose leave covers this week.',
};

const noteId = useId();
</script>

<template>
    <div>
        <!-- One quiet band, as the briefing draws it: a hairline panel, the figures at 18px with the change beside them. -->
        <div class="overflow-hidden rounded-md border border-border bg-card">
        <FiguresRow flush class="sm:grid-cols-3 lg:grid-cols-6" data-testid="kpi-tiles">
            <Figure v-for="tile in tiles" :key="tile.kpi.key" compact :label="tile.kpi.label" :value="tile.value" :change="tile.change" :data-kpi="tile.kpi.key">
                <template v-if="tile.note" #label>
                    <TooltipProvider :delay-duration="200">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <button type="button" class="cursor-help rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" :aria-describedby="`${noteId}-${tile.note}`" :data-testid="`kpi-note-${tile.kpi.key}`">
                                    {{ tile.kpi.label }}
                                </button>
                            </TooltipTrigger>
                            <TooltipContent class="max-w-xs space-y-1 text-caption" :data-testid="`kpi-hint-${tile.kpi.key}`">
                                <p>{{ ABOUT[tile.kpi.key] }}</p>
                                <p v-if="tile.kpi.key === 'strength' && kpis.current.headcount != null">Headcount {{ kpis.current.headcount }}, with staff.</p>
                                <p v-if="tile.note === 'roster'">{{ rosterText[0] }}<template v-if="rosterAt">{{ rosterAt }}Z{{ rosterText[1] }}</template></p>
                                <p v-else-if="kpis.loaSync">{{ loaSyncText(kpis.loaSync) }}</p>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                </template>
                <!-- The headcount with HQ staff and groups, labelled apart from the rollcall figure (#424): read in the tooltip, and
                     by a screen reader here, out of the briefing's quiet band (Story 10.15). -->
                <dd v-if="tile.kpi.key === 'strength' && kpis.current.headcount != null" class="sr-only" data-testid="headcount">Headcount {{ kpis.current.headcount }}, with staff</dd>
                <template #trend>
                    <span class="mt-1 block h-6">
                        <Sparkline v-if="tile.trend" :series="tile.series" :label="tile.kpi.label" :format="tile.format" :width="96" :height="22" color="var(--muted-foreground)" />
                        <span v-else class="text-caption text-muted-foreground" data-testid="building-history">Building history</span>
                    </span>
                </template>
            </Figure>
        </FiguresRow>
        </div>

        <!-- The sources: said under the band while one is in trouble, otherwise read with the figure (its tooltip). -->
        <div :class="rosterProblem || loaProblem ? 'mt-2 space-y-1' : 'sr-only'" data-testid="kpi-sources">
            <p
                :id="`${noteId}-roster`"
                class="flex items-center gap-1.5 text-caption"
                :class="rosterProblem ? 'text-warning' : 'text-muted-foreground'"
                :role="rosterProblem ? 'status' : undefined"
                :hidden="!rosterProblem && loaProblem ? true : undefined"
                data-testid="roster-freshness"
            >
                <component :is="rosterProblem ? PhWarning : PhArrowsClockwise" class="size-3.5 shrink-0" aria-hidden="true" />
                <span>{{ rosterText[0] }}<template v-if="rosterAt"><TimeAgo :at="roster.syncedAt">{{ rosterAt }}Z</TimeAgo>{{ rosterText[1] }}</template></span>
            </p>
            <div v-if="kpis.loaSync" :id="`${noteId}-loa`" :hidden="!loaProblem && rosterProblem ? true : undefined">
                <LoaSyncNote :sync="kpis.loaSync" />
            </div>
        </div>
    </div>
</template>
