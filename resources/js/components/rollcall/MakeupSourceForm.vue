<script setup>
import { computed, watch } from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { forumDateTime } from '@/lib/forumDate';
import { CONFIRMED_GRADUATION_POST, CONFIRMED_S7, eventsFor } from '@/lib/makeups';

// What a make-up marked by hand stands for (#661): the kind, then the practice, event or note that backs it. The kinds
// come from the server (`makeupChoices`, `MakeupSources::choices()`): one the section's accountability options do not
// count is shown, disabled, with the reason, so the leader knows why it is not on offer. A class always asks how it was
// confirmed (13DEC26: with S7, or from the graduation post with its link). The model is the form state `emptyBasis()`.
const props = defineProps({
    choices: { type: Object, required: true },
    // The trooper's name, for the labels.
    name: { type: String, required: true },
    // A unique prefix for the inputs' ids.
    idPrefix: { type: String, default: 'makeup' },
});

const basis = defineModel({ type: Object, required: true });

const kinds = computed(() => props.choices.kinds ?? []);
const events = computed(() => eventsFor(basis.value.kind, props.choices.events ?? []));
const practices = computed(() => props.choices.practices ?? []);
const notOnCalendar = computed(() => (basis.value.kind === 'class' || basis.value.kind === 'event') && events.value.length === 0);
const id = (part) => `${props.idPrefix}-${part}`;

// A change of kind starts its fields over, so nothing picked for one kind is sent with another.
watch(
    () => basis.value.kind,
    (kind, was) => {
        if (was === undefined || kind === was) return;
        Object.assign(basis.value, { section_id: null, event_id: null, note: '', confirmed: null, link: '' });
    },
);

const eventWhen = (event) => forumDateTime(event.start);
</script>

<template>
    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4 text-compact" data-testid="makeup-source-form">
        <fieldset class="min-w-0">
            <legend class="mb-1.5 font-medium">What did {{ name }} make up at?</legend>
            <div class="grid gap-1">
                <label
                    v-for="option in kinds"
                    :key="option.kind"
                    class="flex items-start gap-2.5 rounded-md px-2 py-1.5"
                    :class="option.allowed ? 'cursor-pointer hover:bg-muted has-[:checked]:bg-muted' : 'cursor-not-allowed text-muted-foreground'"
                    :title="option.reason ?? undefined"
                    :data-kind="option.kind"
                    :data-allowed="option.allowed || undefined"
                >
                    <input v-model="basis.kind" type="radio" class="mt-0.5 size-4" :name="id('kind')" :value="option.kind" :disabled="!option.allowed" />
                    <span class="min-w-0">
                        <span class="block font-medium">{{ option.label }}</span>
                        <span v-if="!option.allowed" class="block text-caption" data-testid="makeup-kind-refused">{{ option.reason }}</span>
                    </span>
                </label>
            </div>
        </fieldset>

        <div v-if="basis.kind === 'sp'" class="grid gap-1.5">
            <Label :for="id('section')">Section</Label>
            <NativeSelect v-if="practices.length" :id="id('section')" v-model="basis.section_id" data-testid="makeup-section">
                <option :value="null" disabled>Pick the section</option>
                <option v-for="item in practices" :key="item.sectionId" :value="item.sectionId">{{ item.designation }}</option>
            </NativeSelect>
            <p v-else class="text-muted-foreground" data-testid="makeup-no-sections">No other section's practice counts as a make-up here.</p>
        </div>

        <fieldset v-if="['operation', 'ftx', 'class', 'event'].includes(basis.kind)" class="grid min-w-0 gap-1.5" data-testid="makeup-events">
            <legend class="mb-1 font-medium">{{ basis.kind === 'ftx' ? 'FTXs this week' : choices.game ? `${choices.game} calendar this week` : 'Calendar this week' }}</legend>
            <label
                v-for="event in events"
                :key="event.id"
                class="flex cursor-pointer items-start gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted has-[:checked]:bg-muted"
                :data-event="event.id"
            >
                <input v-model="basis.event_id" type="radio" class="mt-0.5 size-4 shrink-0" :name="id('event')" :value="event.id" />
                <span class="min-w-0 flex-1">
                    <span class="block break-words">{{ event.name }}</span>
                    <span class="block text-caption text-muted-foreground tabular-nums">{{ eventWhen(event) }}</span>
                </span>
            </label>
            <p v-if="!events.length" class="text-muted-foreground" data-testid="makeup-no-events">
                {{
                    basis.kind === 'ftx'
                        ? 'No FTX is on the calendar or scheduled by a platoon this week.'
                        : basis.kind === 'operation'
                          ? 'No operation is on the calendar this week.'
                          : 'Nothing of this kind is on the calendar this week.'
                }}
            </p>
        </fieldset>

        <div v-if="basis.kind === 'server_hour' || (notOnCalendar && !basis.event_id)" class="grid gap-1.5">
            <Label :for="id('note')">{{ basis.kind === 'server_hour' ? 'Which server, and which leader was there' : `Name the ${basis.kind === 'class' ? 'class' : 'event'}` }}</Label>
            <Textarea :id="id('note')" v-model="basis.note" rows="2" maxlength="500" data-testid="makeup-note" />
        </div>

        <fieldset v-if="basis.kind === 'class'" class="grid min-w-0 gap-1.5" data-testid="makeup-class-confirm">
            <legend class="mb-1 font-medium">How did you confirm {{ name }} attended?</legend>
            <label class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted has-[:checked]:bg-muted">
                <input v-model="basis.confirmed" type="radio" class="size-4" :name="id('confirmed')" :value="CONFIRMED_S7" />
                Confirmed with S7
            </label>
            <label class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted has-[:checked]:bg-muted">
                <input v-model="basis.confirmed" type="radio" class="size-4" :name="id('confirmed')" :value="CONFIRMED_GRADUATION_POST" />
                Checked the graduation post
            </label>
            <div v-if="basis.confirmed === CONFIRMED_GRADUATION_POST" class="grid min-w-0 gap-1.5 pl-8">
                <Label :for="id('link')">Link to the graduation post</Label>
                <Input :id="id('link')" v-model="basis.link" type="url" inputmode="url" placeholder="https://7cav.us/threads/…" data-testid="makeup-link" />
            </div>
        </fieldset>
    </div>
</template>
