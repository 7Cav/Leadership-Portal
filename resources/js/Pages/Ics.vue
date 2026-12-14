<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { Head, Link, router, usePage } from "@inertiajs/vue3";
import {
    PhArrowSquareOut,
    PhCheck,
    PhCopy,
    PhEnvelopeSimple,
    PhPencilSimple,
    PhRobot,
} from "@phosphor-icons/vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import {
    NativeSelect,
    NativeSelectOption,
} from "@/components/ui/native-select";
import EmptyState from "@/components/EmptyState.vue";
import { copyText } from "@/lib/clipboard";
import { forumDate, forumZulu } from "@/lib/forumDate";
import { onHttpException } from "@/lib/httpError";

// The ICS page (B/2-7 feedback, CPT Swanson 29OCT26): the message a section sends a trooper who has just arrived, and
// who in the section was sent it. The portal never sends it: "Copy message" puts the trooper's filled-in message on the
// clipboard and "Open forum PM" opens the forum's own new conversation to them with the title filled in. The leader
// pastes and sends it there, then marks the trooper sent here. Every change is audited on the server.
//
// The messages are templates in three kinds (06DEC26): for a new trooper, a re-enlistment and an incoming transfer,
// written under Settings > Templates > ICS. Each trooper gets the kind that matches how they arrived, and the section's
// leaders pick which template of each kind the section uses here, as they pick the roll call's on the roll call.
//
// Live (07DEC26: "so no doubles get sent"): the list reloads every few seconds while the page is in view, and at
// once when it comes back into view, so a leader sees another's mark without a refresh. Copying a trooper's message or
// opening their PM leaves a note, "SGT Vasquez.R started it 2 min ago", for the section's other leaders; and marking a
// trooper another leader already marked is refused with who did.
const props = defineProps({
    // The sections in the viewer's scope, for the picker: `[{ id, designation, name, platoon }]`.
    sections: { type: Array, required: true },
    // The section shown, or null when the viewer's scope holds none: `{ id, designation, name }`.
    section: { type: Object, default: null },
    // The forum conversation's title, such as "ICS: 1/1/B/2-7".
    title: { type: String, default: "" },
    // Whether the viewer may mark troopers of this section sent (its leaders and those above it, never a preview).
    canMark: { type: Boolean, default: false },
    // Whether the viewer may pick the section's templates (the same rule).
    canPick: { type: Boolean, default: false },
    // One per ICS kind: `{ type, label, name, source, version, body, count, picker: { options, picked }, edit }`.
    messages: { type: Array, default: () => [] },
    // Where the section's own ICS templates are written.
    sectionTemplates: { type: String, default: "" },
    // `[{ id, displayName, username, type, joinedAt, from, signal, isNew, sent: { at, by } | null, message }]`, who still
    // needs it first.
    troopers: { type: Array, default: () => [] },
    counts: {
        type: Object,
        default: () => ({ total: 0, sent: 0, newWaiting: 0 }),
    },
    // A trooper who arrived this many days ago or less is new.
    newDays: { type: Number, default: 30 },
    // How long a leader's "started" note shows, in minutes.
    startedMinutes: { type: Number, default: 30 },
});

const page = usePage();
// While viewing as someone the page reads as theirs, but nothing is written: Copy and Open forum PM still work (they
// leave no note), and the buttons that would change something are greyed out with the reason in their title.
const previewing = computed(() => page.props.viewAs != null);
const READ_ONLY = "Read-only while viewing as someone. Exit view to make changes.";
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
    started(trooper);
}

// Tells the section's other leaders this one started on the trooper's message. Only a leader who may mark leaves the
// note, once the trooper is not marked; a failure says nothing, as the message itself was copied all the same.
function started(trooper) {
    if (!props.canMark || previewing.value || trooper.sent || trooper.started?.byYou) return;
    router.post(
        `/ics/${props.section.id}/troopers/${trooper.id}/started`,
        {},
        { preserveScroll: true, preserveState: true, only: LIVE },
    );
}

