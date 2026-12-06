<script setup>
import { computed, ref } from "vue";
import { Head, router, usePage } from "@inertiajs/vue3";
import {
    PhArrowSquareOut,
    PhCheck,
    PhCopy,
    PhEnvelopeSimple,
    PhPencilSimple,
} from "@phosphor-icons/vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import {
    NativeSelect,
    NativeSelectOption,
} from "@/components/ui/native-select";
import { Textarea } from "@/components/ui/textarea";
import EmptyState from "@/components/EmptyState.vue";
import { copyText } from "@/lib/clipboard";
import { forumDate } from "@/lib/forumDate";
import { onHttpException } from "@/lib/httpError";

// The ICS page (B/2-7 feedback, CPT Swanson 29OCT26): the message a section sends a trooper who has just joined it, and
// who in the section was sent it. The portal never sends it: "Copy message" puts the trooper's filled-in message on the
// clipboard and "Open forum PM" opens the forum's own new conversation to them with the title filled in. The leader
// pastes and sends it there, then marks the trooper sent here. Every change is audited on the server.
const props = defineProps({
    // The sections in the viewer's scope, for the picker: `[{ id, designation, name, platoon }]`.
    sections: { type: Array, required: true },
    // The section shown, or null when the viewer's scope holds none: `{ id, designation, name }`.
    section: { type: Object, default: null },
    // The forum conversation's title, such as "ICS: 1/1/B/2-7".
    title: { type: String, default: "" },
    // Whether the viewer may mark troopers of this section sent (its leaders and those above it, never a preview).
    canMark: { type: Boolean, default: false },
    // `{ body, from: { unitId, designation, own, updatedAt, updatedBy } | null }`: the message this section uses and
    // where it comes from, null for the portal's starting text.
    message: { type: Object, default: null },
    // The units on the section's chain the viewer may save a message on, the section first: `[{ unitId, designation, name, body }]`.
    editable: { type: Array, default: () => [] },
    // `[{ id, displayName, username, joinedAt, isNew, sent: { at, by } | null, message }]`, who still needs it first.
    troopers: { type: Array, default: () => [] },
    counts: {
        type: Object,
        default: () => ({ total: 0, sent: 0, newWaiting: 0 }),
    },
    // The codes a message may use, `{ code: what it prints }`, and the portal's starting text.
    codes: { type: Object, required: true },
    starter: { type: String, required: true },
    // A trooper who joined this many days ago or less is new.
    newDays: { type: Number, default: 30 },
});

const page = usePage();
const error = ref(null);
const busy = ref(null);

function pickSection(event) {
    router.get(
        "/ics",
        { section: event.target.value },
        { preserveScroll: false },
    );
}

// The forum's "Start conversation" form with the recipient and the title filled in, as the makeup PM does; null when
// the trooper has no forum username or no forum address is known.
function pmUrl(trooper) {
    const base = String(page.props.forum?.baseUrl ?? "")
        .trim()
        .replace(/\/+$/, "");
    if (!trooper.username || !/^https?:\/\/[^/\s]+/i.test(base)) return null;

    return `${base}/conversations/add?to=${encodeURIComponent(trooper.username)}&title=${encodeURIComponent(props.title)}`;
}

function copyMessage(trooper) {
    copyText(trooper.message, "Message copied", {
        description: `Paste it into the forum conversation to ${trooper.displayName}.`,
    });
}

function mark(trooper, sent) {
    busy.value = trooper.id;
    error.value = null;
    router.post(
        `/ics/${props.section.id}/troopers/${trooper.id}`,
        { sent },
        {
            preserveScroll: true,
            onError: (errors) =>
                (error.value = errors.ics ?? Object.values(errors)[0] ?? null),
            onHttpException: onHttpException(
                sent
                    ? "The ICS was not marked sent"
                    : "The mark was not taken off",
                (text) => (error.value = text),
            ),
            onFinish: () => (busy.value = null),
        },
    );
}

const fromText = computed(() => {
    const from = props.message?.from;
    if (!from)
        return "The portal's starting text. Write your own so every new trooper gets what your section needs them to know.";
    if (from.own)
        return `This section's own message${from.updatedBy ? `, last saved by ${from.updatedBy}` : ""}${from.updatedAt ? ` on ${forumDate(from.updatedAt)}` : ""}.`;

    return `The message of ${from.designation}, used by every section under it that has none of its own.`;
});

// The editor: which unit to save on, and its text.
const editing = ref(false);
const editUnitId = ref(null);
const body = ref("");
const bodyError = ref(null);
const saving = ref(false);
const editUnit = computed(
    () =>
        props.editable.find(
            (unit) => unit.unitId === Number(editUnitId.value),
        ) ?? null,
);

