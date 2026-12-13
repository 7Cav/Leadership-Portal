<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhCaretLeft, PhCaretRight, PhCheck, PhCheckCircle, PhCircle, PhCopy } from '@phosphor-icons/vue';
import MotionCheck from '@/components/motion/MotionCheck.vue';
import MotionSparks from '@/components/motion/MotionSparks.vue';
import PostCheck from '@/components/rollcall/PostCheck.vue';
import { Button } from '@/components/ui/button';
import { useMotion } from '@/composables/useMotion';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { forumDate, forumDateTime } from '@/lib/forumDate';
import { unaccountedTroopers } from '@/lib/report';
import { displayName, signatureOf } from '@/lib/rollcall';

// Step 4 of a week on the new flow (#703; Story 10.12, the picked Epic 3 Close): re-copy the same post, now with every mark,
// and edit the forum post with it; then close, which sends the weekly report through its own send dialog (the notes,
// reasons for anyone unaccounted for and the make-up checks are asked there, as always). Sending locks signatures and
// marks (AD-12); an edit of the report reopens the roll call. As the story (Story 10.12 story match): the two numbered
// steps, then Back and Close. The training, the notes, the checks before closing and the review fold under them.
const props = defineProps({
    // `{ at, by, threadUrl, canUndo, check }` of the latest "posted" stamp, or null; `check` is the reply reader's check of
    // the post in the thread (`PostCheck`).
    posted: { type: Object, default: null },
    // Marks or the post changed since that stamp: the forum post needs editing again.
    editedSincePost: { type: Boolean, default: false },
    // The BBCode on screen is the one last copied.
    copied: { type: Boolean, default: false },
    // A copy just worked: the copy icon shows a check drawing itself for a moment.
    copyFlash: { type: Boolean, default: false },
    // The post can be copied (the template renders).
    postReady: { type: Boolean, default: false },
    // `countsOf()` of the section's troopers.
    counts: { type: Object, required: true },
    confirmed: { type: Boolean, default: false },
    // False while the section needs a weekly practice slot and has none: the report cannot be sent until it has one.
    slotSet: { type: Boolean, default: true },
    // When practice starts this week (ISO), or null, and the training topic, or null.
    trainingStart: { type: String, default: null },
    topic: { type: String, default: null },
    // The section's platoon, for who the report goes to.
    platoon: { type: String, default: null },
    // The section's report for the week: `{ sent, editing, href }`. `editing`: sent and reopened with Edit report, so the
    // notes and reasons are the report page's to change, with its re-send (#1021).
    report: { type: Object, required: true },
    // Why nothing here can be changed, or null.
    disabledReason: { type: String, default: null },
    posting: { type: Boolean, default: false },
    sending: { type: Boolean, default: false },
    // Why the practice cannot be confirmed from here (read-only, not over yet), or null.
    confirmBlocked: { type: String, default: null },
    confirming: { type: Boolean, default: false },
    // The section's troopers with their marks on screen: who missed practice needs a reason.
    troopers: { type: Array, default: () => [] },
    // The report's draft as the close step writes it: `{ notes, unaccounted: [{ trooper_id, reason }], reasons: [{ value, label }] }`.
    draft: { type: Object, default: () => ({ notes: null, unaccounted: [], reasons: [] }) },
    // Which Closed animation plays (Storybook Rework/Animations/Roll call closed, 0.11.0), until one is picked: `a` stamp,
    // `b` ring and count (the default since 0.8.0), `c` the step seals (the page's stepper plays it), `d` ring and
    // sparks, `e` none.
    closedMotion: { type: String, default: 'b' },
});

// Closing (motion system): the sent line comes up with the Closed animation (`closedMotion`). Only on the send itself,
// never on opening a closed week.
const { moment, onTurnsTrue } = useMotion();
const { playing: justSent, play: playSent } = moment(1800);
const ringCheck = computed(() => justSent.value && ['b', 'd'].includes(props.closedMotion));
onTurnsTrue(() => props.report.sent, playSent);

