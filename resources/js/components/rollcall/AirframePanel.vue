<script setup>
import { computed, ref } from 'vue';
import RankInsignia from '@/components/RankInsignia.vue';
import { PhAirplaneTilt, PhCaretDown, PhCircleNotch, PhTruck } from '@phosphor-icons/vue';
import { NativeSelect } from '@/components/ui/native-select';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson } from '@/lib/postJson';
import { fullName } from '@/lib/rollcall';

// Airframes and vehicles (17DEC26), on the roll call beside the fireteams: the section's leaders pick each trooper's
// airframe or vehicle from the approved list their platoon, or a unit above it, keeps on the roster's Admin tab. The post
// prints it as `{{airframe}}`. Every pick is saved at once; the server answers the trooper's pick as it now stands,
// which the page takes as it is (`updated`).
const props = defineProps({
    sectionId: { type: Number, required: true },
    // The rollcall rows in the order the post lists them: `[{ id, name, rankShort, airframe, ... }]`.
    troopers: { type: Array, required: true },
    // `{ kind, label, options, owner: { id, designation }, canEdit }` from `SectionAirframes::rollcallProps()`.
    airframes: { type: Object, required: true },
    // False during a view-as preview, which changes nothing.
    editable: { type: Boolean, default: true },
    disabledReason: { type: String, default: null },
});

const emit = defineEmits(['updated']);

const busy = ref(null);
const error = ref(null);
const open = ref(false);
// Bumped when a pick is refused, so each select redraws with the value the server still holds.
const revision = ref(0);

const canEdit = computed(() => props.editable && props.airframes.canEdit);
const readOnlyNote = computed(() => {
    if (props.disabledReason) return props.disabledReason;

    return props.airframes.canEdit ? null : `Only the leaders who command this section can set ${plural.value}`;
});
const word = computed(() => props.airframes.label.toLowerCase());
const plural = computed(() => `${word.value}s`);
// The code a template prints the pick with: `{{airframe}}`, or `{{vehicle}}` for a vehicle list (the same value).
const code = computed(() => `{{${props.airframes.kind === 'vehicle' ? 'vehicle' : 'airframe'}}}`);
const picked = computed(() => props.troopers.filter((trooper) => trooper.airframe).length);
// A pick whose name has since left the list stays shown, marked, until a leader picks another.
const offList = (trooper) => Boolean(trooper.airframe) && !props.airframes.options.includes(trooper.airframe);

async function pick(trooper, value) {
    const airframe = value === '' ? null : value;
    if (!canEdit.value || airframe === (trooper.airframe ?? null)) return;
    busy.value = trooper.id;
    error.value = null;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/airframes`, { trooper_id: trooper.id, airframe }).catch(unreachable);
        if (result.ok && result.data) emit('updated', result.data);
        else {
            error.value = messageFor(result);
            revision.value++;
        }
    } finally {
        busy.value = null;
    }
}
</script>

<template>
    <section aria-labelledby="airframes-title" class="mt-5 rounded-lg border border-border bg-card text-compact" data-testid="airframes">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-4 pt-3.5">
            <h3 id="airframes-title" class="flex items-center gap-2 font-semibold">
                <component :is="airframes.kind === 'vehicle' ? PhTruck : PhAirplaneTilt" class="size-4 text-muted-foreground" aria-hidden="true" />{{ airframes.label }}s
            </h3>
            <PhCircleNotch v-if="busy !== null" class="size-3.5 animate-spin text-muted-foreground" aria-label="Saving" />
            <span v-if="readOnlyNote" class="ml-auto text-caption text-muted-foreground" data-testid="airframes-read-only">{{ readOnlyNote }}</span>
        </div>
        <p class="px-4 pt-0.5 text-caption text-muted-foreground" data-testid="airframes-summary">
            {{ picked }} of {{ troopers.length }} picked from the {{ airframes.owner.designation }} list. The post prints them as <code>{{ code }}</code>.
        </p>

        <p v-if="error" role="alert" class="mx-4 mt-3 rounded-md bg-destructive/10 px-2.5 py-1.5 text-destructive" data-testid="airframes-error">{{ error }}</p>

        <button
            type="button"
            class="mx-4 mt-3 mb-3.5 inline-flex items-center gap-1.5 text-caption font-medium text-foreground hover:underline"
            :aria-expanded="open"
            aria-controls="airframes-list"
            data-testid="airframes-toggle"
            @click="open = !open"
        >
            <PhCaretDown :class="['size-3.5 transition-transform', open ? '' : '-rotate-90']" aria-hidden="true" />
            {{ canEdit ? `Choose ${plural}` : `${airframes.label}s` }}
        </button>
        <ul v-show="open" id="airframes-list" :key="revision" class="mx-2 mb-2 divide-y divide-border" data-testid="airframes-list">
            <li
                v-for="trooper in troopers"
                :key="trooper.id"
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-2 py-1.5"
                :data-testid="`airframe-${trooper.id}`"
            >
                <span class="flex min-w-[11rem] flex-1 items-center gap-2">
                    <RankInsignia :rank="trooper.rankShort ?? null" />
                    <span class="truncate">{{ fullName(trooper) }}</span>
                </span>
                <div class="w-56 max-w-full shrink-0">
                    <NativeSelect
                        :model-value="trooper.airframe ?? ''"
                        :aria-label="`${airframes.label} for ${fullName(trooper)}`"
                        :disabled="!canEdit || busy !== null"
                        :title="readOnlyNote ?? undefined"
                        data-testid="airframe-pick"
                        @update:model-value="(value) => pick(trooper, value)"
                    >
                        <option value="">No {{ word }}</option>
                        <option v-if="offList(trooper)" :value="trooper.airframe">{{ trooper.airframe }} (no longer on the list)</option>
                        <option v-for="name in airframes.options" :key="name" :value="name">{{ name }}</option>
                    </NativeSelect>
                </div>
            </li>
        </ul>
    </section>
</template>
