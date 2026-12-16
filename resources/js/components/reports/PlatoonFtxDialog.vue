<script setup>
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { weekLabel } from '@/lib/forumDate';
import { instants, missing, weekOf } from '@/lib/platoonFtx';

// Scheduling a platoon FTX, or changing one (13DEC26): its name, day, start and end in Zulu, the forum thread when
// there is one, and which of the platoon's sections' practice that Cav week it stands in for. A section whose practice
// can no longer change (report sent, practice read, replaced by another FTX) is shown, unticked and disabled, with why.
const props = defineProps({
    open: { type: Boolean, required: true },
    // The form state (`lib/platoonFtx.js` `emptyForm()` / `formOf()`).
    form: { type: Object, default: null },
    // The sections to tick, per Cav week (`ftxWeeks`), and for the FTX being changed, its own week's (`sections`).
    weeks: { type: Object, default: () => ({}) },
    ownSections: { type: Array, default: null },
    ownWeek: { type: String, default: null },
    game: { type: String, default: null },
    busy: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['update:open', 'save']);

const draft = ref(null);
const tried = ref(false);

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) return;
        draft.value = { ...props.form, replaces: [...(props.form?.replaces ?? [])] };
        tried.value = false;
    },
    { immediate: true },
);

const week = computed(() => (draft.value?.date ? weekOf(draft.value.date) : null));
// The FTX's own week keeps its own ticks; another week offers that week's sections as they stand.
const sections = computed(() => {
    if (!week.value) return [];
    if (props.ownSections && week.value === props.ownWeek) return props.ownSections;

    return props.weeks[week.value] ?? null;
});
const times = computed(() => (draft.value ? instants(draft.value) : null));
const nextDay = computed(() => times.value && times.value.end.slice(0, 10) !== times.value.start.slice(0, 10));
const gap = computed(() => (draft.value ? missing(draft.value) : null));

// A week change drops ticks for sections that cannot be replaced there.
watch(sections, (list) => {
    if (!draft.value || !list) return;
    const open = new Set(list.filter((section) => !section.locked || section.replaced).map((section) => section.id));
    draft.value.replaces = draft.value.replaces.filter((id) => open.has(id));
});

function toggle(id, on) {
    const set = new Set(draft.value.replaces);
    on ? set.add(id) : set.delete(id);
    draft.value.replaces = [...set];
}

function save() {
    tried.value = true;
    if (gap.value) return;
    emit('save', draft.value);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-md" data-testid="ftx-dialog">
            <DialogHeader>
                <DialogTitle>{{ draft?.id ? 'Change platoon FTX' : 'Schedule platoon FTX' }}</DialogTitle>
                <DialogDescription>
                    The portal reads {{ game ?? "the platoon's game" }} servers over the whole FTX, and gives the platoon's troopers seen there for an hour a make-up.
                </DialogDescription>
            </DialogHeader>

            <div v-if="draft" class="grid gap-4 text-compact">
                <div class="grid gap-1.5">
                    <Label for="ftx-title">Name</Label>
                    <Input id="ftx-title" v-model="draft.title" maxlength="120" autocomplete="off" data-testid="ftx-title" />
                </div>

                <div class="grid grid-cols-2 gap-2 sm:grid-cols-[minmax(0,1fr)_6rem_6rem]">
                    <div class="col-span-2 grid gap-1.5 sm:col-span-1">
                        <Label for="ftx-date">Day</Label>
                        <Input id="ftx-date" v-model="draft.date" type="date" data-testid="ftx-date" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="ftx-start">Start (Z)</Label>
                        <Input id="ftx-start" v-model="draft.start" type="time" data-testid="ftx-start" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="ftx-end">End (Z)</Label>
                        <Input id="ftx-end" v-model="draft.end" type="time" data-testid="ftx-end" />
                    </div>
                </div>
                <p v-if="times" class="-mt-2 text-caption text-muted-foreground" data-testid="ftx-length">
                    {{ Math.floor(times.minutes / 60) }} h {{ String(times.minutes % 60).padStart(2, '0') }} min<template v-if="nextDay">, ending the next day</template>.
                    Cav week {{ weekLabel(week) }}.
                </p>

                <div class="grid gap-1.5">
                    <Label for="ftx-thread">Forum thread (optional)</Label>
                    <Input id="ftx-thread" v-model="draft.threadUrl" type="url" inputmode="url" placeholder="https://7cav.us/threads/…" data-testid="ftx-thread" />
                </div>

                <fieldset class="grid gap-1" data-testid="ftx-replaces">
                    <legend class="mb-1.5 font-medium">In place of section practice that week</legend>
                    <p v-if="!week" class="text-muted-foreground">Pick the day first.</p>
                    <p v-else-if="sections === null" class="text-muted-foreground" data-testid="ftx-other-month">
                        Save it, then open its month to choose which practices it stands in for.
                    </p>
                    <p v-else-if="!sections.length" class="text-muted-foreground">This platoon has no sections.</p>
                    <label
                        v-for="section in sections ?? []"
                        :key="section.id"
                        class="flex items-start gap-2.5 rounded-md px-2 py-1.5"
                        :class="section.locked && !section.replaced ? 'cursor-not-allowed text-muted-foreground' : 'cursor-pointer hover:bg-muted'"
                        :data-section="section.id"
                    >
                        <Checkbox
                            class="mt-0.5"
                            :model-value="draft.replaces.includes(section.id)"
                            :disabled="!!section.locked"
                            @update:model-value="(on) => toggle(section.id, on)"
                        />
                        <span class="min-w-0">
                            <span class="block font-medium">{{ section.name }}</span>
                            <span v-if="section.locked" class="block text-caption" data-testid="ftx-section-locked">{{ section.locked }}</span>
                        </span>
                    </label>
                    <p class="mt-1 text-caption text-muted-foreground">
                        A ticked section's practice that week is read over the FTX instead of its slot hour. The others keep their practice.
                    </p>
                </fieldset>
            </div>

            <p v-if="(tried && gap) || error" class="text-compact text-destructive" role="alert" data-testid="ftx-error">{{ (tried && gap) || error }}</p>

            <DialogFooter class="gap-2">
                <Button variant="secondary" :disabled="busy" @click="emit('update:open', false)">Cancel</Button>
                <Button variant="primary" :disabled="busy" data-testid="ftx-save" @click="save">{{ draft?.id ? 'Save changes' : 'Schedule FTX' }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
