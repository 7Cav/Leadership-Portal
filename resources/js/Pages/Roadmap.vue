<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { PhCheck, PhKanban, PhPencilSimple, PhPlus, PhTrash, PhX } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import EmptyState from '@/components/EmptyState.vue';
import ReasonDialog from '@/components/ReasonDialog.vue';
import { onHttpException } from '@/lib/httpError';

// The roadmap board: a Topics column (suggestions and work not planned yet), then one column per month. Above the
// columns, each epic runs as a bar from the month it starts to the last month one of its topics is planned in; a click
// shows only that epic's topics. Anyone suggests a topic. Admins drag topics between and within columns, set their
// status, and write the epics; the move also works from a topic's dialog, for touch screens and keyboards. Whoever
// suggested a topic may edit or remove it while it is still an unplanned idea. The server enforces every rule;
// `canChange` only hides the controls.
const props = defineProps({
    months: { type: Array, required: true },
    currentMonth: { type: String, required: true },
    items: { type: Array, required: true },
    epics: { type: Array, required: true },
    statuses: { type: Array, required: true },
    issueUrl: { type: String, required: true },
    canAdd: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
});

const MONTH_NAMES = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
// `2026-12` as the forum writes months: DEC26.
function monthLabel(month) {
    const [year, number] = month.split('-');

    return `${MONTH_NAMES[Number(number) - 1]}${year.slice(2)}`;
}

// A status reads as a small colored dot and its name: quiet enough for a column full of them.
const STATUS_DOT = { idea: 'bg-muted-foreground/50', planned: 'bg-info', pre_development: 'bg-warning/50', in_development: 'bg-warning', finished: 'bg-success/60', live: 'bg-success' };
const statusLabel = (value) => props.statuses.find((status) => status.value === value)?.label ?? value;

// Each epic keeps one of the chart colors, by its place in the list.
const EPIC_COLORS = ['var(--chart-4)', 'var(--chart-3)', 'var(--chart-1)', 'var(--chart-5)', 'var(--chart-2)'];
const epicById = computed(() => Object.fromEntries(props.epics.map((epic, index) => [epic.id, { ...epic, color: EPIC_COLORS[index % EPIC_COLORS.length] }])));

const epicFilter = ref(null);
const shown = (item) => epicFilter.value === null || item.epicId === epicFilter.value;

// Topics (`month: null`) first, then every month on the board, each with its cards in order.
const columns = computed(() => [null, ...props.months].map((month) => ({
    month,
    key: month ?? 'topics',
    past: month !== null && month < props.currentMonth,
    all: props.items.filter((item) => item.month === month),
    cards: props.items.filter((item) => item.month === month && shown(item)),
})));

// Every epic, for the legend that filters the board.
const legend = computed(() => props.epics.map((epic) => epicById.value[epic.id]));

// The epic bars: grid columns from the month an epic starts (or its first planned topic) to its last planned topic. An
// epic with neither has no place in time yet and shows only in the legend.
const timeline = computed(() => props.epics.flatMap((epic) => {
    const at = (month) => props.months.indexOf(month) + 2;
    const used = props.items.filter((item) => item.epicId === epic.id && item.month && props.months.includes(item.month)).map((item) => at(item.month));
    const starts = epic.startsMonth && props.months.includes(epic.startsMonth);
    if (!starts && used.length === 0) return [];
    const start = starts ? at(epic.startsMonth) : Math.min(...used);

    return [{ ...epicById.value[epic.id], start, end: Math.max(start, ...used) }];
}));

const gridStyle = computed(() => ({ gridTemplateColumns: `repeat(${props.months.length + 1}, 17.5rem)` }));

// ── Drag and drop (Admins) ──
const dragging = ref(null);
const drop = ref(null); // { month, before }: the card id the dragged one lands above, or null for the bottom.

function onDragStart(event, item) {
    dragging.value = item;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', String(item.id));
}

function onDragEnd() {
    dragging.value = null;
    drop.value = null;
}

function onDragOver(event, column) {
    if (!dragging.value) return;
    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';

    const cards = [...event.currentTarget.querySelectorAll('[data-roadmap-card]')];
    const above = cards.find((card) => {
        const box = card.getBoundingClientRect();

        return event.clientY < box.top + box.height / 2;
    });
    drop.value = { month: column.month, before: above ? Number(above.dataset.roadmapCard) : null };
}