function openEditor() {
    const first = props.editable[0];
    editUnitId.value = first?.unitId ?? null;
    body.value = first?.body ?? props.message?.body ?? props.starter;
    bodyError.value = null;
    editing.value = true;
}

function switchUnit() {
    body.value = editUnit.value?.body ?? props.message?.body ?? props.starter;
    bodyError.value = null;
}

const textarea = ref(null);
function insertCode(code) {
    const el = textarea.value?.$el ?? textarea.value;
    const token = `{{${code}}}`;
    if (el && typeof el.selectionStart === "number") {
        const start = el.selectionStart;
        const end = el.selectionEnd;
        body.value = body.value.slice(0, start) + token + body.value.slice(end);
        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(start + token.length, start + token.length);
        });
    } else {
        body.value += token;
    }
}

function save(remove = false) {
    saving.value = true;
    bodyError.value = null;
    router.put(
        `/ics/templates/${editUnitId.value}`,
        remove ? { remove: true } : { body: body.value },
        {
            preserveScroll: true,
            onSuccess: () => (editing.value = false),
            onError: (errors) =>
                (bodyError.value =
                    errors.body ?? Object.values(errors)[0] ?? null),
            onHttpException: onHttpException(
                "The message was not saved",
                (text) => (bodyError.value = text),
            ),
            onFinish: () => (saving.value = false),
        },
    );
}

const joinedText = (trooper) =>
    trooper.joinedAt
        ? `Joined ${forumDate(trooper.joinedAt)}`
        : "Joined before the portal";
</script>