// The parts of the page another leader can change: reloaded every POLL_MS while the page is in view, and at once when
// it comes back into view. Not while this leader's own mark is on its way, so it does not flicker back.
const LIVE = ["troopers", "counts"];
const POLL_MS = 10000;
let timer = null;
function refresh() {
    if (!props.section || busy.value !== null) return;
    if (
        typeof document !== "undefined" &&
        document.visibilityState === "hidden"
    )
        return;
    router.reload({ only: LIVE, preserveScroll: true, preserveState: true });
}
function onVisible() {
    if (document.visibilityState === "visible") refresh();
}
onMounted(() => {
    timer = setInterval(refresh, POLL_MS);
    document.addEventListener("visibilitychange", onVisible);
    window.addEventListener("focus", refresh);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener("visibilitychange", onVisible);
    window.removeEventListener("focus", refresh);
});

// "SGT Vasquez.R started it 4 min ago", or "You started it", for the badge.
function startedText(trooper) {
    const note = trooper.started;
    if (!note) return "";
    if (note.byYou) return "You started it";
    const minutes = Math.max(
        0,
        Math.round((Date.now() - new Date(note.at).getTime()) / 60000),
    );

    return `${note.byName ?? "Another leader"} started it ${minutes < 1 ? "just now" : `${minutes} min ago`}`;
}
const sentBy = (trooper) => trooper.sent?.byName ?? trooper.sent?.by;

