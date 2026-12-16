<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { PhX } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import RecordFlyout from '@/components/patterns/RecordFlyout.vue';
import { onHttpException } from '@/lib/httpError';
import { splitTags } from '@/lib/gameTags';

// Add or edit a game (#388), in the flyout of Games and servers (Story 10.19): name, short name, the player ID kinds,
// what reads its attendance, its calendar tags (#751) and its forum calendars. A game in use can be retired, not
// deleted, and the flyout says so. `id_kinds` is the list of kinds the game asks for ("Steam ID", "Epic ID"), the first
// the default; `event_tags` is typed as one line, separated by commas, and sent as a list; each kind's forum calendars
// are typed the same way, as links or ids, and sent as `event_calendars: { operation, class, ftx }`.
const props = defineProps({
    // The game being edited, or null to add one.
    game: { type: Object, default: null },
    interfaces: { type: Array, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });

const CALENDAR_KINDS = [
    { value: 'operation', label: 'Operations' },
    { value: 'class', label: 'Classes' },
    { value: 'ftx', label: 'FTX' },
];
const blankCalendars = () => Object.fromEntries(CALENDAR_KINDS.map((kind) => [kind.value, '']));
// The forum calendars fold under the calendar tags, open when the game names any (or one of them has an error).
const calendarsOpen = ref(false);
const form = useForm({ name: '', abbreviation: '', id_kinds: [''], interface: 'none', event_tags: '', event_calendars: blankCalendars() });

// Each time the flyout opens it starts from the game, or blank for a new one.
watch(
    () => [open.value, props.game?.id],
    ([isOpen]) => {
        if (!isOpen) return;
        form.clearErrors();
        const game = props.game;
        form.name = game?.name ?? '';
        form.abbreviation = game?.abbreviation ?? '';
        form.id_kinds = game ? [...game.idKinds] : [''];
        form.interface = game?.interface ?? 'none';
        form.event_tags = (game?.eventTags ?? []).join(', ');
        form.event_calendars = Object.fromEntries(CALENDAR_KINDS.map((kind) => [kind.value, (game?.eventCalendars?.[kind.value] ?? []).join(', ')]));
        calendarsOpen.value = CALENDAR_KINDS.some((kind) => form.event_calendars[kind.value] !== '');
    },
    { immediate: true },
);

const addKind = () => form.id_kinds.push('');
const removeKind = (index) => form.id_kinds.splice(index, 1);

// The server names a kind error by its row (`id_kinds.1`) or for the whole list (`id_kinds`, e.g. a kind in use).
const kindError = computed(() => Object.entries(form.errors).find(([key]) => key === 'id_kinds' || key.startsWith('id_kinds.'))?.[1]);
const tagError = computed(() => Object.entries(form.errors).find(([key]) => key === 'event_tags' || key.startsWith('event_tags.'))?.[1]);
// A calendar error, by kind (`event_calendars.ftx.0`), or for the whole set (`event_calendars`).
const calendarKindsWithErrors = computed(() => Object.keys(form.errors).some((key) => key.startsWith('event_calendars')));
const calendarError = (kind) => Object.entries(form.errors).find(([key]) => key === `event_calendars.${kind}` || key.startsWith(`event_calendars.${kind}.`) || key === 'event_calendars')?.[1];

function submit() {
    const editing = props.game;
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
        onHttpException: onHttpException(editing ? 'The game was not saved' : 'The game was not added', (message) => toast.error(message)),
    };
    const sent = form.transform((data) => ({
        ...data,
        event_tags: splitTags(data.event_tags),
        event_calendars: Object.fromEntries(CALENDAR_KINDS.map((kind) => [kind.value, splitTags(data.event_calendars[kind.value] ?? '')])),
    }));
    if (editing) sent.patch(`/settings/games/${editing.id}`, options);
    else sent.post('/settings/games', options);
}
</script>