// Where the card lands in the whole column, which a filter may hide part of: above the card it was dropped on, or just
// after the last card shown.
function dropIndex(column, before) {
    const rest = column.all.filter((item) => item.id !== dragging.value.id);
    if (before !== null && before !== dragging.value.id) return rest.findIndex((item) => item.id === before);
    if (before === dragging.value.id) return column.all.findIndex((item) => item.id === before);
    const visible = column.cards.filter((item) => item.id !== dragging.value.id);

    return visible.length === 0 ? rest.length : rest.findIndex((item) => item.id === visible[visible.length - 1].id) + 1;
}

function onDrop(event, column) {
    event.preventDefault();
    if (!dragging.value || !drop.value) return onDragEnd();

    const item = dragging.value;
    const index = dropIndex(column, drop.value.before);
    onDragEnd();
    if (item.month === column.month && column.all.findIndex((other) => other.id === item.id) === index) return;

    moveTo(item, column.month, index);
}

function moveTo(item, month, index, options = {}) {
    router.post(`/roadmap/topics/${item.id}/move`, { month, index }, {
        preserveScroll: true,
        onHttpException: onHttpException('The topic was not moved', (message) => toast.error(message)),
        onError: (errors) => toast.error(Object.values(errors)[0] ?? 'The topic was not moved.'),
        ...options,
    });
}

// ── Topic dialog: suggest, read, edit, move, remove ──
const topicOpen = ref(false);
const editing = ref(null);
const topicForm = useForm({ title: '', details: '', epic_id: null, issue_number: null, status: null, month: null });

function openSuggest(month = null) {
    editing.value = null;
    topicForm.reset();
    topicForm.clearErrors();
    topicForm.month = month;
    topicForm.epic_id = epicFilter.value;
    topicForm.status = props.canManage ? (month === null ? 'idea' : 'planned') : null;
    topicOpen.value = true;
}

function openTopic(item) {
    editing.value = item;
    topicForm.clearErrors();
    topicForm.title = item.title;
    topicForm.details = item.details ?? '';
    topicForm.epic_id = item.epicId;
    topicForm.issue_number = item.issueNumber;
    topicForm.status = item.status;
    topicForm.month = item.month;
    topicOpen.value = true;
}

const readOnly = computed(() => editing.value !== null && !editing.value.canChange);

function saveTopic() {
    const item = editing.value;
    const failed = item ? 'The topic was not saved' : 'The topic was not added';
    const options = {
        preserveScroll: true,
        onHttpException: onHttpException(failed, (message) => toast.error(message)),
    };

    if (!item) {
        topicForm.transform((data) => ({ ...data, issue_number: data.issue_number || null })).post('/roadmap/topics', {
            ...options,
            onSuccess: () => {
                topicOpen.value = false;
                toast.success(props.canManage ? 'Topic added' : 'Thanks, your topic is on the board');
            },
        });

        return;
    }

    const month = topicForm.month;
    topicForm.transform(({ month: _month, ...data }) => ({ ...data, issue_number: data.issue_number || null })).patch(`/roadmap/topics/${item.id}`, {
        ...options,
        onSuccess: () => {
            topicOpen.value = false;
            // A new month from the dialog lands at the bottom of that column.
            if (props.canManage && month !== item.month) moveTo(item, month, 100000);
        },
    });
}

const removeOpen = ref(false);
const removing = ref(false);
const removeError = ref(null);
// An Admin removing someone else's suggestion gives a reason for the record, if they like.
const removeAsksReason = computed(() => editing.value !== null && !editing.value.mine);

function removeTopic(reason) {
    removing.value = true;
    removeError.value = null;
    router.delete(`/roadmap/topics/${editing.value.id}`, {
        data: { reason: reason ?? null },
        preserveScroll: true,
        onSuccess: () => {
            removeOpen.value = false;
            topicOpen.value = false;
        },
        onHttpException: onHttpException('The topic was not removed', (message) => (removeError.value = message)),
        onFinish: () => (removing.value = false),
    });
}

