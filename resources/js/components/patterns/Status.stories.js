import { PhWarning } from '@phosphor-icons/vue';
import { KPIS, kpiChange } from '@/lib/report';
import { STATUS, statusLabel } from '@/lib/reportRollup';
import { rankStatus } from '@/lib/roster';
import CellLegend from './CellLegend.vue';
import Delta from './Delta.vue';
import Figure from './Figure.vue';
import FiguresRow from './FiguresRow.vue';
import Sparkline from './Sparkline.vue';
import StatusLabel from './StatusLabel.vue';
import WeekCell from './WeekCell.vue';

// The shared status and figure patterns of Story 10.4. Each renders in light and dark through stories.spec.js.
export default { title: 'Patterns/Status' };

const kpi = (key) => KPIS.find((k) => k.key === key);

export const Labels = {
    render: () => ({
        components: { StatusLabel },
        setup: () => ({ statuses: Object.keys(STATUS), STATUS, statusLabel, ranks: ['CPT', 'CW2', 'SGT', 'PFC'], rankStatus, PhWarning }),
        template: `
            <div class="space-y-3">
                <div class="flex flex-wrap gap-2"><StatusLabel v-for="s in statuses" :key="s" v-bind="statusLabel(s)">{{ STATUS[s].label }}</StatusLabel></div>
                <div class="flex flex-wrap gap-2"><StatusLabel v-for="r in ranks" :key="r" v-bind="rankStatus(r)" class="w-12 justify-center">{{ r }}</StatusLabel></div>
                <div class="flex flex-wrap gap-2">
                    <StatusLabel tone="warn" hint="LOA until 20OCT26" :details="['LOA from 05OCT26 to 20OCT26', 'Source: Forum thread']">LOA ends in 2d</StatusLabel>
                    <StatusLabel tone="neutral" dashed :icon="PhWarning" :details="['The leave post could not be read, so no dates are shown.']">ELOA needs review</StatusLabel>
                    <StatusLabel tone="bad" :icon="PhWarning">ELOA overdue 07OCT26</StatusLabel>
                </div>
            </div>`,
    }),
};

export const Deltas = {
    render: () => ({
        components: { Delta },
        setup: () => ({
            changes: [kpiChange({ rcBp: 500 }, kpi('rc')), kpiChange({ atRisk: 2 }, kpi('atRisk')), kpiChange({ onLoa: 3 }, kpi('onLoa')), kpiChange({ strength: 0 }, kpi('strength'))],
        }),
        template: `<div class="flex gap-4"><Delta v-for="(c, i) in changes" :key="i" :change="c" /></div>`,
    }),
};

export const Sparklines = {
    render: () => ({
        components: { Sparkline },
        setup: () => ({
            series: [
                { week: 'a', value: 71, reported: true, live: false },
                { week: 'b', value: null, reported: false, live: false },
                { week: 'c', value: 76, reported: true, live: false },
                { week: null, value: 82, reported: true, live: true },
            ],
        }),
        template: `
            <div class="flex items-center gap-6">
                <Sparkline :series="series" label="RC %" :format="(v) => v + '%'" />
                <Sparkline :values="[100, 80, null, 90, 60]" :domain="[0, 100]" label="Sent 4 of 5 weeks" :height="24" />
            </div>`,
    }),
};

export const Figures = {
    render: () => ({
        components: { FiguresRow, Figure, Sparkline },
        setup: () => ({ rc: kpiChange({ rcBp: 500 }, kpi('rc')), loa: kpiChange({ onLoa: 2 }, kpi('onLoa')) }),
        template: `
            <FiguresRow class="sm:grid-cols-4">
                <Figure label="In roll call" value="128" />
                <Figure label="RC % · 30d" value="82%" :change="rc"><template #trend><Sparkline :values="[70, 74, 79, 82]" :domain="[0, 100]" label="RC % rising" /></template></Figure>
                <Figure label="On LOA" value="9" :change="loa" />
                <Figure label="Makeups" :value="null" />
            </FiguresRow>`,
    }),
};

export const WeekCells = {
    render: () => ({
        components: { WeekCell, CellLegend },
        template: `
            <div class="space-y-3">
                <div class="flex gap-1">
                    <WeekCell rc="ok" sp="ok" label="26SEP26: roll call Will attend, SP Attended" />
                    <WeekCell rc="ok" sp="bad" dim />
                    <WeekCell rc="loa" sp="loa" />
                    <WeekCell rc="ok" sp="nil" current label="This week: roll call Will attend, SP not yet" />
                </div>
                <CellLegend />
            </div>`,
    }),
};
