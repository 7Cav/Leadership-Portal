<script setup>
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { PhListChecks } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson } from '@/lib/postJson';

// What counts for a unit's accountability: its HQ staff report (battalion, company, platoon) or, on a section, its
// troopers' makeups. A unit with nothing of its own takes its echelon's default. Admins and Regimental HQ staff change a
// battalion's on the org structure page, and they and its battalion HQ staff the units under it (`canEdit`); everyone
// else reads it.
const props = defineProps({
    // `{ kind, options, source, choices: [{ key, label }], canEdit }` from `AccountabilityRules::props()`.
    accountability: { type: Object, required: true },
    unitId: { type: Number, required: true },
    // Inside a unit's group on its parent's Admin tab: no frame of its own.
    nested: { type: Boolean, default: false },
    // Org structure's look (Story 10.20): a plain heading with where the options come from under it, and the options in
    // two columns.
    columns: { type: Boolean, default: false },
});

const emit = defineEmits(['saved']);

const current = ref(props.accountability);
const picked = ref([...props.accountability.options]);
const saving = ref(false);

watch(
    () => props.accountability,
    (value) => {
        current.value = value;
        picked.value = [...value.options];
    },
);

const title = computed(() => {
    if (current.value.kind === 'makeup') return 'What counts as a makeup';

    const hq = { battalion: 'Battalion', company: 'Company', platoon: 'Platoon' }[current.value.type];

    return hq ? `What counts for ${hq} HQ accountability` : 'What counts for staff accountability';
});
const labelOf = (key) => current.value.choices.find((choice) => choice.key === key)?.label ?? key;

function toggle(key, on) {
    picked.value = on ? [...new Set([...picked.value, key])] : picked.value.filter((value) => value !== key);
}

async function send(options, success) {
    saving.value = true;
    try {
        const result = await postJson(`/roster/${props.unitId}/accountability`, { options }).catch(unreachable);
        if (result.ok && result.data?.accountability) {
            current.value = result.data.accountability;
            picked.value = [...current.value.options];
            toast.success(success);
            emit('saved');
        } else {
            toast.error('Could not change what counts', { description: messageFor(result) });
        }
    } finally {
        saving.value = false;
    }
}

function save() {
    if (!picked.value.length) {
        toast.error('Could not change what counts', { description: 'Tick at least one option, or use the default.' });

        return;
    }
    send(picked.value, 'Saved');
}
</script>

<template>
    <section :class="nested ? '' : 'rounded-lg border border-border p-4'" data-testid="accountability">
        <h2 class="flex items-center gap-2 font-semibold" :class="columns ? 'text-body' : 'text-body'">
            <PhListChecks v-if="!columns" class="size-4" aria-hidden="true" />{{ title }}
        </h2>
        <p v-if="columns" class="text-compact text-muted-foreground" data-testid="accountability-source">
            {{ current.source === 'own' ? `Set for this ${current.type ?? 'unit'}` : 'The default' }}
        </p>

        <form v-if="current.canEdit" :class="columns ? 'mt-2 grid gap-x-6 gap-y-2 sm:grid-cols-2' : 'mt-3 grid gap-2'" @submit.prevent="save">
            <div v-for="choice in current.choices" :key="choice.key" class="flex items-center gap-2">
                <Checkbox
                    :id="`accountability-${unitId}-${choice.key}`"
                    :model-value="picked.includes(choice.key)"
                    :data-testid="`accountability-${choice.key}`"
                    @update:model-value="(on) => toggle(choice.key, on === true)"
                />
                <Label :for="`accountability-${unitId}-${choice.key}`" class="font-normal">{{ choice.label }}</Label>
            </div>
            <div class="mt-1 flex flex-wrap gap-2" :class="columns && 'sm:col-span-2'">
                <Button variant="primary" type="submit" size="sm" :disabled="saving">Save</Button>
                <Button
                    v-if="current.source === 'own'"
                    type="button"
                    size="sm"
                    variant="secondary"
                    :disabled="saving"
                    data-testid="accountability-reset"
                    @click="send(null, 'Back to the default')"
                >
                    Use the default
                </Button>
            </div>
        </form>
        <ul v-else class="mt-2 list-disc pl-5 text-body" data-testid="accountability-list">
            <li v-for="key in current.options" :key="key">{{ labelOf(key) }}</li>
        </ul>
    </section>
</template>