// ── Epic dialog (Admins) ──
const epicOpen = ref(false);
const editingEpic = ref(null);
const epicForm = useForm({ title: '', details: '', starts_month: '', issue_number: null });

function openEpic(epic = null) {
    editingEpic.value = epic;
    epicForm.clearErrors();
    epicForm.title = epic?.title ?? '';
    epicForm.details = epic?.details ?? '';
    epicForm.starts_month = epic?.startsMonth ?? '';
    epicForm.issue_number = epic?.issueNumber ?? null;
    epicOpen.value = true;
}

function saveEpic() {
    const epic = editingEpic.value;
    const send = epicForm.transform((data) => ({ ...data, starts_month: data.starts_month || null, issue_number: data.issue_number || null }));
    const options = {
        preserveScroll: true,
        onSuccess: () => (epicOpen.value = false),
        onHttpException: onHttpException('The epic was not saved', (message) => toast.error(message)),
    };
    epic ? send.patch(`/roadmap/epics/${epic.id}`, options) : send.post('/roadmap/epics', options);
}

const epicRemoveOpen = ref(false);

function removeEpic() {
    router.delete(`/roadmap/epics/${editingEpic.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            epicRemoveOpen.value = false;
            epicOpen.value = false;
            if (epicFilter.value === editingEpic.value?.id) epicFilter.value = null;
        },
        onHttpException: onHttpException('The epic was not removed', (message) => toast.error(message)),
    });
}

</script>

<template>
    <Head title="Roadmap · 7Cav Leadership Portal" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="max-w-xl space-y-1">
                <h1 class="text-xl font-semibold tracking-tight">Roadmap</h1>
                <p class="text-[13px] text-muted-foreground">Lighter admin for leaders, so more time goes to playing and recruiting.</p>
            </div>
            <div class="flex gap-2">
                <Button v-if="canManage" size="sm" variant="outline" data-testid="roadmap-new-epic" @click="openEpic()"><PhPlus aria-hidden="true" />New epic</Button>
                <Button v-if="canAdd" size="sm" data-testid="roadmap-suggest" @click="openSuggest()"><PhPlus aria-hidden="true" />Suggest a topic</Button>
            </div>
        </div>

        <div v-if="epics.length" class="flex flex-wrap items-center gap-x-1 gap-y-1.5" data-testid="roadmap-epics">
            <span class="mr-2 text-xs font-medium text-muted-foreground">Epics</span>
            <span v-for="epic in legend" :key="epic.id" class="group inline-flex items-center">
                <button
                    type="button"
                    class="inline-flex h-7 items-center gap-1.5 rounded-full px-2.5 text-xs transition-colors"
                    :class="epicFilter === epic.id ? 'bg-secondary text-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
                    :aria-pressed="epicFilter === epic.id"
                    :title="epic.details ?? epic.title"
                    :data-testid="`roadmap-epic-${epic.id}`"
                    @click="epicFilter = epicFilter === epic.id ? null : epic.id"
                >
                    <span class="size-2 shrink-0 rounded-full" :style="{ background: epic.color }" aria-hidden="true" />
                    {{ epic.title }}
                    <span v-if="epic.startsMonth" class="text-muted-foreground/80 tabular-nums">{{ monthLabel(epic.startsMonth) }}</span>
                </button>
                <button
                    v-if="canManage"
                    type="button"
                    class="grid size-6 place-items-center rounded-full text-muted-foreground opacity-0 transition group-hover:opacity-100 hover:bg-muted hover:text-foreground focus-visible:opacity-100"
                    :aria-label="`Edit epic ${epic.title}`"
                    :data-testid="`roadmap-epic-edit-${epic.id}`"
                    @click="openEpic(epic)"
                >
                    <PhPencilSimple class="size-3.5" aria-hidden="true" />
                </button>
            </span>
            <Button v-if="epicFilter !== null" size="sm" variant="ghost" class="h-7 px-2 text-xs text-muted-foreground" data-testid="roadmap-filter-clear" @click="epicFilter = null">
                <PhX aria-hidden="true" />Show all
            </Button>
        </div>

        <div class="-mx-1 overflow-x-auto px-1 pb-4" data-testid="roadmap-board">
            <div class="grid w-max gap-x-4 gap-y-1.5" :style="gridStyle">
                <!-- The epics that have a place in time, each a bar across the months it spans. -->
                <button
                    v-for="(epic, row) in timeline"
                    :key="`epic-${epic.id}`"
                    type="button"
                    class="flex h-8 min-w-0 items-center rounded-md px-3 text-left text-xs font-medium transition-colors"
                    :class="epicFilter === epic.id ? 'text-foreground' : 'text-foreground/85 hover:text-foreground'"
                    :style="{
                        gridColumn: `${epic.start} / ${epic.end + 1}`,
                        gridRow: row + 1,
                        background: `color-mix(in oklab, ${epic.color} ${epicFilter === epic.id ? 30 : 16}%, transparent)`,
                        boxShadow: `inset 3px 0 0 ${epic.color}`,
                    }"
                    :aria-pressed="epicFilter === epic.id"
                    :title="epic.details ?? epic.title"
                    :data-testid="`roadmap-bar-${epic.id}`"
                    @click="epicFilter = epicFilter === epic.id ? null : epic.id"
                >
                    <span class="truncate">{{ epic.title }}</span>
                </button>

                <!-- The columns. -->
                <section
                    v-for="(column, index) in columns"
                    :key="column.key"
                    class="mt-4 flex min-h-64 flex-col rounded-xl transition-colors"
                    :class="[
                        column.month === null ? 'border border-dashed border-border' : 'bg-muted/40',
                        column.month === currentMonth ? 'bg-primary/6 ring-1 ring-primary/30' : '',
                        drop && drop.month === column.month ? 'ring-2 ring-ring' : '',
                    ]"
                    :style="{ gridColumn: index + 1, gridRow: timeline.length + 1 }"
                    :aria-label="column.month === null ? 'Topics' : monthLabel(column.month)"
                    :data-testid="`roadmap-column-${column.key}`"
                    @dragover="onDragOver($event, column)"
                    @dragleave.self="drop = null"
                    @drop="onDrop($event, column)"
                >
                    <header class="flex items-baseline justify-between gap-2 px-4 pt-3.5 pb-2">
                        <h2 class="text-[13px] font-semibold tracking-wide tabular-nums" :class="{ 'text-muted-foreground': column.past }">
                            {{ column.month === null ? 'Topics' : monthLabel(column.month) }}
                        </h2>
                        <span v-if="column.month === currentMonth" class="text-[11px] font-medium text-primary">This month</span>
                        <span v-else-if="column.cards.length" class="text-[11px] text-muted-foreground tabular-nums">{{ column.cards.length }}</span>
                    </header>

                    <ol class="flex flex-1 flex-col gap-2 px-2.5 pb-2.5">
                        <li
                            v-for="item in column.cards"
                            :key="item.id"
                            :data-roadmap-card="item.id"
                            :data-testid="`roadmap-card-${item.id}`"
                            :draggable="canManage"
                            class="relative"
                            :class="{
                                'opacity-40': dragging && dragging.id === item.id,
                                'before:absolute before:inset-x-1 before:-top-1.5 before:h-0.5 before:rounded before:bg-ring':
                                    drop && drop.month === column.month && drop.before === item.id && dragging?.id !== item.id,
                            }"
                            @dragstart="onDragStart($event, item)"
                            @dragend="onDragEnd"
                        >
                            <button
                                type="button"
                                class="block w-full rounded-lg border border-border/70 bg-card px-3.5 py-3 text-left shadow-xs transition hover:border-border hover:shadow-sm"
                                :class="{ 'cursor-grab active:cursor-grabbing': canManage }"
                                :style="item.epicId && epicById[item.epicId] ? { borderLeft: `3px solid ${epicById[item.epicId].color}` } : null"
                                :data-testid="`roadmap-open-${item.id}`"
                                @click="openTopic(item)"
                            >
                                <span
                                    class="block text-[13px] leading-snug font-medium break-words"
                                    :class="{ 'text-muted-foreground': item.status === 'live' }"
                                    data-roadmap-title
                                    >{{ item.title }}</span
                                >
                                <span class="mt-2 flex items-center gap-1.5 text-[11px] text-muted-foreground" :data-testid="`roadmap-status-${item.id}`">
                                    <PhCheck v-if="item.status === 'live'" class="size-3 text-success" aria-hidden="true" />
                                    <span v-else class="size-1.5 rounded-full" :class="STATUS_DOT[item.status]" aria-hidden="true" />
                                    {{ statusLabel(item.status) }}
                                </span>
                            </button>
                        </li>
                        <li v-if="drop && drop.month === column.month && drop.before === null" class="mx-1 h-0.5 rounded bg-ring" aria-hidden="true" />
                        <li
                            v-if="column.cards.length === 0 && !(drop && drop.month === column.month)"
                            class="grid flex-1 place-items-center px-4 text-center text-xs text-muted-foreground/70"
                        >
                            {{ column.month === null ? 'Suggestions land here.' : '' }}
                        </li>
                    </ol>

                    <button
                        v-if="canManage && column.month !== null"
                        type="button"
                        class="mx-2.5 mb-2.5 flex items-center gap-1.5 rounded-md px-2 py-1.5 text-xs text-muted-foreground opacity-60 transition hover:bg-muted hover:opacity-100"
                        :data-testid="`roadmap-add-${column.key}`"
                        @click="openSuggest(column.month)"
                    >
                        <PhPlus aria-hidden="true" />Add a topic
                    </button>
                </section>
            </div>
        </div>

        <EmptyState v-if="items.length === 0" :icon="PhKanban" title="The roadmap is empty" class="py-6">
            Topics show here as soon as someone suggests one.
        </EmptyState>
    </div>

    <Dialog v-model:open="topicOpen">
        <DialogContent class="sm:max-w-lg" data-testid="roadmap-topic-dialog">
            <DialogHeader>
                <DialogTitle>{{ editing === null ? 'Suggest a topic' : readOnly ? editing.title : 'Edit topic' }}</DialogTitle>
                <DialogDescription v-if="editing === null && !canManage">
                    A feature the portal should have. It goes to Topics, where the Admins plan it in.
                </DialogDescription>
            </DialogHeader>

            <div v-if="readOnly" class="space-y-3 text-[13px]" data-testid="roadmap-topic-view">
                <p v-if="editing.details" class="break-words whitespace-pre-line">{{ editing.details }}</p>
                <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="size-1.5 rounded-full" :class="STATUS_DOT[editing.status]" aria-hidden="true" />{{ statusLabel(editing.status) }}
                    </span>
                    <span v-if="editing.month" class="tabular-nums">{{ monthLabel(editing.month) }}</span>
                    <span v-if="editing.epicId && epicById[editing.epicId]">{{ epicById[editing.epicId].title }}</span>
                    <a
                        v-if="editing.issueNumber"
                        :href="`${issueUrl}${editing.issueNumber}`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="tabular-nums underline underline-offset-2"
                        >Issue #{{ editing.issueNumber }}</a
                    >
                    <span v-if="editing.author">Suggested by {{ editing.author }}</span>
                </p>
            </div>

            <form v-else class="space-y-4" @submit.prevent="saveTopic">
                <div class="space-y-1.5">
                    <Label for="roadmap-title">Title</Label>
                    <Input id="roadmap-title" v-model="topicForm.title" maxlength="120" data-testid="roadmap-title" />
                    <p v-if="topicForm.errors.title" class="text-xs text-destructive" role="alert">{{ topicForm.errors.title }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label for="roadmap-details">Details</Label>
                    <Textarea id="roadmap-details" v-model="topicForm.details" rows="4" maxlength="2000" data-testid="roadmap-details" />
                    <p v-if="topicForm.errors.details" class="text-xs text-destructive" role="alert">{{ topicForm.errors.details }}</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div v-if="epics.length" class="space-y-1.5">
                        <Label for="roadmap-epic">Epic</Label>
                        <NativeSelect id="roadmap-epic" v-model="topicForm.epic_id" data-testid="roadmap-epic">
                            <NativeSelectOption :value="null">None</NativeSelectOption>
                            <NativeSelectOption v-for="epic in epics" :key="epic.id" :value="epic.id">{{ epic.title }}</NativeSelectOption>
                        </NativeSelect>
                    </div>
                    <template v-if="canManage">
                        <div class="space-y-1.5">
                            <Label for="roadmap-month">Month</Label>
                            <NativeSelect id="roadmap-month" v-model="topicForm.month" data-testid="roadmap-month">
                                <NativeSelectOption :value="null">Topics (not planned)</NativeSelectOption>
                                <NativeSelectOption v-for="month in months" :key="month" :value="month">{{ monthLabel(month) }}</NativeSelectOption>
                            </NativeSelect>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="roadmap-status">Status</Label>
                            <NativeSelect id="roadmap-status" v-model="topicForm.status" data-testid="roadmap-status">
                                <NativeSelectOption v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</NativeSelectOption>
                            </NativeSelect>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="roadmap-issue">GitHub issue</Label>
                            <Input id="roadmap-issue" v-model.number="topicForm.issue_number" type="number" min="1" placeholder="Optional" data-testid="roadmap-issue" />
                        </div>
                    </template>
                </div>
                <p v-if="editing?.author" class="text-xs text-muted-foreground">Suggested by {{ editing.author }}</p>

                <DialogFooter class="gap-2 sm:justify-between">
                    <Button v-if="editing" type="button" variant="ghost" class="text-destructive" data-testid="roadmap-remove" @click="removeOpen = true">
                        <PhTrash aria-hidden="true" />Remove
                    </Button>
                    <span v-else />
                    <Button type="submit" :disabled="topicForm.processing || topicForm.title.trim() === ''" data-testid="roadmap-save">
                        {{ editing === null ? (canManage ? 'Add topic' : 'Suggest') : 'Save' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ReasonDialog
        v-model:open="removeOpen"
        title="Remove this topic?"
        description="It leaves the roadmap for good."
        confirm-label="Remove"
        :require-reason="false"
        :optional-reason="removeAsksReason"
        destructive
        :processing="removing"
        :error="removeError"
        testid="roadmap-remove-dialog"
        @confirm="removeTopic"
    />

    <Dialog v-model:open="epicOpen">
        <DialogContent class="sm:max-w-lg" data-testid="roadmap-epic-dialog">
            <DialogHeader>
                <DialogTitle>{{ editingEpic ? 'Edit epic' : 'New epic' }}</DialogTitle>
                <DialogDescription>A big feature. Its topics can be planned across several months.</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="saveEpic">
                <div class="space-y-1.5">
                    <Label for="epic-title">Title</Label>
                    <Input id="epic-title" v-model="epicForm.title" maxlength="120" placeholder="S2 addition" data-testid="epic-title" />
                    <p v-if="epicForm.errors.title" class="text-xs text-destructive" role="alert">{{ epicForm.errors.title }}</p>
                </div>
                <div class="space-y-1.5">
                    <Label for="epic-details">Details</Label>
                    <Textarea id="epic-details" v-model="epicForm.details" rows="3" maxlength="2000" data-testid="epic-details" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="epic-starts">Starts</Label>
                        <Input id="epic-starts" v-model="epicForm.starts_month" type="month" data-testid="epic-starts" />
                        <p v-if="epicForm.errors.starts_month" class="text-xs text-destructive" role="alert">{{ epicForm.errors.starts_month }}</p>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="epic-issue">GitHub issue</Label>
                        <Input id="epic-issue" v-model.number="epicForm.issue_number" type="number" min="1" placeholder="Optional" data-testid="epic-issue" />
                    </div>
                </div>
                <DialogFooter class="gap-2 sm:justify-between">
                    <Button v-if="editingEpic" type="button" variant="ghost" class="text-destructive" data-testid="epic-remove" @click="epicRemoveOpen = true">
                        <PhTrash aria-hidden="true" />Remove
                    </Button>
                    <span v-else />
                    <Button type="submit" :disabled="epicForm.processing || epicForm.title.trim() === ''" data-testid="epic-save">
                        {{ editingEpic ? 'Save' : 'Add epic' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ReasonDialog
        v-model:open="epicRemoveOpen"
        title="Remove this epic?"
        description="Its topics stay on the board, without an epic."
        confirm-label="Remove"
        :require-reason="false"
        destructive
        testid="roadmap-epic-remove-dialog"
        @confirm="removeEpic"
    />
</template>
