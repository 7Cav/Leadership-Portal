<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhCaretRight } from '@phosphor-icons/vue';
import Guidon from '@/components/Guidon.vue';
import { shownCallsign } from '@/lib/callsign';

// The side card of Unit settings (18DEC26): the unit with its guidon and patch, then every setting the page holds for
// it, one line each, grouped by tab, whichever tab is open. A line opens its tab. Read from the page's own props, so it
// shows what the server holds; the page reloads them after a panel saves.
const props = defineProps({
    // `{ id, type, name, callsign, label, guidon }` from `UnitSettingsController::summary()`.
    unit: { type: Object, required: true },
    // The page's `settings` prop.
    settings: { type: Object, required: true },
    // The page's `can` prop.
    can: { type: Object, required: true },
    // `[{ value, label }]`, the tabs the page shows.
    tabs: { type: Array, required: true },
    current: { type: String, default: undefined },
});

const emit = defineEmits(['pick']);

const TYPES = { regiment: 'Regiment', battalion: 'Battalion', company: 'Company', platoon: 'Platoon', section: 'Section' };
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

const where = (source, from) => (source === 'own' ? 'own rules' : from ? `from ${from}` : 'the default');

const groups = computed(() => {
    const s = props.settings;
    const rows = { attendance: [], rollcall: [], look: [] };

    const acc = s.accountability;
    if (acc) {
        const chosen = acc.options.map((key) => acc.choices.find((choice) => choice.key === key)?.label ?? key);
        rows.attendance.push({
            key: 'counts',
            label: acc.kind === 'makeup' ? 'Counts as a make-up' : 'Counts for HQ accountability',
            value: chosen.length ? chosen.join(', ') : 'Nothing',
            note: where(acc.source, acc.from),
        });
    }
    const platoons = s.accountabilityUnits?.platoons ?? [];
    const sections = s.accountabilityUnits?.sections ?? [];
    if (platoons.length || sections.length) {
        const own = [...platoons, ...sections].filter((child) => child.source === 'own').length;
        rows.attendance.push({
            key: 'under',
            label: 'Units under it',
            value: [platoons.length ? plural(platoons.length, 'platoon HQ') : null, sections.length ? plural(sections.length, 'section') : null].filter(Boolean).join(', '),
            note: own ? `${own} with own rules` : 'all on the default',
        });
    }
    if (s.presenceMinimum) {
        rows.attendance.push({
            key: 'minimum',
            label: 'Practice presence minimum',
            value: `${s.presenceMinimum.minutes} minutes`,
            note: s.presenceMinimum.isDefault ? 'the default' : 'own setting',
        });
    }

    const policy = s.fireteamPolicy;
    if (policy) {
        const each = 'Each section chooses';
        rows.rollcall.push({ key: 'grouping', label: 'Fireteams or flights', value: policy.flights === true ? 'Flights' : policy.flights === false ? 'Fireteams' : each });
        rows.rollcall.push({ key: 'leaders', label: 'Fireteam leaders', value: policy.show === true ? 'Shown' : policy.show === false ? 'Hidden' : each });
    }
    const arms = s.arms;
    if (arms) {
        const names = (value) => [value.aviation && 'Aviation', value.armor && 'Armor', value.combinedArms && 'Combined arms'].filter(Boolean).join(', ');
        const own = names(arms);
        rows.rollcall.push({
            key: 'arms',
            label: 'Flies or drives',
            value: own || (arms.inherited ? names(arms.inherited) : arms.dcs ? 'DCS' : 'Nothing ticked'),
            note: own ? null : arms.inherited ? `from ${arms.inherited.from}` : null,
        });
    }
    const air = s.airframes;
    if (air) {
        const list = air.own ?? air.inherited;
        rows.rollcall.push({
            key: 'airframes',
            label: (list?.kind ?? 'airframe') === 'vehicle' ? 'Approved vehicles' : 'Approved airframes',
            value: list?.items?.length ? list.items.join(', ') : 'None yet',
            note: air.own ? 'own list' : air.inherited ? `from ${air.inherited.from}` : null,
        });
    }

    if (props.can.editGuidon) {
        rows.look.push({ key: 'guidon', label: 'Guidon', value: props.unit.guidon ? 'Made' : 'Not made yet' });
    }
    if (props.can.editPatch && s.patch) {
        const patch = s.patch.current;
        rows.look.push({ key: 'patch', label: 'Patch', value: !patch ? 'None yet' : patch.own ? 'Own patch' : `Shown from ${patch.from}` });
    }

    return props.tabs.map((tab) => ({ ...tab, rows: rows[tab.value] ?? [] })).filter((group) => group.rows.length);
});

const patchUrl = computed(() => props.settings.patch?.current?.url ?? null);
</script>

<template>
    <aside class="h-fit rounded-lg border border-border bg-card" aria-label="Settings at a glance" data-testid="unit-settings-overview">
        <div class="flex items-center gap-3 border-b border-border p-4">
            <div v-if="unit.guidon || patchUrl" class="flex shrink-0 items-center gap-2">
                <Guidon v-if="unit.guidon" :design="unit.guidon" :height="32" />
                <img v-if="patchUrl" :src="patchUrl" alt="" class="h-10 w-auto" data-testid="unit-settings-overview-patch" />
            </div>
            <div class="min-w-0">
                <p class="truncate font-semibold">{{ shownCallsign(unit.callsign) ?? unit.name }}</p>
                <p class="truncate text-caption text-muted-foreground">{{ [TYPES[unit.type], unit.label].filter(Boolean).join(' · ') }}</p>
            </div>
        </div>
        <div v-for="group in groups" :key="group.value" class="border-b border-border px-2 py-2 last:border-b-0">
            <h3 class="px-2 pt-1 pb-1 text-micro font-medium tracking-wide text-muted-foreground uppercase">{{ group.label }}</h3>
            <button
                v-for="row in group.rows"
                :key="row.key"
                type="button"
                class="group flex w-full items-start gap-2 rounded-md px-2 py-1.5 text-left outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                :aria-current="group.value === current ? 'true' : undefined"
                :data-testid="`overview-${row.key}`"
                @click="emit('pick', group.value)"
            >
                <span class="min-w-0 flex-1">
                    <span class="block text-caption text-muted-foreground">{{ row.label }}</span>
                    <span class="block text-compact break-words">{{ row.value }}<span v-if="row.note" class="text-muted-foreground"> · {{ row.note }}</span></span>
                </span>
                <PhCaretRight class="mt-3 size-3.5 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100" aria-hidden="true" />
            </button>
        </div>
        <p class="border-t border-border px-4 py-3 text-caption text-muted-foreground">
            See <Link href="/docs/your-troopers/unit-settings" class="underline underline-offset-2 hover:text-foreground">Unit settings</Link> in the docs for what each one changes.
        </p>
    </aside>
</template>
