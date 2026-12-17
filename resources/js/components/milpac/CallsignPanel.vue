<script setup>
import { computed, ref } from 'vue';
import { PhLockSimple } from '@phosphor-icons/vue';
import MilpacPanel from '@/components/milpac/MilpacPanel.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { postJson } from '@/lib/postJson';

// A trooper's aviator callsign (17DEC26) in the AO of their primary unit, which `{{wings_callsign}}` prints on the roll
// call, with the story of where it comes from or "Unknown". Only the AO's staff (its HQ, anyone above it, Admins) get
// the story from the server and may change either; everyone else who sees the trooper sees the callsign. A callsign
// asks for wings earned in the AO's game, unless the HQ gives it without them. The callsigns they hold in other AOs are
// listed, never their stories. The server answers the panel as it now stands, which replaces what is shown.
const props = defineProps({
    trooperId: { type: Number, required: true },
    // `TrooperCallsigns::panelProps()`: `{ ao: { game, unit, staff } | null, callsign, hasStory, story, storyUnknown,
    // hasWings, wingsOverride, others: [{ game, callsign }], isStaff, canEdit, maxCallsign, maxStory }`.
    callsign: { type: Object, required: true },
});

const state = ref(props.callsign);
const editing = ref(false);
const saving = ref(false);
const error = ref(null);
const form = ref({ callsign: '', story: '', storyUnknown: false, wingsOverride: false });

const shown = computed(() => state.value);
const staff = computed(() => shown.value.ao?.staff ?? 'AO HQ');
const needsOverride = computed(() => shown.value.hasWings === false);

function open() {
    form.value = {
        callsign: shown.value.callsign ?? '',
        story: shown.value.story ?? '',
        storyUnknown: Boolean(shown.value.storyUnknown),
        wingsOverride: Boolean(shown.value.wingsOverride),
    };
    error.value = null;
    editing.value = true;
}

async function save(clear = false) {
    saving.value = true;
    error.value = null;
    const body = clear
        ? { callsign: null, story: null, story_unknown: false, wings_override: false }
        : { callsign: form.value.callsign, story: form.value.storyUnknown ? null : form.value.story, story_unknown: form.value.storyUnknown, wings_override: form.value.wingsOverride };
    try {
        const result = await postJson(`/troopers/${props.trooperId}/callsign`, body).catch(unreachable);
        if (result.ok && result.data?.callsign) {
            state.value = result.data.callsign;
            editing.value = false;
        } else {
            error.value = messageFor(result);
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <MilpacPanel title="Aviator callsign" data-testid="callsign-panel">
        <div class="flex flex-col gap-3 px-4 py-3 text-compact">
            <template v-if="!editing">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p v-if="shown.callsign" class="truncate text-section font-semibold" data-testid="callsign-value">{{ shown.callsign }}</p>
                        <p v-else class="text-muted-foreground" data-testid="callsign-none">No callsign yet</p>
                        <p v-if="shown.ao" class="text-caption text-muted-foreground" data-testid="callsign-ao">{{ shown.ao.game }} · {{ shown.ao.unit }}</p>
                    </div>
                    <Button v-if="shown.canEdit" size="sm" variant="secondary" data-testid="callsign-edit" @click="open">{{ shown.callsign ? 'Edit' : 'Add callsign' }}</Button>
                </div>

                <div v-if="shown.isStaff && shown.callsign" data-testid="callsign-story">
                    <p class="text-caption text-muted-foreground">Where it comes from</p>
                    <p v-if="shown.storyUnknown" class="text-muted-foreground">Unknown</p>
                    <p v-else-if="shown.story" class="whitespace-pre-line break-words">{{ shown.story }}</p>
                    <p v-else class="text-muted-foreground">No story yet</p>
                    <p v-if="shown.wingsOverride" class="mt-1 text-caption text-muted-foreground" data-testid="callsign-override">Given without wings</p>
                </div>
                <p v-else-if="shown.callsign && shown.hasStory" class="inline-flex items-center gap-1.5 text-caption text-muted-foreground" data-testid="callsign-story-private">
                    <PhLockSimple class="size-3.5" aria-hidden="true" />The story behind it is kept with {{ staff }}.
                </p>
            </template>

            <form v-else class="flex flex-col gap-3" data-testid="callsign-form" @submit.prevent="save()">
                <label class="flex flex-col gap-1">
                    <span class="font-medium">Callsign</span>
                    <Input v-model="form.callsign" :maxlength="shown.maxCallsign" autocomplete="off" data-testid="callsign-input" />
                </label>

                <label class="flex flex-col gap-1">
                    <span class="font-medium">Where does it come from?</span>
                    <Textarea v-model="form.story" :maxlength="shown.maxStory" :disabled="form.storyUnknown" rows="4" data-testid="callsign-story-input" />
                </label>
                <label class="inline-flex items-center gap-2">
                    <Checkbox v-model="form.storyUnknown" data-testid="callsign-unknown" />
                    Unknown
                </label>

                <div v-if="needsOverride" class="flex flex-col gap-1.5 rounded-md border border-border bg-muted/40 p-3" data-testid="callsign-no-wings">
                    <p>Their milpac shows no wings earned in {{ shown.ao?.game }}.</p>
                    <label class="inline-flex items-center gap-2">
                        <Checkbox v-model="form.wingsOverride" data-testid="callsign-override-input" />
                        Give a callsign without wings
                    </label>
                </div>

                <p class="inline-flex items-start gap-1.5 text-caption text-muted-foreground" data-testid="callsign-privacy">
                    <PhLockSimple class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                    <span>Only {{ staff }} can read the story. The roll call and forum posts show the callsign only.</span>
                </p>

                <p v-if="error" class="text-caption text-destructive" role="alert" data-testid="callsign-error">{{ error }}</p>

                <div class="flex flex-wrap gap-2">
                    <Button variant="primary" size="sm" type="submit" :disabled="saving" data-testid="callsign-save">Save</Button>
                    <Button variant="secondary" size="sm" type="button" :disabled="saving" @click="editing = false">Cancel</Button>
                    <Button v-if="shown.callsign" variant="ghost" size="sm" type="button" class="ml-auto" :disabled="saving" data-testid="callsign-remove" @click="save(true)">Remove callsign</Button>
                </div>
            </form>

            <div v-if="shown.others.length" class="border-t border-border pt-2" data-testid="callsign-others">
                <p class="text-caption text-muted-foreground">In other AOs</p>
                <ul>
                    <li v-for="other in shown.others" :key="other.game">{{ other.callsign }} <span class="text-muted-foreground">· {{ other.game }}</span></li>
                </ul>
            </div>
        </div>
    </MilpacPanel>
</template>
