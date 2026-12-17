<script setup>
import { computed, ref } from 'vue';
import RankInsignia from '@/components/RankInsignia.vue';
import { PhAirplaneTilt, PhBuildings, PhCaretDown, PhCircleNotch } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { NativeSelect } from '@/components/ui/native-select';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { ROLE_LABELS, flightList, nextFlight, seatLabel, seated } from '@/lib/fireteams';
import { postJson } from '@/lib/postJson';
import { fullName } from '@/lib/rollcall';

// The rollcall's flight controls (17DEC26), in place of the fireteam controls for a section that groups by flights: a
// DCS section unless its leaders or company say otherwise, or any section switched to flights. Each trooper may hold a
// seat, written 1-1 to 1-4, then 2-1: seat 1 leads the flight, and a flight needs no lead, so any seat may be filled
// first. The SL and ASL take a seat like anyone else. With flights shown, the post lists the flight leads above the
// rest, or every seat in flight order (one flight after another, for a break line above each). A company's command may
// enforce fireteams or flights and the display for every section, shown here locked as "Set by company". Every change
// is saved at once and the server answers the section as it now stands, which the page takes as it is (`updated`).
const props = defineProps({
    sectionId: { type: Number, required: true },
    // The rollcall rows in the order the post lists them: `[{ id, name, rankShort, role, flight, seat, ... }]`.
    troopers: { type: Array, required: true },
    // `{ show, order, flights, flightsByDefault, section: { show, order, flights }, company: { id, designation, show,
    // order, slAslLead, flights } | null, can: { edit, editPolicy } }`.
    fireteams: { type: Object, required: true },
    // False during a view-as preview, which changes nothing.
    editable: { type: Boolean, default: true },
    disabledReason: { type: String, default: null },
});

const emit = defineEmits(['updated']);

const SEATS = 4;
const MAX_FLIGHTS = 9;

const busy = ref(false);
const error = ref(null);
const open = ref(false);
// Bumped when a change is refused, so each select redraws with the value the server still holds.
const revision = ref(0);

const canEdit = computed(() => props.editable && props.fireteams.can.edit);
const canEditPolicy = computed(() => props.editable && props.fireteams.can.editPolicy);
const readOnlyNote = computed(() => {
    if (props.disabledReason) return props.disabledReason;

    return props.fireteams.can.edit ? null : 'Only the leaders who command this section can change its flights';
});

const company = computed(() => props.fireteams.company);
const set = (value) => value !== null && value !== undefined;
const groupingEnforced = computed(() => set(company.value?.flights));
const showEnforced = computed(() => set(company.value?.show));
const orderEnforced = computed(() => set(company.value?.order));

const flights = computed(() => flightList(props.troopers, SEATS));
const next = computed(() => nextFlight(props.troopers));
const commands = (trooper) => trooper.role === 'sl' || trooper.role === 'asl';
const seatedCount = computed(() => props.troopers.filter(seated).length);

const summary = computed(() => {
    if (!props.fireteams.show) return 'Flights are hidden: the post lists the SL, then the ASL, then everyone by rank.';
    if (props.fireteams.order === 'by_fireteam') return 'The post lists the SL and ASL with no seat, then every flight in order (1-1, 1-2 ... 2-1), then everyone with no seat.';

    return 'The post lists the SL, the ASL, then the flight leads (1-1, 2-1 ...), then everyone else, each by rank.';
});

// A trooper's choice in their select: '' (no seat) or '<flight>-<seat>'.
const valueOf = (trooper) => seatLabel(trooper);