function mark(trooper, sent) {
    busy.value = trooper.id;
    error.value = null;
    router.post(
        `/ics/${props.section.id}/troopers/${trooper.id}`,
        { sent },
        {
            preserveScroll: true,
            only: LIVE,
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

// Why the section uses the template it does, as the roll call says it.
const SOURCES = {
    picked: "picked for this section",
    company: "the company default",
    default: "the regiment default",
};
// A template named as its source ("Regiment default", the regiment default) is named once (live feedback 11DEC26).
const sourceText = (message) => {
    if (!message.name) return "The portal's starting text";
    const source = SOURCES[message.source] ?? "in use";
    const same = source.replace(/^the /, "") === message.name.toLowerCase();

    return `${message.name}${same ? "" : `, ${source}`}${message.version ? `, version ${message.version}` : ""}`;
};

// The picker's sections grouped by their company, in the server's order (live feedback 11DEC26).
const sectionGroups = computed(() => {
    const groups = [];
    for (const option of props.sections) {
        const label = option.company ?? "Other sections";
        const last = groups.at(-1);
        if (last?.label === label) last.options.push(option);
        else groups.push({ label, options: [option] });
    }

    return groups;
});

// Picking another template of a kind for the section, or going back to the company's (an empty value).
const picking = ref(null);
// The one message whose text shows under its row, or none.
const openMessage = ref(null);
function pick(message, event) {
    const value = event.target.value;
    picking.value = message.type;
    error.value = null;
    router.post(
        `/ics/${props.section.id}/templates`,
        {
            type: message.type,
            template_id: value === "" ? null : Number(value),
        },
        {
            preserveScroll: true,
            onError: (errors) =>
                (error.value =
                    errors.template ?? Object.values(errors)[0] ?? null),
            onHttpException: onHttpException(
                "The template was not picked",
                (text) => (error.value = text),
            ),
            onFinish: () => (picking.value = null),
        },
    );
}

// How the trooper arrived, the date, and for a transfer where from: "Re-enlisted 03DEC26", "Transferred in 02DEC26
// from 2/2/B/1-7", "Joined 01DEC26". `signal` says what the portal read it from, shown on hover.
const ARRIVED = {
    ics_reenlistment: "Re-enlisted",
    ics_transfer: "Transferred in",
    ics_new_trooper: "Joined",
};
const SIGNALS = {
    returned: "The roster sync saw them come back to the Cav after leaving it.",
    moved: "The placement history has them in another unit just before this section.",
    placed: "Their first placement the portal knows of.",
    picked: "A leader of the section picked which message they get.",
};
function joinedText(trooper) {
    const verb = ARRIVED[trooper.type] ?? "Joined";
    if (!trooper.joinedAt) return "Joined before the portal";

    return `${verb} ${forumDate(trooper.joinedAt)}${trooper.type === "ics_transfer" && trooper.from ? ` from ${trooper.from}` : ""}`;
}
const signalText = (trooper) => SIGNALS[trooper.signal] ?? "";
const labelOf = (type) =>
    props.messages.find((message) => message.type === type)?.label ?? "";
const kindLabel = (trooper) => labelOf(trooper.type);

// A leader picks the kind themselves when the portal read it wrong (07DEC26), or goes back to what it read (an
// empty value). For a picked transfer they can say where from, which `{{from_unit}}` then prints. Audited on the server.
const kindBusy = ref(null);
const pickedKind = (trooper) =>
    trooper.signal === "picked" ? trooper.type : "";
function setKind(trooper, type, fromUnit = null) {
    kindBusy.value = trooper.id;
    error.value = null;
    router.post(
        `/ics/${props.section.id}/troopers/${trooper.id}/kind`,
        { type: type === "" ? null : type, from_unit: fromUnit },
        {
            preserveScroll: true,
            only: [...LIVE, "messages"],
            onError: (errors) =>
                (error.value = errors.ics ?? Object.values(errors)[0] ?? null),
            onHttpException: onHttpException(
                "The ICS kind was not changed",
                (text) => (error.value = text),
            ),
            onFinish: () => (kindBusy.value = null),
        },
    );
}
function setFrom(trooper, event) {
    const value = event.target.value.trim();
    if (value === (trooper.from ?? "")) return;
    setKind(trooper, trooper.type, value === "" ? null : value);
}
</script>

<template>
    <Head title="Initial Counseling Statement · 7Cav Leadership Portal" />

    <div class="max-w-6xl space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">Initial Counseling Statement</h1>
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
                    <optgroup
                        v-for="group in sectionGroups"
                        :key="group.label"
                        :label="group.label"
                    >
                        <NativeSelectOption
                            v-for="option in group.options"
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
                    </optgroup>
                </NativeSelect>
            </div>
        </div>

        <span id="ics-bot-later" class="sr-only"
            >Coming later: IMO.Bot sends the ICS for you and adds the section's
            leaders to the PM.</span
        >
        <EmptyState
            v-if="!section"
            title="No section to show"
            description="Your scope holds no section."
        />

        <template v-else>
            <Card class="space-y-3 p-4" data-testid="ics-messages">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold">Messages</h2>
                        <p class="text-xs text-muted-foreground">
                            Each trooper gets the message for how they arrived.
                            Write them under Administration, Templates, ICS.
                        </p>
                    </div>
                    <Button
                        v-if="canPick && sectionTemplates"
                        as-child
                        size="sm"
                        variant="secondary"
                    >
                        <Link
                            :href="sectionTemplates"
                            data-testid="ics-section-templates"
                            ><PhPencilSimple aria-hidden="true" />This section's
                            own templates</Link
                        >
                    </Button>
                </div>
                <ul class="divide-y rounded-md border">
                    <li
                        v-for="message in messages"
                        :key="message.type"
                        class="px-3 py-1.5"
                        :data-testid="`ics-message-${message.type}`"
                    >
                        <div
                            class="flex min-h-8 flex-wrap items-center gap-x-3 gap-y-1"
                        >
                            <p class="text-sm font-medium">
                                {{ message.label }}
                            </p>
                            <Badge variant="neutral" class="tabular-nums">{{
                                message.count === 1
                                    ? "1 trooper"
                                    : `${message.count} troopers`
                            }}</Badge>
                            <p
                                class="text-xs text-muted-foreground"
                                data-testid="ics-message-from"
                            >
                                {{ sourceText(message) }}
                            </p>
                            <!-- On a phone the picker row takes the full width and the picker shrinks into it: at its desktop
                                 width Edit sat past the card's edge (13DEC26). -->
                            <div
                                class="ml-auto flex shrink-0 items-center gap-1.5 max-sm:w-full"
                            >
                                <template
                                    v-if="
                                        canPick &&
                                        message.picker?.options?.length
                                    "
                                >
                                    <Label
                                        :for="`ics-pick-${message.type}`"
                                        class="sr-only"
                                        >Template for {{ message.label }}</Label
                                    >
                                    <div class="w-52 shrink-0 max-sm:w-auto max-sm:min-w-0 max-sm:flex-1">
                                    <NativeSelect
                                        :id="`ics-pick-${message.type}`"
                                        class="h-7 text-xs"
                                        :model-value="
                                            String(message.picker.picked ?? '')
                                        "
                                        :disabled="picking !== null || previewing"
                                        :title="previewing ? READ_ONLY : undefined"
                                        :data-testid="`ics-pick-${message.type}`"
                                        @change="pick(message, $event)"
                                    >
                                        <NativeSelectOption value=""
                                            >The company's
                                            choice</NativeSelectOption
                                        >
                                        <NativeSelectOption
                                            v-for="option in message.picker
                                                .options"
                                            :key="option.id"
                                            :value="String(option.id)"
                                        >
                                            {{ option.name
                                            }}{{
                                                option.isSection
                                                    ? " (this section's)"
                                                    : ""
                                            }}
                                        </NativeSelectOption>
                                    </NativeSelect>
                                    </div>
                                </template>
                                <button
                                    type="button"
                                    class="h-7 rounded px-2 text-xs text-muted-foreground hover:bg-muted hover:text-foreground"
                                    :aria-expanded="openMessage === message.type"
                                    :data-testid="`ics-preview-${message.type}`"
                                    @click="openMessage = openMessage === message.type ? null : message.type"
                                >
                                    {{ openMessage === message.type ? "Hide" : "Preview" }}
                                </button>
                                <Link
                                    v-if="message.edit"
                                    :href="message.edit"
                                    class="h-7 rounded px-2 text-xs leading-7 text-muted-foreground hover:bg-muted hover:text-foreground"
                                    :data-testid="`ics-edit-${message.type}`"
                                    >Edit</Link
                                >
                            </div>
                        </div>
                        <pre
                            v-show="openMessage === message.type"
                            class="mt-1.5 mb-1 max-h-64 overflow-auto rounded-md border bg-muted/40 p-3 font-sans text-[13px] whitespace-pre-wrap wrap-anywhere"
                            :data-testid="`ics-message-body-${message.type}`"
                            >{{ message.body }}</pre
                        >
                    </li>
                </ul>
            </Card>

            <Card class="p-0" data-testid="ics-troopers">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3"
                >
                    <h2 class="text-sm font-semibold">
                        {{ section.designation }} troopers
                    </h2>
                    <!-- Planned, not built (07DEC26): IMO.Bot sends the PM and adds the leaders to it. Shown greyed
                         out once for the list, so leaders know it is coming (live feedback 11DEC26: not on every row). -->
                    <span
                        v-if="canMark"
                        tabindex="0"
                        class="ml-auto"
                        title="Coming later: IMO.Bot sends the ICS for you and adds the section's leaders to the PM."
                        data-testid="ics-bot"
                    >
                        <Button
                            size="sm"
                            variant="secondary"
                            disabled
                            aria-describedby="ics-bot-later"
                            ><PhRobot aria-hidden="true" />Send via
                            IMO.Bot</Button
                        >
                    </span>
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
                                <span
                                    class="font-normal text-muted-foreground"
                                    :title="signalText(trooper)"
                                    data-testid="ics-joined"
                                    >({{ joinedText(trooper) }})</span
                                >
                            </p>
                            <p
                                v-if="trooper.isNew || (!canMark && kindLabel(trooper))"
                                class="text-xs text-muted-foreground"
                                data-testid="ics-joined-more"
                            >
                                {{ [trooper.isNew ? `New in the last ${newDays} days` : null, !canMark && kindLabel(trooper) ? `${kindLabel(trooper)} message` : null].filter(Boolean).join(" · ") }}
                            </p>
                            <div
                                v-if="canMark"
                                class="mt-1 flex flex-wrap items-center gap-1.5"
                            >
                                <Label
                                    :for="`ics-kind-${trooper.id}`"
                                    class="text-xs text-muted-foreground"
                                    >Message</Label
                                >
                                <div class="w-64">
                                    <NativeSelect
                                        :id="`ics-kind-${trooper.id}`"
                                        class="h-7 text-xs"
                                        :model-value="pickedKind(trooper)"
                                        :disabled="kindBusy === trooper.id || previewing"
                                        :title="previewing ? READ_ONLY : undefined"
                                        :data-testid="`ics-kind-${trooper.id}`"
                                        @change="
                                            setKind(
                                                trooper,
                                                $event.target.value,
                                            )
                                        "
                                    >
                                        <NativeSelectOption value=""
                                            >{{ labelOf(trooper.detected) }} (from
                                            the roster)</NativeSelectOption
                                        >
                                        <NativeSelectOption
                                            v-for="message in messages"
                                            :key="message.type"
                                            :value="message.type"
                                            >{{
                                                message.label
                                            }}</NativeSelectOption
                                        >
                                    </NativeSelect>
                                </div>
                                <template
                                    v-if="
                                        trooper.signal === 'picked' &&
                                        trooper.type === 'ics_transfer'
                                    "
                                >
                                    <Label
                                        :for="`ics-from-${trooper.id}`"
                                        class="sr-only"
                                        >Transferred from</Label
                                    >
                                    <input
                                        :id="`ics-from-${trooper.id}`"
                                        type="text"
                                        maxlength="60"
                                        placeholder="From, such as 1/1/A/1-7"
                                        :value="trooper.from ?? ''"
                                        :disabled="kindBusy === trooper.id || previewing"
                                        class="h-7 w-44 rounded-md border border-input bg-card px-2 text-xs"
                                        :data-testid="`ics-from-${trooper.id}`"
                                        @change="setFrom(trooper, $event)"
                                    />
                                </template>
                            </div>
                        </div>
                        <Badge
                            v-if="trooper.sent"
                            variant="good"
                            data-testid="ics-sent"
                        >
                            <PhCheck aria-hidden="true" />Sent
                            {{ forumZulu(trooper.sent.at)
                            }}<template v-if="sentBy(trooper)">
                                by {{ sentBy(trooper) }}</template
                            >
                        </Badge>
                        <Badge
                            v-else-if="trooper.started"
                            :variant="
                                trooper.started.byYou ? 'neutral' : 'warn'
                            "
                            :title="`Shown for ${startedMinutes} minutes, or until it is marked sent.`"
                            data-testid="ics-started"
                            >{{ startedText(trooper) }}</Badge
                        >
                        <Badge
                            v-else
                            :variant="trooper.isNew ? 'warn' : 'neutral'"
                            data-testid="ics-not-sent"
                            >Not sent</Badge
                        >
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                size="sm"
                                variant="secondary"
                                data-testid="ics-copy"
                                @click="copyMessage(trooper)"
                                ><PhCopy aria-hidden="true" />Copy
                                message</Button
                            >
                            <Button
                                v-if="pmUrl(trooper)"
                                as-child
                                size="sm"
                                variant="secondary"
                            >
                                <a
                                    :href="pmUrl(trooper)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    data-testid="ics-pm"
                                    @click="started(trooper)"
                                    ><PhArrowSquareOut aria-hidden="true" />Open
                                    forum PM</a
                                >
                            </Button>
                            <template v-if="canMark">
                                <Button variant="primary"
                                    v-if="!trooper.sent"
                                    size="sm"
                                    :disabled="busy === trooper.id || previewing"
                                    :title="previewing ? READ_ONLY : undefined"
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
                                    :disabled="busy === trooper.id || previewing"
                                    :title="previewing ? READ_ONLY : undefined"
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
    </div>
</template>
