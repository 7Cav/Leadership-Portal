<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhArrowSquareOut, PhCaretDown, PhCheckCircle, PhCircle, PhMinusCircle, PhEye, PhTextAa } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { unaccountedTroopers, unitLabel } from '@/lib/report';

// "Before you send" (Story 10.17; "Ready to send", P3, before it): each check with its inline fix. Rollcall and practice marks are fixed
// in the rollcall screen; a reason per unaccounted trooper, the subject and the review are fixed
// here. Open checks start expanded; a check that completes folds itself away.
const props = defineProps({
    checks: { type: Array, required: true },
    troopers: { type: Array, default: () => [] },
    children: { type: Array, default: () => [] },
    unaccounted: { type: Array, required: true },
    // `{ [trooperId]: reason }`: reasons pre-selected from the portal's data that the leader has not kept yet.
    suggested: { type: Object, default: () => ({}) },
    reasons: { type: Array, required: true },
    rollcallUrl: { type: String, default: null },
    readOnly: { type: Boolean, default: false },
    // `YYYY-MM-DD`, for links to the children's own reports.
    weekDate: { type: String, default: null },
});

const emit = defineEmits(['update:unaccounted', 'focus', 'confirm']);

// Why the portal suggests a reason, said in the hint under the picker.
const SUGGESTED_BECAUSE = {
    loa_needs_review: 'they posted leave the LOA sync could not read',
    moved_out: 'they moved out of the section this week',
    departed: 'they are no longer on the Cav roster',
};
const suggestionOf = (id) => (props.suggested?.[id] && props.suggested[id] === reasonOf(id) ? SUGGESTED_BECAUSE[props.suggested[id]] ?? null : null);

const done = computed(() => props.checks.filter((c) => c.done).length);
const open = ref(new Set(props.checks.filter((c) => !c.done).map((c) => c.id)));

watch(
    () => props.checks.map((c) => `${c.id}:${c.done}`).join(),
    (_, before) => {
        const was = new Map((before ?? '').split(',').map((pair) => pair.split(':')));
        const next = new Set(open.value);
        props.checks.forEach((c) => {
            if (c.done && was.get(c.id) === 'false') next.delete(c.id);
            if (!c.done && was.get(c.id) === 'true') next.add(c.id);
        });
        open.value = next;
    },
);

function toggle(id) {
    const next = new Set(open.value);
    next.has(id) ? next.delete(id) : next.add(id);
    open.value = next;
}

const missing = computed(() => unaccountedTroopers(props.troopers));
const reasonOf = (id) => props.unaccounted.find((r) => r.trooper_id === id)?.reason ?? '';

function setReason(trooperId, reason) {
    const rest = props.unaccounted.filter((r) => r.trooper_id !== trooperId);
    emit('update:unaccounted', reason ? [...rest, { trooper_id: trooperId, reason }] : rest);
    // Choosing anything, the suggestion included, makes the reason the leader's own.
    emit('confirm', trooperId);
}

const waiting = computed(() => props.children.filter((c) => c.status !== 'sent'));
</script>