<template>
    <Head title="ICS · 7Cav Leadership Portal" />

    <div class="max-w-6xl space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">ICS</h1>
                <p class="text-sm text-muted-foreground">
                    The message your section sends a trooper who has just
                    joined, and who was sent it.
                </p>
            </div>
            <div v-if="sections.length > 1" class="flex items-center gap-2">
                <Label for="ics-section" class="text-xs text-muted-foreground"
                    >Section</Label
                >
                <NativeSelect
                    id="ics-section"
                    :model-value="String(section?.id ?? '')"
                    data-testid="ics-section"
                    @change="pickSection"
                >
                    <NativeSelectOption
                        v-for="option in sections"
                        :key="option.id"
                        :value="String(option.id)"
                    >
                        {{ option.designation
                        }}{{
                            option.name && option.name !== option.designation
                                ? ` · ${option.name}`
                                : ""
                        }}
                    </NativeSelectOption>
                </NativeSelect>
            </div>
        </div>

        <EmptyState
            v-if="!section"
            title="No section to show"
            description="Your scope holds no section."
        />

        <template v-else>
            <Card class="space-y-3 p-4" data-testid="ics-message">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold">Message</h2>
                        <p
                            class="text-xs text-muted-foreground"
                            data-testid="ics-message-from"
                        >
                            {{ fromText }}
                        </p>
                    </div>
                    <Button
                        v-if="editable.length"
                        size="sm"
                        variant="outline"
                        data-testid="ics-edit"
                        @click="openEditor"
                    >
                        <PhPencilSimple aria-hidden="true" />Edit message
                    </Button>
                </div>
                <pre
                    class="max-h-64 overflow-auto rounded-md border bg-muted/40 p-3 font-sans text-[13px] whitespace-pre-wrap wrap-anywhere"
                    data-testid="ics-message-body"
                    >{{ message?.body }}</pre
                >
            </Card>

            <Card class="p-0" data-testid="ics-troopers">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3"
                >
                    <h2 class="text-sm font-semibold">
                        {{ section.designation }} troopers
                    </h2>
                    <p
                        class="text-xs text-muted-foreground tabular-nums"
                        data-testid="ics-counts"
                    >
                        {{ counts.sent }} of {{ counts.total }} sent<template
                            v-if="counts.newWaiting"
                        >
                            ·
                            {{
                                counts.newWaiting === 1
                                    ? "1 new trooper waits"
                                    : `${counts.newWaiting} new troopers wait`
                            }}</template
                        >
                    </p>
                </div>
                <p
                    v-if="error"
                    role="alert"
                    class="mx-4 mt-3 text-sm text-destructive"
                    data-testid="ics-error"
                >
                    {{ error }}
                </p>
                <p
                    v-if="!troopers.length"
                    class="px-4 py-6 text-sm text-muted-foreground"
                >
                    Nobody is in this section.
                </p>
                <ul v-else class="divide-y">
                    <li
                        v-for="trooper in troopers"
                        :key="trooper.id"
                        class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2.5"
                        :data-testid="`ics-row-${trooper.id}`"
                    >
                        <div class="min-w-[12rem] flex-1">
                            <p class="text-sm font-medium">
                                {{ trooper.displayName }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ joinedText(trooper)
                                }}<template v-if="trooper.isNew">
                                    · new in the last
                                    {{ newDays }} days</template
                                >
                            </p>
                        </div>
                        <Badge
                            v-if="trooper.sent"
                            variant="success"
                            data-testid="ics-sent"
                        >
                            <PhCheck aria-hidden="true" />Sent
                            {{ forumDate(trooper.sent.at)
                            }}<template v-if="trooper.sent.by">
                                by {{ trooper.sent.by }}</template
                            >
                        </Badge>
                        <Badge
                            v-else
                            :variant="trooper.isNew ? 'warning' : 'outline'"
                            data-testid="ics-not-sent"
                            >Not sent</Badge
                        >
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                size="sm"
                                variant="outline"
                                data-testid="ics-copy"
                                @click="copyMessage(trooper)"
                                ><PhCopy aria-hidden="true" />Copy
                                message</Button
                            >
                            <Button
                                v-if="pmUrl(trooper)"
                                as-child
                                size="sm"
                                variant="outline"
                            >
                                <a
                                    :href="pmUrl(trooper)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    data-testid="ics-pm"
                                    ><PhArrowSquareOut aria-hidden="true" />Open
                                    forum PM</a
                                >
                            </Button>
                            <template v-if="canMark">
                                <Button
                                    v-if="!trooper.sent"
                                    size="sm"
                                    :disabled="busy === trooper.id"
                                    data-testid="ics-mark"
                                    @click="mark(trooper, true)"
                                >
                                    <PhEnvelopeSimple aria-hidden="true" />Mark
                                    sent
                                </Button>
                                <Button
                                    v-else
                                    size="sm"
                                    variant="ghost"
                                    :disabled="busy === trooper.id"
                                    data-testid="ics-unmark"
                                    @click="mark(trooper, false)"
                                    >Undo</Button
                                >
                            </template>
                        </div>
                    </li>
                </ul>
            </Card>
        </template>

        <Dialog v-model:open="editing">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Edit the ICS message</DialogTitle>
                    <DialogDescription>
                        Write it once. The codes are filled in for each trooper.
                        A section uses its own message, else the nearest unit
                        above it that has one.
                    </DialogDescription>
                </DialogHeader>
                <div class="space-y-3">
                    <div v-if="editable.length > 1" class="space-y-1">
                        <Label for="ics-unit">Save it for</Label>
                        <NativeSelect
                            id="ics-unit"
                            v-model="editUnitId"
                            data-testid="ics-unit"
                            @change="switchUnit"
                        >
                            <NativeSelectOption
                                v-for="unit in editable"
                                :key="unit.unitId"
                                :value="unit.unitId"
                            >
                                {{ unit.designation
                                }}{{
                                    unit.unitId === section?.id
                                        ? " (this section)"
                                        : " (every section under it without its own)"
                                }}
                            </NativeSelectOption>
                        </NativeSelect>
                    </div>
                    <Textarea
                        ref="textarea"
                        v-model="body"
                        rows="12"
                        class="font-mono text-[13px]"
                        aria-label="ICS message"
                        data-testid="ics-body"
                    />
                    <div>
                        <p class="mb-1 text-xs text-muted-foreground">
                            Insert a code:
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                v-for="(meaning, code) in codes"
                                :key="code"
                                type="button"
                                size="sm"
                                variant="outline"
                                :title="meaning"
                                :data-testid="`ics-code-${code}`"
                                @click="insertCode(code)"
                            >
                                {{ `\{\{${code}\}\}` }}
                            </Button>
                        </div>
                    </div>
                    <p
                        v-if="bodyError"
                        role="alert"
                        class="text-sm text-destructive"
                        data-testid="ics-body-error"
                    >
                        {{ bodyError }}
                    </p>
                </div>
                <DialogFooter class="gap-2">
                    <Button
                        v-if="editUnit?.body"
                        variant="ghost"
                        class="mr-auto text-destructive"
                        :disabled="saving"
                        data-testid="ics-remove"
                        @click="save(true)"
                    >
                        Remove {{ editUnit.designation }}'s own message
                    </Button>
                    <Button
                        variant="outline"
                        :disabled="saving"
                        @click="editing = false"
                        >Cancel</Button
                    >
                    <Button
                        :disabled="saving"
                        data-testid="ics-save"
                        @click="save()"
                        >Save</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
