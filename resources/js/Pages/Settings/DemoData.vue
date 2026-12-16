<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { PhCaretUpDown, PhCheck, PhFlask, PhLockSimple, PhTreeStructure, PhWarning } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import EmptyState from '@/components/EmptyState.vue';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import { forumDate } from '@/lib/forumDate';

// Story 10.24, built as recommended (Rework/Demo data/Recommended, no variant round): one plain form (a unit and how
// many weeks back, then Generate or Purge) and what is in the portal now as a small table. The last run is a success
// notice with any skipped weeks folded into it; both runs ask first, and the purge dialog says what goes.
//
// Settings → Demo data (#115). Generates plausible past weeks of rollcall, SP marks and sent reports
// for a unit's real troopers, or purges what was generated. Only reachable while DEMO_TOOLS is on.
const props = defineProps({
    units: { type: Array, required: true },
    existing: { type: Object, required: true },
    weeks: { type: Object, required: true },
    recentWeeks: { type: Array, required: true },
    result: { type: Object, default: null },
    // Demo mode: the roll call's test signer for Admins, and replies read by themselves on Sign and mark.
    demoMode: { type: Boolean, default: false },
});

const page = usePage();

// A view-as preview is read-only (Story 1.13): the server refuses writes, so the controls say so
// up front instead of letting a request fail.
const viewAs = computed(() => page.props.viewAs ?? null);
const readOnlyHint = computed(() => (viewAs.value ? `Read-only while viewing as ${viewAs.value.label}` : null));

const GROUPS = [
    { type: 'battalion', heading: 'Battalions' },
    { type: 'company', heading: 'Companies' },
    { type: 'platoon', heading: 'Platoons' },
    { type: 'section', heading: 'Sections' },
];
const grouped = computed(() =>
    GROUPS.map((group) => ({ ...group, units: props.units.filter((unit) => unit.type === group.type) })).filter((group) => group.units.length),
);

const pickerOpen = ref(false);
const selectedId = ref(null);
const selected = computed(() => props.units.find((unit) => unit.id === selectedId.value) ?? null);
const label = (unit) => unit.callsign || unit.name;
const troopers = (count) => `${count} ${count === 1 ? 'trooper' : 'troopers'}`;
// What a unit covers, as the story's hint reads it ("3 platoons, 8 sections, 118 troopers"): the pickable units under it
// (their callsign ends in its own) and the troopers placed in its sections.
const UNDER = [
    ['company', 'company', 'companies'],
    ['platoon', 'platoon', 'platoons'],
    ['section', 'section', 'sections'],
];
const covers = computed(() => {
    const unit = selected.value;
    if (!unit) return null;
    const under = unit.callsign ? props.units.filter((other) => other.callsign?.endsWith(`/${unit.callsign}`)) : [];
    const parts = UNDER.map(([type, one, many]) => [under.filter((other) => other.type === type).length, one, many])
        .filter(([n]) => n > 0)
        .map(([n, one, many]) => `${n} ${n === 1 ? one : many}`);

    return [...parts, troopers(unit.troopers)].join(', ');
});

function pickUnit(id) {
    selectedId.value = id;
    pickerOpen.value = false;
}

const form = useForm({ unit_id: null, weeks: props.weeks.default });
const modeForm = useForm({ on: false });
function toggleDemoMode() {
    modeForm.on = !props.demoMode;
    modeForm.post('/settings/demo-data/mode', {
        preserveScroll: true,
        onSuccess: () => toast.success(modeForm.on ? 'Demo mode is on' : 'Demo mode is off'),
    });
}

const weeksValid = computed(() => Number.isInteger(Number(form.weeks)) && form.weeks >= 1 && form.weeks <= props.weeks.max);
const span = computed(() => {
    if (!weeksValid.value) return null;
    const covered = props.recentWeeks.slice(-Number(form.weeks));

    return { from: forumDate(covered[0]), to: forumDate(covered[covered.length - 1]) };
});

const canAct = computed(() => selected.value !== null && !viewAs.value && !form.processing);

const confirming = ref(null); // null | 'generate' | 'purge'

function submit() {
    const action = confirming.value;
    form.unit_id = selectedId.value;

    const failed = (message) => {
        confirming.value = null;
        toast.error(message);

        return false; // handled here: no raw error page over the screen
    };
    const options = {
        preserveScroll: true,
        // The run comes back as a flashed `result`, shown as the notice under the header.
        onSuccess: () => (confirming.value = null),
        onError: () => (confirming.value = null),
        onHttpException: (response) =>
            failed(
                response.status === 403
                    ? 'That is not allowed. Exit view as, or reload and pick the unit again.'
                    : `${action === 'purge' ? 'The purge' : 'Generating'} failed (error ${response.status}). Earlier weeks may already be written; reload to see what the portal holds now.`,
            ),
        onNetworkError: () => failed('The portal could not be reached. Check your connection and try again.'),
    };

    if (action === 'generate') {
        form.transform((data) => data).post('/settings/demo-data', options);
    } else {
        form.transform((data) => ({ unit_id: data.unit_id })).delete('/settings/demo-data', options);
    }
}