<template>
    <section class="rounded-md border border-border bg-card" aria-labelledby="checklist-title" data-testid="checklist">
        <div class="flex items-baseline gap-3 border-b border-border px-5 py-3">
            <h2 id="checklist-title" class="font-semibold">Before you send</h2>
            <span class="sr-only">{{ done }} of {{ checks.length }} done</span>
        </div>

        <ol class="divide-y divide-border">
            <li v-for="check in checks" :key="check.id" :data-check="check.id" :data-done="check.done ? '' : undefined">
                <button
                    type="button"
                    class="grid w-full grid-cols-[1rem_minmax(0,1fr)_auto_0.875rem] items-center gap-x-3 px-5 py-2.5 text-left enabled:hover:bg-muted/50 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                    :aria-expanded="open.has(check.id)"
                    :aria-controls="`check-${check.id}`"
                    @click="toggle(check.id)"
                >
                    <PhMinusCircle v-if="check.na" class="size-4 text-muted-foreground" aria-hidden="true" />
                    <PhCheckCircle v-else-if="check.done" class="size-4 text-success" weight="fill" aria-hidden="true" />
                    <PhCircle v-else class="size-4 text-muted-foreground" aria-hidden="true" />
                    <span class="min-w-0">
                        <span class="block">
                            {{ check.title }}<span class="sr-only">{{ check.na ? ', not applicable' : check.done ? ', done' : ', not done' }}</span>
                        </span>
                        <span v-if="check.detail" class="sr-only">{{ check.detail }}</span>
                    </span>
                    <!-- The picked list is plain ticked lines (Story 10.17): a done check shows no count or caret; an open one keeps its fix. -->
                    <span class="text-caption tabular-nums" :class="check.done || check.na ? 'sr-only' : 'font-medium text-warning'">{{ check.count }}</span>
                    <PhCaretDown class="size-3.5 text-muted-foreground transition-transform" :class="{ 'rotate-180': open.has(check.id), invisible: check.done || check.na }" aria-hidden="true" />
                </button>

                <div v-show="open.has(check.id)" :id="`check-${check.id}`" class="pr-5 pb-3 pl-12">
                    <template v-if="check.id === 'rollcall' || check.id === 'practice' || check.id === 'confirmed' || check.id === 'slot'">
                        <p v-if="check.id === 'practice'" class="mb-2.5 text-caption text-muted-foreground">
                            Practice marks are recorded in roll call, where the change is audited.
                        </p>
                        <p v-else-if="check.id === 'confirmed'" class="mb-2.5 text-caption text-muted-foreground">
                            Once the practice is over, use <strong>Confirm practice took place</strong> or <strong>Practice did not take place</strong> on the practice step.
                        </p>
                        <p v-else-if="check.id === 'rollcall'" class="mb-2.5 text-caption text-muted-foreground">
                            Signature changes after you send stay out of this report.
                        </p>
                        <Button v-if="rollcallUrl" variant="secondary" size="sm" as-child>
                            <Link :href="rollcallUrl"><PhArrowSquareOut aria-hidden="true" />Open roll call</Link>
                        </Button>
                    </template>

                    <div v-else-if="check.id === 'unaccounted'" class="space-y-3">
                        <p v-if="!missing.length" class="text-caption text-muted-foreground">
                            Nobody is marked missed without a makeup this week.
                        </p>
                        <div v-for="t in missing" :key="t.id" class="rounded-md border border-border bg-background px-3 py-2.5">
                            <Label :for="`reason-${t.id}`" class="text-compact">Reason for {{ t.name }}</Label>
                            <NativeSelect
                                :id="`reason-${t.id}`"
                                class="mt-1.5"
                                :model-value="reasonOf(t.id)"
                                :disabled="readOnly"
                                :aria-describedby="`reason-${t.id}-help`"
                                :data-reason="t.id"
                                @update:model-value="setReason(t.id, $event)"
                            >
                                <NativeSelectOption value="">Choose a reason</NativeSelectOption>
                                <NativeSelectOption v-for="r in reasons" :key="r.value" :value="r.value">{{ r.label }}</NativeSelectOption>
                            </NativeSelect>
                            <p :id="`reason-${t.id}-help`" class="mt-1.5 text-caption text-muted-foreground">
                                {{ t.atRisk ? `Marked missed with no makeup. ${t.missed} misses in 30 days, at-risk.` : 'Marked missed with no makeup.' }}
                                <template v-if="suggestionOf(t.id)">Suggested because {{ suggestionOf(t.id) }}. It is not saved until you keep it or choose another reason.</template>
                            </p>
                            <Button
                                v-if="suggestionOf(t.id) && !readOnly"
                                variant="secondary"
                                size="sm"
                                class="mt-2"
                                :data-keep="t.id"
                                @click="emit('confirm', t.id)"
                            >
                                Keep suggested reason
                            </Button>
                        </div>
                    </div>

                    <Button v-else-if="check.id === 'subject'" variant="secondary" size="sm" @click="emit('focus', 'training-subject')">
                        <PhTextAa aria-hidden="true" />Go to training subject
                    </Button>

                    <div v-else-if="check.id === 'reviewed'" class="flex flex-wrap gap-2">
                        <Button variant="secondary" size="sm" @click="emit('focus', 'preview')"><PhEye aria-hidden="true" />Show preview</Button>
                        <Button variant="ghost" size="sm" @click="emit('focus', 'reviewed')">Go to confirmation</Button>
                    </div>

                    <ul v-else-if="check.id === 'children'" class="space-y-1.5 text-compact">
                        <li v-for="c in waiting" :key="c.id" class="flex flex-wrap items-center gap-x-2">
                            <Link v-if="weekDate" :href="`/reports/${c.id}/${weekDate}`" class="font-medium underline-offset-2 hover:underline">{{ unitLabel(c) }}</Link>
                            <span class="text-caption text-muted-foreground">{{ c.status === 'draft' ? 'Draft, not counted until sent' : 'Not started' }}</span>
                        </li>
                    </ul>
                </div>
            </li>
        </ol>
    </section>
</template>
