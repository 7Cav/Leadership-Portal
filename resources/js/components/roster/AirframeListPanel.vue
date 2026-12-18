<script setup>
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { PhAirplaneTilt, PhPlus, PhX } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson } from '@/lib/postJson';

// A unit's approved airframes or vehicles (17DEC26), on Unit settings of a company or platoon that flies or drives (ticked
// aviation, armor or combined arms, or plays DCS). Its leadership names what the unit flies or crews; every section
// under it without a list nearer to it then picks one per trooper on the roll call, from this list, and the post prints it as `{{airframe}}`. With no list of its own the unit
// uses the nearest one above it (`inherited`); removing every name goes back to that one.
const props = defineProps({
    // `{ own: { kind, items } | null, inherited: { kind, items, from } | null, canEdit }` from `SectionAirframes::rosterProps()`.
    airframes: { type: Object, required: true },
    unitId: { type: Number, required: true },
});

const emit = defineEmits(['saved']);

// At most this many names, each this long, as the server's `AirframeList`.
const MAX_ITEMS = 40;
const MAX_NAME = 40;

const current = ref(props.airframes);
const kind = ref(props.airframes.own?.kind ?? props.airframes.inherited?.kind ?? 'airframe');
const items = ref([...(props.airframes.own?.items ?? [])]);
const draft = ref('');
const saving = ref(false);

watch(
    () => props.airframes,
    (value) => reset(value),
);

function reset(value) {
    current.value = value;
    kind.value = value.own?.kind ?? value.inherited?.kind ?? 'airframe';
    items.value = [...(value.own?.items ?? [])];
}

const word = (value) => (value === 'vehicle' ? 'vehicle' : 'airframe');
const changed = computed(() => {
    const own = current.value.own;
    if (!own) return items.value.length > 0;

    return own.kind !== kind.value || own.items.join('\n') !== items.value.join('\n');
});
const note = computed(() => {
    const { own, inherited } = current.value;
    if (own) return 'The sections under this unit pick from this list for each trooper on the roll call, unless a unit nearer to them has its own.';
    if (inherited) return `Uses the ${inherited.from} list: ${inherited.items.join(', ')}. Add names here to give this unit its own.`;

    return 'No list here or above, so the roll call has no airframes or vehicles to pick. Add the ones this unit flies or crews.';
});

function add() {
    const name = draft.value.replace(/\s+/g, ' ').trim();
    if (!name) return;
    if (name.length > MAX_NAME) {
        toast.error('Name too long', { description: `Keep each name to ${MAX_NAME} characters or fewer.` });

        return;
    }
    if (items.value.some((item) => item.toLowerCase() === name.toLowerCase())) {
        draft.value = '';

        return;
    }
    if (items.value.length >= MAX_ITEMS) {
        toast.error('List is full', { description: `Keep the list to ${MAX_ITEMS} names or fewer.` });

        return;
    }
    items.value = [...items.value, name];
    draft.value = '';
}

const remove = (name) => (items.value = items.value.filter((item) => item !== name));

async function send(list, success) {
    saving.value = true;
    try {
        const result = await postJson(`/roster/${props.unitId}/airframes`, { kind: kind.value, items: list }).catch(unreachable);
        if (result.ok && result.data?.airframes) {
            reset(result.data.airframes);
            toast.success(success);
            emit('saved');
        } else {
            toast.error('Could not save the list', { description: messageFor(result) });
        }
    } finally {
        saving.value = false;
    }
}

function save() {
    // A name typed but not added yet goes in with the save.
    if (draft.value.trim()) add();
    send(items.value, 'List saved');
}
</script>

<template>
    <section class="rounded-lg border border-border p-4" data-testid="airframe-list">
        <h2 class="flex items-center gap-2 text-body font-semibold"><PhAirplaneTilt class="size-4" aria-hidden="true" />Airframes and vehicles</h2>
        <p class="mt-1 text-body text-muted-foreground" data-testid="airframe-list-note">{{ note }}</p>

        <form class="mt-3 grid gap-3" @submit.prevent="save">
            <div class="flex flex-wrap items-center gap-2">
                <span id="airframe-kind-label" class="text-caption text-muted-foreground">This list names</span>
                <div class="inline-flex gap-0.5 rounded-md bg-muted p-0.5" role="group" aria-labelledby="airframe-kind-label" data-testid="airframe-kind">
                    <button
                        v-for="option in [{ value: 'airframe', label: 'Airframes' }, { value: 'vehicle', label: 'Vehicles' }]"
                        :key="option.value"
                        type="button"
                        class="inline-flex h-[26px] items-center rounded-sm px-2.5 text-caption font-medium text-muted-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-[0_0_0_1px_var(--border)]"
                        :aria-pressed="kind === option.value"
                        @click="kind = option.value"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </div>

            <ul v-if="items.length" class="flex flex-wrap gap-1.5" data-testid="airframe-items">
                <li v-for="name in items" :key="name" class="inline-flex items-center gap-1 rounded-md border border-border py-0.5 pr-0.5 pl-2 text-compact">
                    {{ name }}
                    <button
                        type="button"
                        class="rounded-sm p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        :aria-label="`Remove ${name}`"
                        data-testid="airframe-item-remove"
                        @click="remove(name)"
                    >
                        <PhX class="size-3" aria-hidden="true" />
                    </button>
                </li>
            </ul>

            <div class="flex flex-wrap items-end gap-2">
                <div class="grid gap-1">
                    <Label for="airframe-new">Add {{ word(kind) }}</Label>
                    <Input
                        id="airframe-new"
                        v-model="draft"
                        class="w-56"
                        :maxlength="MAX_NAME"
                        :placeholder="kind === 'vehicle' ? 'Such as M1A2 Abrams' : 'Such as F-15E'"
                        data-testid="airframe-new"
                        @keydown.enter.prevent="add"
                    />
                </div>
                <Button type="button" size="sm" variant="secondary" :disabled="!draft.trim()" data-testid="airframe-add" @click="add"><PhPlus />Add</Button>
            </div>

            <div class="flex flex-wrap gap-2">
                <Button variant="primary" type="submit" size="sm" :disabled="saving || (!changed && !draft.trim())" data-testid="airframe-save">Save</Button>
                <Button
                    v-if="current.own"
                    type="button"
                    size="sm"
                    variant="secondary"
                    :disabled="saving"
                    data-testid="airframe-list-remove"
                    @click="send([], current.inherited ? `Back to the ${current.inherited.from} list` : 'List removed')"
                >
                    {{ current.inherited ? `Use the ${current.inherited.from} list` : 'Remove the list' }}
                </Button>
            </div>
        </form>
    </section>
</template>