// The seats a trooper may pick: every free seat of the flights there are, their own, and the seats of one new flight.
const holder = computed(() => new Map(props.troopers.filter(seated).map((trooper) => [seatLabel(trooper), trooper])));
const groupsFor = (trooper) => {
    const numbers = flights.value.map((flight) => flight.flight);
    if (next.value <= MAX_FLIGHTS) numbers.push(next.value);

    return [...new Set(numbers)]
        .sort((a, b) => a - b)
        .map((flight) => ({
            flight,
            label: flights.value.some((existing) => existing.flight === flight) ? `Flight ${flight}` : `Flight ${flight} (new)`,
            seats: Array.from({ length: SEATS }, (_, index) => {
                const label = `${flight}-${index + 1}`;
                const taken = holder.value.get(label);

                return { label, lead: index === 0, takenBy: taken && taken.id !== trooper.id ? taken : null };
            }),
        }));
};
const seatText = (seat) => `${seat.label}${seat.lead ? ', lead' : ''}${seat.takenBy ? `, ${fullName(seat.takenBy)}` : ''}`;

async function send(path, body) {
    if (busy.value) return;
    busy.value = true;
    error.value = null;
    try {
        const result = await postJson(path, body).catch(unreachable);
        if (result.ok && result.data?.fireteams) emit('updated', result.data);
        else {
            error.value = messageFor(result);
            revision.value++;
        }
    } finally {
        busy.value = false;
    }
}

function setSeat(trooper, value) {
    if (!canEdit.value || value === valueOf(trooper)) return;
    const [flight, seat] = value ? value.split('-').map(Number) : [null, null];
    send(`/rollcall/${props.sectionId}/flights`, { trooper_id: trooper.id, flight, seat });
}

const options = (body) => send(`/rollcall/${props.sectionId}/fireteams/options`, body);
const setGrouping = (value) => canEdit.value && !groupingEnforced.value && value !== props.fireteams.flights && options({ flights: value });
const setShow = (show) => canEdit.value && !showEnforced.value && show !== props.fireteams.show && options({ show });
const setOrder = (order) => canEdit.value && !orderEnforced.value && order !== props.fireteams.order && options({ order });

// The whole policy goes each time, as on the fireteam controls, with whether every section flies.
const TRISTATE = { '': null, yes: true, no: false };
const tristate = (value) => (value === true ? 'yes' : value === false ? 'no' : '');

function setPolicy(field, raw) {
    if (!canEditPolicy.value) return;
    const policy = {
        show: company.value.show ?? null,
        order: company.value.order ?? null,
        sl_asl_lead: company.value.slAslLead ?? false,
        flights: company.value.flights ?? null,
    };
    if (field === 'show') policy.show = TRISTATE[raw] ?? null;
    if (field === 'order') policy.order = raw || null;
    if (field === 'flights') policy.flights = TRISTATE[raw] ?? null;
    send(`/rollcall/${props.sectionId}/fireteams/policy`, policy);
}

const segment =
    'inline-flex h-[26px] items-center gap-1.5 rounded-sm px-2.5 text-caption font-medium text-muted-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-[0_0_0_1px_var(--border)] disabled:cursor-not-allowed disabled:opacity-60';
</script>