const emit = defineEmits(['copy', 'mark-posted', 'unmark-edited', 'send', 'update:draft', 'back', 'confirm']);
const moreOpen = ref(false);

// Who missed practice with no make-up (mockup 703-4): each is reported with a reason, as on the weekly report.
const missed = computed(() => unaccountedTroopers(props.troopers));
// Why the notes and reasons cannot be changed here, or null: read-only, or the reopened report takes them on its own page.
const draftLocked = computed(() => props.disabledReason ?? (props.report.editing ? 'This report is being edited. Change the notes and reasons on the report page.' : null));
const reasonOf = (id) => (props.draft.unaccounted ?? []).find((row) => row.trooper_id === id)?.reason ?? '';
function setNotes(value) {
    emit('update:draft', { ...props.draft, notes: value });
}
function setReason(id, value) {
    const others = (props.draft.unaccounted ?? []).filter((row) => row.trooper_id !== id);
    emit('update:draft', { ...props.draft, unaccounted: value ? [...others, { trooper_id: id, reason: value }] : others });
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const trainingLabel = computed(() => {
    const date = props.trainingStart ? `${WEEKDAYS[new Date(props.trainingStart).getUTCDay()]} ${forumDateTime(props.trainingStart)}Z` : 'No practice this week';

    return props.topic ? `${date} · ${props.topic}` : date;
});
const edited = computed(() => Boolean(props.posted) && !props.editedSincePost);
// Why the tick cannot change: it needs the copy first, or, once ticked, there is no edit to undo (the post itself is
// current, or the undo was used), as the server says with `posted.canUndo` (#766).
const editedTitle = computed(() => {
    if (!edited.value && !props.copied) return 'Copy the updated BBCode first';
    if (edited.value && !props.posted?.canUndo) return 'Your forum post already has every mark. There is no edit to undo.';

    return undefined;
});
const allMarked = computed(() => props.counts.total > 0 && props.counts.unmarked === 0);
const checks = computed(() => [
    ...(props.slotSet ? [] : [{ key: 'slot', label: 'Practice slot set', done: false }]),
    { key: 'confirmed', label: 'Practice confirmed', done: props.confirmed },
    { key: 'marked', label: 'Every trooper has a mark', done: allMarked.value },
    { key: 'edited', label: 'Forum post edited', done: edited.value },
    ...missed.value.map((trooper) => ({ key: `reason-${trooper.id}`, label: `Reason for ${displayName(trooper)}`, done: Boolean(reasonOf(trooper.id)) })),
]);
const destination = computed(() => (props.platoon ? `${props.platoon} staff` : 'Platoon Staff'));

// Ticking stamps the post as edited; unticking (a misclick) puts the step back to needing the edit.
function onEdited(value) {
    if (value && !edited.value) emit('mark-posted');
    if (!value && edited.value) emit('unmark-edited');
}
</script>

<template>
    <section aria-labelledby="step-4-title" class="max-w-[760px]" data-testid="rollcall-close">
        <h2 id="step-4-title" tabindex="-1" class="text-heading font-semibold outline-none">Close for review</h2>
        <p class="mt-1 text-muted-foreground tabular-nums" data-testid="close-attendance">
            {{ counts.present }} attended<template v-if="counts.makeup"> · {{ counts.makeup }} make-up complete</template> · {{ counts.missed }} not attended<template v-if="counts.unsigned"> · {{ counts.unsigned }} unsigned</template> · {{ counts.loa }} on
            LOA. Two things before the report goes out.
        </p>

        <ol class="mt-6 space-y-6">
            <li class="flex gap-4" data-testid="close-post">
                <span class="grid size-6 shrink-0 place-items-center rounded-full border border-border text-caption font-semibold" aria-hidden="true">1</span>
                <div class="min-w-0 flex-1">
                    <h3 class="font-semibold">Update the forum post with every mark</h3>
                    <p class="text-caption text-muted-foreground">
                        Copy it and edit the post you made<template v-if="posted"> on {{ forumDate(posted.at) }}</template>.
                        <a v-if="posted?.threadUrl" :href="posted.threadUrl" target="_blank" rel="noopener noreferrer" class="text-foreground underline underline-offset-2" data-testid="close-thread">
                            Open the thread
                        </a>
                    </p>
                    <PostCheck v-if="posted" :check="posted.check" class="mt-1" />
                    <div class="mt-2 flex flex-wrap items-center gap-4">
                        <Button variant="secondary" :disabled="!postReady" data-testid="close-copy" @click="emit('copy')">
                            <MotionCheck v-if="copyFlash" play class="size-4" data-testid="copied-check" /><PhCopy v-else />{{ copied ? 'Copy again' : 'Copy the post' }}
                        </Button>
                        <label class="inline-flex items-center gap-2 text-compact">
                            <Checkbox
                                :model-value="edited"
                                :disabled="Boolean(disabledReason) || posting || (!edited && !copied) || (edited && !posted?.canUndo)"
                                :title="editedTitle"
                                data-testid="close-edited"
                                @update:model-value="onEdited"
                            />
                            I edited it in the thread
                        </label>
                    </div>
                </div>
            </li>
            <li class="flex gap-4" data-testid="close-report">
                <span class="grid size-6 shrink-0 place-items-center rounded-full border border-border text-caption font-semibold" aria-hidden="true">2</span>
                <div class="min-w-0 flex-1 space-y-3">
                    <div>
                        <h3 class="font-semibold">Why did they miss practice?</h3>
                        <p class="text-caption text-muted-foreground">Goes in the weekly report.</p>
                    </div>
                    <p v-if="report.editing" class="text-compact text-muted-foreground" data-testid="close-editing">
                        This report is being edited. Change its notes and reasons on the report page, then send it again there.
                        <Link :href="report.href" class="text-foreground underline underline-offset-2">Open the weekly report</Link>
                    </p>
                    <p v-if="!missed.length" class="text-compact text-muted-foreground" data-testid="close-no-reasons">Nobody missed practice without a make-up.</p>
                    <div v-for="trooper in missed" :key="trooper.id" class="grid gap-1.5" :data-reason-trooper="trooper.id">
                        <Label :for="`close-reason-${trooper.id}`">
                            {{ displayName(trooper) }}<span class="font-normal text-muted-foreground"> · missed{{ signatureOf(trooper) === 'unsigned' ? ' without signing' : '' }}</span>
                        </Label>
                        <NativeSelect
                            :id="`close-reason-${trooper.id}`"
                            :model-value="reasonOf(trooper.id)"
                            :disabled="Boolean(draftLocked)"
                            :title="draftLocked ?? undefined"
                            :aria-invalid="!reasonOf(trooper.id)"
                            @update:model-value="(value) => setReason(trooper.id, value)"
                        >
                            <option value="">Reason, required</option>
                            <option v-for="reason in draft.reasons" :key="reason.value" :value="reason.value">{{ reason.label }}</option>
                        </NativeSelect>
                    </div>
                </div>
            </li>
        </ol>

        <button
            type="button"
            class="mt-8 flex items-center gap-2 rounded-sm text-compact font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring"
            :aria-expanded="moreOpen"
            aria-controls="close-more"
            data-testid="close-more-toggle"
            @click="moreOpen = !moreOpen"
        >
            <PhCaretRight :class="['size-4 text-muted-foreground transition-transform', moreOpen && 'rotate-90']" aria-hidden="true" />Training, notes and checks
        </button>
        <div v-show="moreOpen" id="close-more" class="mt-3 space-y-4" data-testid="close-more">
            <!-- The training card, when the page gives one, carries the date and topic itself, so they are not said twice. -->
            <dl v-if="!$slots.training" class="grid grid-cols-[7rem_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-compact">
                <dt class="text-muted-foreground">Training</dt>
                <dd data-testid="close-training">{{ trainingLabel }}</dd>
            </dl>
            <slot name="training" />
            <div class="grid gap-1.5">
                <Label for="close-notes">Notes to send with this report</Label>
                <Textarea
                    id="close-notes"
                    :model-value="draft.notes ?? ''"
                    rows="3"
                    maxlength="5000"
                    :disabled="Boolean(draftLocked)"
                    :title="draftLocked ?? undefined"
                    data-testid="close-notes"
                    @update:model-value="setNotes"
                />
                <p v-if="report.editing" class="text-caption text-muted-foreground">Read-only while the report is being edited: change them on the report page.</p>
                <p v-else class="text-caption text-muted-foreground">
                    The notes and reasons save as you go and are the report's own. When you close, the report opens to send, where you answer any make-up still owed.
                </p>
            </div>
            <div class="rounded-md border border-border p-4 text-compact">
                <p class="font-semibold">Before you close</p>
                <ul class="mt-2 grid gap-1.5 sm:grid-cols-2" data-testid="close-checks">
                    <li v-for="check in checks" :key="check.key" :data-check="check.key" :data-done="String(check.done)" class="flex items-center gap-2">
                        <PhCheck v-if="check.done" class="size-4 text-success" aria-label="Done" />
                        <PhCircle v-else class="size-4 text-muted-foreground" aria-label="Not yet" />
                        <span :class="!check.done && 'text-muted-foreground'">{{ check.label }}</span>
                    </li>
                </ul>
            </div>
            <slot />
        </div>

        <div class="mt-10 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-4">
            <Button variant="ghost" data-testid="close-back" @click="emit('back')"><PhCaretLeft />Sign and mark</Button>
            <Button
                v-if="!report.sent"
                variant="primary"
                size="lg"
                :disabled="Boolean(disabledReason) || sending || !slotSet || !confirmed"
                :title="disabledReason ?? (!slotSet ? 'Set the practice slot first' : confirmed ? undefined : 'Confirm the practice took place first')"
                data-testid="close-send"
                @click="emit('send')"
            >
                Close and send report
            </Button>
            <p
                v-else
                class="relative flex flex-wrap items-center gap-x-3 gap-y-1 text-compact"
                :class="justSent && closedMotion !== 'e' && 'animate-motion-rise'"
                :data-closed-motion="closedMotion"
                data-testid="close-sent"
            >
                <span class="relative inline-flex items-center gap-1.5 text-success"
                    ><span class="relative inline-grid place-items-center"
                        ><MotionCheck v-if="ringCheck" ring play class="size-5" data-testid="close-sent-check" /><PhCheckCircle v-else class="size-4" aria-hidden="true" /><MotionSparks
                            v-if="justSent && closedMotion === 'd'"
                            :play="justSent"
                            :reach="40"
                            :count="10"
                            :delay="520"
                    /></span>Closed and sent to {{ destination }}</span
                >
                <Link :href="report.href" class="underline underline-offset-2 hover:text-foreground">Open the weekly report</Link>
                <span
                    v-if="closedMotion === 'a'"
                    class="close-stamp ml-auto inline-flex -rotate-8 items-center gap-1 rounded-sm border-2 border-success px-1.5 text-micro font-bold tracking-widest text-success uppercase"
                    :class="justSent && 'animate-motion-stamp'"
                    aria-hidden="true"
                    ><PhCheck class="size-3" weight="bold" />Closed</span
                >
            </p>
        </div>
        <!-- The send waits for the practice's confirmation (#634), which the story leaves off: asked for here, beside the note. -->
        <p v-if="!report.sent && !confirmed" class="mt-2 flex flex-wrap items-center justify-end gap-x-2 gap-y-1 text-right text-caption text-muted-foreground" data-testid="close-missing">
            Confirm the practice took place first.
            <Button
                variant="secondary"
                size="sm"
                :disabled="Boolean(confirmBlocked) || confirming"
                :title="confirmBlocked ?? undefined"
                data-testid="close-confirm"
                @click="emit('confirm')"
            >
                <PhCheck />Confirm practice took place
            </Button>
        </p>
        <p class="mt-2 text-right text-caption text-muted-foreground">Closing locks signatures and marks. Editing the report reopens it.</p>
    </section>
</template>