// The last run: a success notice, or a plain one when it did nothing (no troopers, nothing to purge).
const resultTitle = computed(() => {
    if (!props.result) return null;
    if (props.result.action === 'purged') return props.result.empty ? 'Nothing to purge' : 'Purged';

    return props.result.empty ? 'Nothing generated' : 'Generated';
});
const generatedSpan = computed(() => {
    const weeks = props.result?.generated_weeks ?? [];
    if (!weeks.length) return null;

    return weeks.length === 1 ? forumDate(weeks[0]) : `${forumDate(weeks[0])} – ${forumDate(weeks[weeks.length - 1])}`;
});

const hasDemoData = computed(() => props.existing.practices + props.existing.attendance + props.existing.reports > 0);
const count = (value) => Number(value).toLocaleString('en-US');
</script>

<template>
    <Head title="Demo data · 7Cav Leadership Portal" />

    <!-- The story's header: title and one line, no rule under it; the last run sits at the top of the body. -->
    <PageHeader title="Demo data" class="mb-5! border-b-0! pb-0!">
        <template #meta>
            Plausible past weeks of roll calls, SP marks and weekly reports for a unit’s real troopers, for a demo.
            <span data-testid="demo-tools-on">Demo tools are on</span> in this environment.
        </template>
    </PageHeader>

    <EmptyState v-if="!units.length" :icon="PhTreeStructure" title="No units" class="max-w-[760px]" data-testid="no-units">
        Import the regiment from the Cav roster on
        <Link href="/settings/org-structure" class="underline underline-offset-2">Org structure</Link>
        and sync the roster, then choose a unit here.
    </EmptyState>

    <div v-else class="max-w-[760px] space-y-6">
        <NoticeStack v-if="result || readOnlyHint">
                <Notice v-if="readOnlyHint" tone="info" :icon="PhLockSimple" data-testid="read-only">{{ readOnlyHint }}.</Notice>
                <Notice v-if="result" :tone="result.empty ? 'info' : 'success'" :title="resultTitle" data-testid="result">
                    {{ result.summary }}
                    <span v-if="generatedSpan" class="text-muted-foreground">Weeks {{ generatedSpan }}.</span>
                    <span v-if="result.skipped_weeks?.length" class="mt-1 flex items-start gap-1.5" data-testid="skipped">
                        <PhWarning class="mt-0.5 shrink-0 text-warning" aria-hidden="true" />
                        <span>Skipped {{ result.skipped_weeks.map(forumDate).join(', ') }}: those weeks already hold real attendance or reports, which are never overwritten.</span>
                    </span>
                </Notice>
        </NoticeStack>

        <section class="flex flex-wrap items-start justify-between gap-4 rounded-md border border-border bg-card px-6 py-5" aria-labelledby="demo-mode-title" data-testid="demo-mode">
            <div class="min-w-0 flex-[1_1_24rem]">
                <h2 id="demo-mode-title" class="flex items-center gap-2 font-semibold">
                    Demo mode
                    <span :class="['rounded-full px-2 py-0.5 text-micro font-medium', demoMode ? 'bg-success/15 text-success' : 'bg-muted text-muted-foreground']" data-testid="demo-mode-state">{{
                        demoMode ? 'On' : 'Off'
                    }}</span>
                </h2>
                <p class="mt-1 text-compact text-muted-foreground">
                    For showing the portal live. Sign and mark reads the roll call thread's replies by itself every few seconds, and Admins can have their own
                    replies count as a trooper's on a posted roll call. The sidebar leaves out Roster sync, Games and servers, Audit log and Activity log (their
                    links still work), the account menu leaves out where your sign-in details come from, and Staff reports leaves out who has not sent last week's report. Turn it off after the demo.
                </p>
            </div>
            <Tooltip :disabled="!readOnlyHint">
                <TooltipTrigger as-child>
                    <span>
                        <Button :variant="demoMode ? 'secondary' : 'primary'" :disabled="Boolean(readOnlyHint) || modeForm.processing" data-testid="demo-mode-toggle" @click="toggleDemoMode">
                            {{ demoMode ? 'Turn demo mode off' : 'Turn demo mode on' }}
                        </Button>
                    </span>
                </TooltipTrigger>
                <TooltipContent>{{ readOnlyHint }}</TooltipContent>
            </Tooltip>
        </section>

        <section class="rounded-md border border-border bg-card px-6 py-5" aria-labelledby="demo-form-title">
            <h2 id="demo-form-title" class="font-semibold">Generate or purge</h2>
            <p class="mb-4 text-compact text-muted-foreground">Covers the unit and everything under it.</p>

            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px]">
                <div class="min-w-0">
                    <Label id="demo-unit-label" class="mb-1.5 text-compact font-semibold text-foreground">Unit</Label>
                    <Popover v-model:open="pickerOpen">
                        <PopoverTrigger as-child>
                            <Button
                                type="button"
                                variant="secondary"
                                role="combobox"
                                :aria-expanded="pickerOpen"
                                aria-labelledby="demo-unit-label"
                                aria-describedby="demo-unit-hint"
                                :aria-invalid="!!form.errors.unit_id || undefined"
                                class="h-8 w-full justify-between border-input bg-card px-2 text-body font-normal hover:bg-card"
                                data-testid="unit-picker"
                            >
                                <span class="truncate" :class="selected ? '' : 'text-muted-foreground'">
                                    {{ selected ? `${selected.name} · ${label(selected)}` : 'Choose a unit' }}
                                </span>
                                <PhCaretUpDown class="opacity-50" aria-hidden="true" />
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent class="w-[var(--reka-popover-trigger-width)] min-w-80 p-0" align="start">
                            <Command :model-value="selectedId">
                                <CommandInput placeholder="Search by designation or name" aria-label="Search units" class="text-compact" />
                                <CommandList class="max-h-[min(320px,50vh)] p-1">
                                    <CommandEmpty class="px-4 py-6 text-compact text-muted-foreground">No unit matches that search.</CommandEmpty>
                                    <CommandGroup v-for="group in grouped" :key="group.type" :heading="group.heading">
                                        <CommandItem
                                            v-for="unit in group.units"
                                            :key="unit.id"
                                            :value="unit.id"
                                            :data-testid="`unit-option-${unit.id}`"
                                            class="gap-2.5 py-1.5 text-compact"
                                            @select="pickUnit(unit.id)"
                                        >
                                            <span class="w-[9ch] shrink-0 truncate font-mono text-caption">{{ unit.callsign ?? '—' }}</span>
                                            <span class="min-w-0 truncate">{{ unit.name }}</span>
                                            <span class="ml-auto shrink-0 text-caption tabular-nums text-muted-foreground">{{ troopers(unit.troopers) }}</span>
                                            <PhCheck v-if="unit.id === selectedId" class="size-4 text-foreground" aria-label="Selected" />
                                        </CommandItem>
                                    </CommandGroup>
                                </CommandList>
                            </Command>
                        </PopoverContent>
                    </Popover>
                    <p id="demo-unit-hint" class="mt-1 text-caption text-muted-foreground" data-testid="selected-unit" aria-live="polite">
                        <template v-if="selected">{{ covers }}</template>
                        <template v-else>Choose a unit to generate or purge its demo data.</template>
                    </p>
                    <p v-if="selected && selected.troopers === 0" class="mt-1 flex items-center gap-1.5 text-caption text-warning" data-testid="no-troopers-hint">
                        <PhWarning aria-hidden="true" />
                        Nobody is placed in this unit’s sections yet, so there is nothing to generate. Sync the roster first.
                    </p>
                    <p v-if="form.errors.unit_id" class="mt-1 text-caption text-destructive" data-testid="error-unit_id">{{ form.errors.unit_id }}</p>
                </div>

                <div>
                    <Label for="demo-weeks" class="mb-1.5 text-compact font-semibold text-foreground">Weeks back</Label>
                    <Input
                        id="demo-weeks"
                        v-model.number="form.weeks"
                        type="number"
                        inputmode="numeric"
                        min="1"
                        :max="weeks.max"
                        data-testid="weeks"
                        :aria-invalid="!weeksValid || !!form.errors.weeks"
                        aria-describedby="demo-weeks-hint"
                    />
                    <p id="demo-weeks-hint" class="mt-1 text-caption text-muted-foreground" data-testid="weeks-hint">
                        <template v-if="weeksValid">Up to {{ weeks.max }}</template>
                        <template v-else>Choose 1 to {{ weeks.max }}</template>
                    </p>
                    <p v-if="form.errors.weeks" class="mt-1 text-caption text-destructive" data-testid="error-weeks">{{ form.errors.weeks }}</p>
                </div>
            </div>


            <div class="mt-4 flex flex-wrap gap-2">
                <Tooltip :disabled="!readOnlyHint">
                    <TooltipTrigger as-child>
                        <span tabindex="-1">
                            <Button variant="primary" data-testid="generate" :disabled="!canAct || !weeksValid" @click="confirming = 'generate'">
                                <PhFlask aria-hidden="true" />Generate
                            </Button>
                        </span>
                    </TooltipTrigger>
                    <TooltipContent>{{ readOnlyHint }}</TooltipContent>
                </Tooltip>
                <Tooltip :disabled="!readOnlyHint">
                    <TooltipTrigger as-child>
                        <span tabindex="-1">
                            <Button variant="ghost" data-testid="purge" :disabled="!canAct" @click="confirming = 'purge'">Purge this unit’s demo data</Button>
                        </span>
                    </TooltipTrigger>
                    <TooltipContent>{{ readOnlyHint }}</TooltipContent>
                </Tooltip>
            </div>
        </section>

        <section aria-labelledby="demo-now-title" data-testid="existing">
            <h2 id="demo-now-title" class="mb-2 font-semibold">In the portal now</h2>
            <div v-if="hasDemoData" class="overflow-x-auto rounded-md border border-border bg-card">
                <table class="w-full border-collapse text-left text-body">
                    <thead>
                        <tr class="bg-muted">
                            <th scope="col" class="h-10 border-b border-border px-4 text-caption font-semibold whitespace-nowrap text-muted-foreground">Unit</th>
                            <th scope="col" class="h-10 border-b border-border px-4 text-caption font-semibold whitespace-nowrap text-muted-foreground">Weeks</th>
                            <th scope="col" class="h-10 border-b border-border px-4 text-right text-caption font-semibold whitespace-nowrap text-muted-foreground">Roll calls</th>
                            <th scope="col" class="h-10 border-b border-border px-4 text-right text-caption font-semibold whitespace-nowrap text-muted-foreground">SP marks</th>
                            <th scope="col" class="h-10 border-b border-border px-4 text-right text-caption font-semibold whitespace-nowrap text-muted-foreground">Reports</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="h-11 hover:bg-muted/50">
                            <td class="px-4 align-middle font-medium whitespace-nowrap">All units</td>
                            <td class="px-4 align-middle text-compact whitespace-nowrap tabular-nums" data-testid="existing-weeks">{{ count(existing.weeks) }} {{ existing.weeks === 1 ? 'week' : 'weeks' }}</td>
                            <td class="px-4 align-middle text-right tabular-nums" data-testid="existing-practices">{{ count(existing.practices) }}</td>
                            <td class="px-4 align-middle text-right tabular-nums" data-testid="existing-attendance">{{ count(existing.attendance) }}</td>
                            <td class="px-4 align-middle text-right tabular-nums" data-testid="existing-reports">{{ count(existing.reports) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else :icon="PhFlask" title="No demo data yet" data-testid="no-demo-data">Generated weeks show up here, across every unit.</EmptyState>
            <p class="mt-2 text-caption text-muted-foreground">
                Troopers, units and users are never changed; re-running replaces earlier demo data for those weeks.
            </p>
        </section>
    </div>

    <Dialog :open="confirming !== null" @update:open="(open) => !open && !form.processing && (confirming = null)">
        <DialogContent class="sm:max-w-[480px]" data-testid="confirm-dialog">
            <DialogHeader>
                <DialogTitle>
                    {{ confirming === 'purge' ? `Purge ${selected && label(selected)}’s demo data?` : `Generate demo data for ${selected && label(selected)}?` }}
                </DialogTitle>
                <DialogDescription v-if="confirming === 'purge'" class="text-foreground">
                    Every demo roll call, SP mark and weekly report in {{ selected && label(selected) }} and the units under it goes. Real roll calls, marks and
                    reports stay.
                </DialogDescription>
                <DialogDescription v-else class="text-foreground">
                    Writes {{ form.weeks }} {{ Number(form.weeks) === 1 ? 'week' : 'weeks' }} of demo history<template v-if="span">
                        (<span class="whitespace-nowrap">{{ span.from }}</span> to <span class="whitespace-nowrap">{{ span.to }}</span>)</template
                    >
                    for {{ troopers(selected?.troopers ?? 0) }}. Earlier demo data for those weeks is replaced; weeks that already hold real records are skipped.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <DialogClose as-child>
                    <Button variant="ghost" :disabled="form.processing">Cancel</Button>
                </DialogClose>
                <Button :variant="confirming === 'purge' ? 'danger' : 'primary'" :disabled="form.processing" data-testid="confirm" @click="submit">
                    {{ form.processing ? (confirming === 'purge' ? 'Purging' : 'Generating') : confirming === 'purge' ? 'Purge demo data' : 'Generate demo data' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