<template>
    <section aria-labelledby="flights-title" class="mt-5 rounded-lg border border-border bg-card text-compact" data-testid="flights">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-4 pt-3.5">
            <h3 id="flights-title" class="flex items-center gap-2 font-semibold">
                <PhAirplaneTilt class="size-4 text-muted-foreground" aria-hidden="true" />Order and flights
            </h3>
            <PhCircleNotch v-if="busy" class="size-3.5 animate-spin text-muted-foreground" aria-label="Saving" />
            <span v-if="readOnlyNote" class="ml-auto text-caption text-muted-foreground" data-testid="flights-read-only">{{ readOnlyNote }}</span>
        </div>
        <p class="px-4 pt-0.5 text-caption text-muted-foreground" data-testid="flights-summary">{{ summary }}</p>

        <div class="flex flex-wrap items-center gap-x-5 gap-y-2.5 px-4 pt-3">
            <div class="flex flex-wrap items-center gap-2">
                <span id="flights-grouping-label" class="text-caption text-muted-foreground">Group by</span>
                <div class="inline-flex gap-0.5 rounded-md bg-muted p-0.5" role="group" aria-labelledby="flights-grouping-label" data-testid="flights-grouping">
                    <button
                        v-for="option in [{ value: false, label: 'Fireteams' }, { value: true, label: 'Flights' }]"
                        :key="option.label"
                        type="button"
                        :class="segment"
                        :aria-pressed="fireteams.flights === option.value"
                        :disabled="!canEdit || groupingEnforced || busy"
                        :title="readOnlyNote ?? undefined"
                        @click="setGrouping(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <span v-if="groupingEnforced" class="text-caption text-muted-foreground">Set by company</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span id="flights-show-label" class="text-caption text-muted-foreground">Flights</span>
                <div class="inline-flex gap-0.5 rounded-md bg-muted p-0.5" role="group" aria-labelledby="flights-show-label" data-testid="flights-show">
                    <button
                        v-for="option in [{ value: false, label: 'Hidden' }, { value: true, label: 'Shown' }]"
                        :key="option.label"
                        type="button"
                        :class="segment"
                        :aria-pressed="fireteams.show === option.value"
                        :disabled="!canEdit || showEnforced || busy"
                        :title="readOnlyNote ?? undefined"
                        @click="setShow(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <span v-if="showEnforced" class="text-caption text-muted-foreground">Set by company</span>
            </div>

            <div v-if="fireteams.show" class="flex flex-wrap items-center gap-2">
                <span id="flights-order-label" class="text-caption text-muted-foreground">List them</span>
                <div class="inline-flex gap-0.5 rounded-md bg-muted p-0.5" role="group" aria-labelledby="flights-order-label" data-testid="flights-order">
                    <button
                        v-for="option in [{ value: 'leaders_first', label: 'Leads above the rest' }, { value: 'by_fireteam', label: 'By flight' }]"
                        :key="option.value"
                        type="button"
                        :class="segment"
                        :aria-pressed="fireteams.order === option.value"
                        :disabled="!canEdit || orderEnforced || busy"
                        :title="readOnlyNote ?? undefined"
                        @click="setOrder(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <span v-if="orderEnforced" class="text-caption text-muted-foreground">Set by company</span>
            </div>
        </div>

        <p v-if="error" role="alert" class="mx-4 mt-3 rounded-md bg-destructive/10 px-2.5 py-1.5 text-destructive" data-testid="flights-error">{{ error }}</p>

        <button
            type="button"
            class="mx-4 mt-3 inline-flex items-center gap-1.5 text-caption font-medium text-foreground hover:underline"
            :aria-expanded="open"
            aria-controls="flights-list"
            data-testid="flights-toggle"
            @click="open = !open"
        >
            <PhCaretDown :class="['size-3.5 transition-transform', open ? '' : '-rotate-90']" aria-hidden="true" />
            {{ canEdit ? 'Choose seats' : 'Flights' }}
            <span class="text-muted-foreground tabular-nums">{{ flights.length }}</span>
        </button>
        <div v-show="open" class="mx-4 mt-2 flex flex-wrap items-start gap-1.5" data-testid="flights-teams">
            <div
                v-for="flight in flights"
                :key="flight.flight"
                class="grid gap-0.5 rounded-md border border-border px-2 py-1 text-caption"
                :data-testid="`flight-${flight.flight}`"
            >
                <span class="font-medium">Flight {{ flight.flight }}</span>
                <span v-for="(trooper, index) in flight.seats" :key="index" class="flex items-center gap-1.5">
                    <span class="w-7 text-muted-foreground tabular-nums">{{ flight.flight }}-{{ index + 1 }}</span>
                    <span v-if="trooper" class="truncate">{{ fullName(trooper) }}</span>
                    <span v-else class="text-muted-foreground">Empty</span>
                </span>
            </div>
            <span v-if="!flights.length" class="text-caption text-muted-foreground">No flights yet. Give a trooper a seat to start flight 1.</span>
        </div>
        <ul v-show="open" id="flights-list" :key="revision" class="mx-2 mt-1.5 divide-y divide-border" data-testid="flights-list">
            <li
                v-for="trooper in troopers"
                :key="trooper.id"
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-2 py-1.5"
                :data-testid="`flight-seat-${trooper.id}`"
            >
                <span class="flex min-w-[11rem] flex-1 items-center gap-2">
                    <RankInsignia :rank="trooper.rankShort ?? null" />
                    <span class="truncate">{{ fullName(trooper) }}</span>
                    <Badge v-if="commands(trooper)" variant="neutral" class="shrink-0 font-normal">{{ ROLE_LABELS[trooper.role] }}</Badge>
                    <Badge v-if="seated(trooper)" variant="neutral" class="shrink-0 font-normal tabular-nums" data-testid="flight-seat-label">
                        {{ seatLabel(trooper) }}{{ trooper.seat === 1 ? ' Lead' : '' }}
                    </Badge>
                </span>
                <div class="w-56 max-w-full shrink-0">
                    <NativeSelect
                        :model-value="valueOf(trooper)"
                        :aria-label="`Flight seat for ${fullName(trooper)}`"
                        :disabled="!canEdit || busy"
                        :title="readOnlyNote ?? undefined"
                        data-testid="flight-seat"
                        @update:model-value="(value) => setSeat(trooper, value)"
                    >
                        <option value="">No flight</option>
                        <optgroup v-for="group in groupsFor(trooper)" :key="group.flight" :label="group.label">
                            <option v-for="seat in group.seats" :key="seat.label" :value="seat.label" :disabled="Boolean(seat.takenBy)">{{ seatText(seat) }}</option>
                        </optgroup>
                    </NativeSelect>
                </div>
            </li>
        </ul>
        <p v-show="open" class="mx-4 mt-1 text-caption text-muted-foreground tabular-nums">{{ seatedCount }} of {{ troopers.length }} seated</p>

        <div v-if="company && canEditPolicy" :key="`policy-${revision}`" class="mt-3 border-t border-border px-4 py-3" data-testid="flights-policy">
            <p class="flex items-center gap-2 text-caption font-semibold">
                <PhBuildings class="size-4 text-muted-foreground" aria-hidden="true" />Company policy, every section in {{ company.designation }}
            </p>
            <div class="mt-2 grid gap-2 sm:grid-cols-3">
                <label class="grid gap-1 text-caption text-muted-foreground">
                    Fireteams or flights
                    <NativeSelect :model-value="tristate(company.flights)" :disabled="busy" data-testid="flights-policy-grouping" @update:model-value="(value) => setPolicy('flights', value)">
                        <option value="">Each section chooses</option>
                        <option value="yes">Flights on every section</option>
                        <option value="no">Fireteams on every section</option>
                    </NativeSelect>
                </label>
                <label class="grid gap-1 text-caption text-muted-foreground">
                    Flights
                    <NativeSelect :model-value="tristate(company.show)" :disabled="busy" data-testid="flights-policy-show" @update:model-value="(value) => setPolicy('show', value)">
                        <option value="">Each section chooses</option>
                        <option value="yes">Shown on every section</option>
                        <option value="no">Hidden on every section</option>
                    </NativeSelect>
                </label>
                <label class="grid gap-1 text-caption text-muted-foreground">
                    Order
                    <NativeSelect :model-value="company.order ?? ''" :disabled="busy" data-testid="flights-policy-order" @update:model-value="(value) => setPolicy('order', value)">
                        <option value="">Each section chooses</option>
                        <option value="leaders_first">Flight leads above the rest</option>
                    </NativeSelect>
                </label>
            </div>
        </div>
        <div v-else class="pb-3.5" />
    </section>
</template>
