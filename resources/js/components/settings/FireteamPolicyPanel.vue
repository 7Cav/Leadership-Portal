<script setup>
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { PhCircleNotch, PhUsersFour } from '@phosphor-icons/vue';
import { NativeSelect } from '@/components/ui/native-select';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson } from '@/lib/postJson';

// A company's fireteam and flight policy on Unit settings (18DEC26), the same four choices the roll call's Fireteams
// panel offers its commander, for every section in the company. The write takes a section and finds its company
// (`sectionId`, one of the company's sections). The whole policy goes each time; the server answers that section's
// fireteams, whose `company` is the policy as it now stands.
const props = defineProps({
    // `{ id, designation, show, order, slAslLead, flights, sectionId }` from `UnitSettingsController::fireteamPolicy()`.
    policy: { type: Object, required: true },
});

const emit = defineEmits(['saved']);

const current = ref({ ...props.policy });
const busy = ref(false);
// Bumped when a change is refused, so each select redraws with the value the server still holds.
const revision = ref(0);

const POLICY_SHOW = { '': null, shown: true, hidden: false };
const showValue = () => (current.value.show === true ? 'shown' : current.value.show === false ? 'hidden' : '');

async function set(field, raw) {
    if (busy.value) return;
    const policy = { show: current.value.show ?? null, order: current.value.order ?? null, sl_asl_lead: current.value.slAslLead ?? false, flights: current.value.flights ?? null };
    if (field === 'show') policy.show = POLICY_SHOW[raw] ?? null;
    if (field === 'flights') policy.flights = { yes: true, no: false }[raw] ?? null;
    if (field === 'order') policy.order = raw || null;
    if (field === 'sl_asl_lead') policy.sl_asl_lead = raw === 'yes';

    busy.value = true;
    try {
        const result = await postJson(`/rollcall/${props.policy.sectionId}/fireteams/policy`, policy).catch(unreachable);
        const company = result.data?.fireteams?.company;
        if (result.ok && company) {
            current.value = { ...current.value, ...company };
            toast.success('Saved');
            emit('saved');
        } else {
            toast.error('Could not change the company policy', { description: messageFor(result) });
            revision.value++;
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section class="rounded-lg border border-border bg-card p-4" data-testid="fireteam-policy">
        <h2 class="flex items-center gap-2 font-semibold">
            <PhUsersFour class="size-4" aria-hidden="true" />Fireteams and flights
            <PhCircleNotch v-if="busy" class="size-3.5 animate-spin text-muted-foreground" aria-label="Saving" />
        </h2>
        <p class="mt-1 text-compact text-muted-foreground">For every section in {{ current.designation }}. A choice left to the sections is made on their roll call.</p>
        <div :key="revision" class="mt-3 grid gap-3 sm:grid-cols-2">
            <label class="grid gap-1 text-caption text-muted-foreground">
                Fireteams or flights
                <NativeSelect :model-value="current.flights === true ? 'yes' : current.flights === false ? 'no' : ''" :disabled="busy" data-testid="fireteam-policy-grouping" @update:model-value="(value) => set('flights', value)">
                    <option value="">Each section chooses</option>
                    <option value="yes">Flights on every section</option>
                    <option value="no">Fireteams on every section</option>
                </NativeSelect>
            </label>
            <label class="grid gap-1 text-caption text-muted-foreground">
                Fireteam leaders
                <NativeSelect :model-value="showValue()" :disabled="busy" data-testid="fireteam-policy-show" @update:model-value="(value) => set('show', value)">
                    <option value="">Each section chooses</option>
                    <option value="shown">Shown on every section</option>
                    <option value="hidden">Hidden on every section</option>
                </NativeSelect>
            </label>
            <label class="grid gap-1 text-caption text-muted-foreground">
                Order
                <NativeSelect :model-value="current.order ?? ''" :disabled="busy" data-testid="fireteam-policy-order" @update:model-value="(value) => set('order', value)">
                    <option value="">Each section chooses</option>
                    <option value="leaders_first">All fireteam leaders above the rest</option>
                </NativeSelect>
            </label>
            <label class="grid gap-1 text-caption text-muted-foreground">
                SL and ASL can lead a fireteam
                <NativeSelect :model-value="current.slAslLead ? 'yes' : 'no'" :disabled="busy" data-testid="fireteam-policy-sl-asl" @update:model-value="(value) => set('sl_asl_lead', value)">
                    <option value="no">No, they stay above the fireteams</option>
                    <option value="yes">Yes, on every section</option>
                </NativeSelect>
            </label>
        </div>
    </section>
</template>
