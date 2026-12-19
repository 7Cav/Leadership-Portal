<script setup>
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { PhCrosshair } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson } from '@/lib/postJson';

// What a company or platoon flies or drives (19DEC26), on Unit settings' Roll call tab: its leadership ticks aviation,
// armor or combined arms. A unit ticked, or under a unit ticked, keeps approved airframes or vehicles; a unit that
// plays DCS does without a tick. A save answers both this panel and the airframes list, which a tick shows or hides.
const props = defineProps({
    // `{ aviation, armor, combinedArms, inherited: { aviation, armor, combinedArms, from } | null, dcs, canEdit }` from `SectionAirframes::armsProps()`.
    arms: { type: Object, required: true },
    unitId: { type: Number, required: true },
});
const emit = defineEmits(['saved']);

const ARMS = [
    { key: 'aviation', label: 'Aviation' },
    { key: 'armor', label: 'Armor' },
    { key: 'combinedArms', label: 'Combined arms' },
];

const current = ref(props.arms);
const ticked = ref(pick(props.arms));
const saving = ref(false);

watch(
    () => props.arms,
    (value) => {
        current.value = value;
        ticked.value = pick(value);
    },
);

function pick(value) {
    return { aviation: Boolean(value.aviation), armor: Boolean(value.armor), combinedArms: Boolean(value.combinedArms) };
}

const names = (value) => ARMS.filter((arm) => value[arm.key]).map((arm) => arm.label.toLowerCase());
const changed = computed(() => ARMS.some((arm) => ticked.value[arm.key] !== Boolean(current.value[arm.key])));
const note = computed(() => {
    const { inherited, dcs } = current.value;
    if (inherited) return `${inherited.from} is ticked ${names(inherited).join(' and ')}, so this unit keeps airframes or vehicles too.`;
    if (dcs) return 'This unit plays DCS, so it keeps airframes without a tick.';

    return 'Tick what this unit flies or drives. It then gets approved airframes or vehicles below.';
});

async function save() {
    saving.value = true;
    try {
        const body = { aviation: ticked.value.aviation, armor: ticked.value.armor, combined_arms: ticked.value.combinedArms };
        const result = await postJson(`/roster/${props.unitId}/arms`, body).catch(unreachable);
        if (result.ok && result.data?.arms) {
            current.value = result.data.arms;
            ticked.value = pick(result.data.arms);
            toast.success('Saved');
            emit('saved', result.data);
        } else {
            toast.error('Could not save', { description: messageFor(result) });
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <section class="rounded-lg border border-border p-4" data-testid="unit-arms">
        <h2 class="flex items-center gap-2 text-body font-semibold"><PhCrosshair class="size-4" aria-hidden="true" />What this unit flies or drives</h2>
        <p class="mt-1 text-body text-muted-foreground" data-testid="unit-arms-note">{{ note }}</p>

        <form class="mt-3 grid gap-3" @submit.prevent="save">
            <div class="flex flex-wrap gap-x-5 gap-y-2">
                <Label v-for="arm in ARMS" :key="arm.key" class="flex items-center gap-2 text-compact font-normal">
                    <Checkbox
                        :model-value="ticked[arm.key]"
                        :disabled="!current.canEdit || saving"
                        :data-testid="`unit-arms-${arm.key}`"
                        @update:model-value="(value) => (ticked = { ...ticked, [arm.key]: value === true })"
                    />
                    {{ arm.label }}
                </Label>
            </div>
            <div v-if="current.canEdit">
                <Button variant="primary" type="submit" size="sm" :disabled="saving || !changed" data-testid="unit-arms-save">Save</Button>
            </div>
        </form>
    </section>
</template>