<template>
    <RecordFlyout v-model:open="open" :title="game ? `Edit ${game.name}` : 'Add a game'" kind="Game">
        <form id="game-form" data-testid="game-form" class="space-y-4" @submit.prevent="submit">
            <div class="grid grid-cols-[minmax(0,1fr)_96px] gap-3">
                <div class="grid gap-1.5">
                    <Label for="game-name">Name</Label>
                    <Input id="game-name" v-model="form.name" data-testid="game-name" autocomplete="off" placeholder="Hell Let Loose" :aria-invalid="!!form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="game-abbreviation">Short</Label>
                    <Input
                        id="game-abbreviation"
                        :model-value="form.abbreviation"
                        data-testid="game-abbreviation"
                        class="font-mono uppercase"
                        maxlength="6"
                        autocomplete="off"
                        aria-describedby="game-abbreviation-help"
                        :aria-invalid="!!form.errors.abbreviation"
                        @update:model-value="(value) => (form.abbreviation = String(value).toUpperCase())"
                    />
                </div>
            </div>
            <p v-if="form.errors.name" class="-mt-2 text-caption text-destructive" data-testid="error-name">{{ form.errors.name }}</p>
            <p id="game-abbreviation-help" class="-mt-2 text-caption text-muted-foreground">
                The short name shows on Org structure, 2 to 6 letters or digits.<template v-if="!game"> Left blank, it is made from the name.</template>
            </p>
            <p v-if="form.errors.abbreviation" class="-mt-2 text-caption text-destructive" data-testid="error-abbreviation">{{ form.errors.abbreviation }}</p>

            <fieldset class="grid gap-1.5">
                <legend class="mb-1.5 text-body font-medium">Player ID kinds</legend>
                <div v-for="(kind, index) in form.id_kinds" :key="index" class="flex items-center gap-2">
                    <Input
                        v-model="form.id_kinds[index]"
                        :data-testid="`game-id_kind-${index}`"
                        :aria-label="`Player ID kind ${index + 1}`"
                        :placeholder="index ? 'Epic ID' : 'Steam ID'"
                        autocomplete="off"
                        :aria-invalid="!!kindError"
                    />
                    <span v-if="index === 0" class="w-16 shrink-0 text-caption text-muted-foreground">Default</span>
                    <Button
                        v-else
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="w-16 shrink-0 text-muted-foreground"
                        :data-testid="`remove-kind-${index}`"
                        :aria-label="`Remove ${kind || `kind ${index + 1}`}`"
                        @click="removeKind(index)"
                    >
                        <PhX aria-hidden="true" />
                    </Button>
                </div>
                <div><Button type="button" variant="link" size="sm" class="px-0" data-testid="add-kind" @click="addKind">Add a kind</Button></div>
                <p v-if="kindError" class="text-caption text-destructive" data-testid="error-id_kinds">{{ kindError }}</p>
            </fieldset>

            <div class="grid gap-1.5">
                <Label for="game-interface">Attendance read by</Label>
                <NativeSelect id="game-interface" v-model="form.interface" data-testid="game-interface" :aria-invalid="!!form.errors.interface">
                    <option v-for="option in interfaces" :key="option.value" :value="option.value">{{ option.label }}</option>
                </NativeSelect>
                <p class="text-caption text-muted-foreground">None: leaders mark by hand until reading is set up. None (impossible): always by hand, and reports say it is self-reported.</p>
                <p v-if="form.errors.interface" class="text-caption text-destructive" data-testid="error-interface">{{ form.errors.interface }}</p>
            </div>

            <div class="grid gap-1.5">
                <Label for="game-event-tags">Calendar tags</Label>
                <Input
                    id="game-event-tags"
                    v-model="form.event_tags"
                    data-testid="game-event-tags"
                    placeholder="[HLL], SQUAD |"
                    autocomplete="off"
                    aria-describedby="game-event-tags-help"
                    :aria-invalid="!!tagError"
                />
                <p id="game-event-tags-help" class="text-caption text-muted-foreground">
                    Text in a calendar event's title that marks it as this game's, separated by commas.
                </p>
                <p v-if="tagError" class="text-caption text-destructive" data-testid="error-event_tags">{{ tagError }}</p>
            </div>

            <div class="-mt-2">
                <Button type="button" variant="link" size="sm" class="px-0" :aria-expanded="calendarsOpen" aria-controls="game-event-calendars" data-testid="toggle-calendars" @click="calendarsOpen = !calendarsOpen">
                    {{ calendarsOpen ? 'Hide forum calendars' : 'Forum calendars' }}
                </Button>
            </div>
            <fieldset v-show="calendarsOpen || calendarKindsWithErrors" id="game-event-calendars" class="grid gap-3" aria-describedby="game-event-calendars-help">
                <legend class="text-body font-medium">Forum calendars</legend>
                <p id="game-event-calendars-help" class="text-caption text-muted-foreground">
                    The 7Cav calendars this game's events are filed in, as links or ids, separated by commas. An event in one is the game's whatever its title says.
                </p>
                <div v-for="kind in CALENDAR_KINDS" :key="kind.value" class="grid gap-1.5">
                    <Label :for="`game-calendars-${kind.value}`">{{ kind.label }}</Label>
                    <Input
                        :id="`game-calendars-${kind.value}`"
                        v-model="form.event_calendars[kind.value]"
                        :data-testid="`game-calendars-${kind.value}`"
                        placeholder="https://7cav.us/calendar/46/"
                        autocomplete="off"
                        :aria-invalid="!!calendarError(kind.value)"
                    />
                    <p v-if="calendarError(kind.value)" class="text-caption text-destructive" :data-testid="`error-event_calendars-${kind.value}`">{{ calendarError(kind.value) }}</p>
                </div>
            </fieldset>

        </form>
        <template #footer>
            <div class="flex gap-2">
                <Button variant="primary" type="submit" form="game-form" data-testid="submit-game" :disabled="form.processing">{{ game ? 'Save changes' : 'Add game' }}</Button>
                <Button type="button" variant="ghost" data-testid="cancel-edit" @click="open = false">Cancel</Button>
            </div>
            <p v-if="game?.inUse" class="basis-full text-caption text-muted-foreground" data-testid="in-use-note">
                In use<template v-if="game.identities"> by {{ game.identities }} {{ game.identities === 1 ? 'identity' : 'identities' }}</template>, so it can be retired but not deleted.
            </p>
        </template>
    </RecordFlyout>
</template>
