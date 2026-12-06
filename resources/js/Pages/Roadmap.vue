<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { PhDotsSixVertical, PhKanban, PhPencilSimple, PhPlus, PhTrash } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import EmptyState from '@/components/EmptyState.vue';
import ReasonDialog from '@/components/ReasonDialog.vue';
import { onHttpException } from '@/lib/httpError';

// The roadmap board: a Topics column (suggestions and work not scheduled yet), then one column per month. Anyone
// suggests a topic. Admins drag topics between and within columns, set their status, and group them in epics that start
// in a month; the move also works from a topic's edit dialog, for touch screens and keyboards. Whoever suggested a topic
// may edit or remove it while it is still an unscheduled idea. The server enforces every rule; `canChange` only hides
// the controls.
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

const STATUS_VARIANT = { idea: 'outline', planned: 'secondary', in_progress: 'warning', done: 'success' };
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
    all: props.items.filter((item) => item.month === month),
    cards: props.items.filter((item) => item.month === month && shown(item)),
    starting: month === null ? [] : props.epics.filter((epic) => epic.startsMonth === month),
})));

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

// ── Topic dialog: suggest, edit, move, remove ──
const topicOpen = ref(false);
const editing = ref(null);
const topicForm = useForm({ title: '', details: '', epic_id: null, issue_number: null, status: null, month: null });

function openSuggest(month = null) {
    editing.value = null;
    topicForm.reset();
    topicForm.clearErrors();
    topicForm.month = month;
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

const doneCount = computed(() => props.items.filter((item) => item.status === 'done').length);
</script>

<template>
    <Head title="Roadmap · 7Cav Leadership Portal" />

    <div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="max-w-2xl">
                <h1 class="text-xl font-semibold tracking-tight">Roadmap</h1>
                <p class="text-[13px] text-muted-foreground">
                    The portal is here to make a leader's admin lighter, so more time goes to playing and recruiting. Suggest a topic and
                    the Admins will plan it in.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button v-if="canAdd" size="sm" data-testid="roadmap-suggest" @click="openSuggest()"><PhPlus aria-hidden="true" />Suggest a topic</Button>
                <Button v-if="canManage" size="sm" variant="outline" data-testid="roadmap-new-epic" @click="openEpic()"><PhPlus aria-hidden="true" />New epic</Button>
            </div>
        </div>

        <div v-if="epics.length" class="flex flex-wrap items-center gap-1.5" data-testid="roadmap-epics">
            <span class="mr-1 text-xs text-muted-foreground">Epics</span>
            <Button
                size="sm"
                :variant="epicFilter === null ? 'secondary' : 'ghost'"
                class="h-7 px-2 text-xs"
                :aria-pressed="epicFilter === null"
                @click="epicFilter = null"
            >
                All
            </Button>
            <span v-for="epic in epics" :key="epic.id" class="inline-flex items-center">
                <Button
                    size="sm"
                    :variant="epicFilter === epic.id ? 'secondary' : 'ghost'"
                    class="h-7 gap-1.5 px-2 text-xs"
                    :aria-pressed="epicFilter === epic.id"
                    :data-testid="`roadmap-epic-${epic.id}`"
                    @click="epicFilter = epicFilter === epic.id ? null : epic.id"
                >
                    <span class="size-2 shrink-0 rounded-full" :style="{ background: epicById[epic.id].color }" aria-hidden="true" />
                    {{ epic.title }}
                    <span v-if="epic.startsMonth" class="text-muted-foreground tabular-nums">from {{ monthLabel(epic.startsMonth) }}</span>
                </Button>
                <Button
                    v-if="canManage"
                    size="icon-sm"
                    variant="ghost"
                    class="size-6"
                    :aria-label="`Edit epic ${epic.title}`"
                    :data-testid="`roadmap-epic-edit-${epic.id}`"
                    @click="openEpic(epic)"
                >
                    <PhPencilSimple aria-hidden="true" />
                </Button>
            </span>
        </div>

        <p class="text-xs text-muted-foreground tabular-nums" data-testid="roadmap-stat">
            {{ items.length === 1 ? '1 topic' : `${items.length} topics` }}, {{ doneCount }} done<template v-if="canManage">. Drag a topic to plan it in a month.</template>
        </p>

        <div class="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-3" data-testid="roadmap-board">
            <section
                v-for="column in columns"
                :key="column.key"
                class="flex w-72 shrink-0 snap-start flex-col rounded-lg border border-border bg-muted/30"
                :class="{ 'ring-2 ring-ring': drop && drop.month === column.month }"
                :aria-label="column.month === null ? 'Topics' : monthLabel(column.month)"
                :data-testid="`roadmap-column-${column.key}`"
                @dragover="onDragOver($event, column)"
                @dragleave.self="drop = null"
                @drop="onDrop($event, column)"
            >
                <header class="space-y-1 border-b border-border px-3 py-2">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-[13px] font-semibold tabular-nums">
                            {{ column.month === null ? 'Topics' : monthLabel(column.month) }}
                            <span v-if="column.month === currentMonth" class="ml-1 text-xs font-normal text-muted-foreground">this month</span>
                        </h2>
                        <span class="text-xs text-muted-foreground tabular-nums">{{ column.cards.length }}</span>
                    </div>
                    <p v-if="column.month === null" class="text-xs text-muted-foreground">Suggestions and work not planned in a month yet.</p>
                    <p
                        v-for="epic in column.starting"
                        :key="epic.id"
                        class="flex items-center gap-1.5 text-xs text-muted-foreground"
                        :data-testid="`roadmap-epic-start-${epic.id}`"
                    >
                        <span class="size-2 shrink-0 rounded-full" :style="{ background: epicById[epic.id].color }" aria-hidden="true" />
                        {{ epic.title }} starts
                    </p>
                </header>

                <ol class="flex min-h-24 flex-1 flex-col gap-2 p-2">
                    <li
                        v-for="item in column.cards"
                        :key="item.id"
                        :data-roadmap-card="item.id"
                        :data-testid="`roadmap-card-${item.id}`"
                        :draggable="canManage"
                        class="group relative rounded-md border border-border bg-card p-2.5 text-[13px] shadow-xs"
                        :class="{
                            'opacity-40': dragging && dragging.id === item.id,
                            'cursor-grab': canManage,
                            'before:absolute before:inset-x-0 before:-top-1.5 before:h-0.5 before:rounded before:bg-ring':
                                drop && drop.month === column.month && drop.before === item.id && dragging?.id !== item.id,
                        }"
                        @dragstart="onDragStart($event, item)"
                        @dragend="onDragEnd"
                    >
                        <button type="button" class="block w-full text-left" :data-testid="`roadmap-open-${item.id}`" @click="openTopic(item)">
                            <span class="flex items-start gap-1.5">
                                <PhDotsSixVertical v-if="canManage" class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="font-medium break-words">{{ item.title }}</span>
                            </span>
                        </button>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5 text-xs">
                            <Badge :variant="STATUS_VARIANT[item.status]" :data-testid="`roadmap-status-${item.id}`">{{ statusLabel(item.status) }}</Badge>
                            <span v-if="item.epicId && epicById[item.epicId]" class="inline-flex items-center gap-1 text-muted-foreground">
                                <span class="size-2 shrink-0 rounded-full" :style="{ background: epicById[item.epicId].color }" aria-hidden="true" />
                                {{ epicById[item.epicId].title }}
                            </span>
                            <a
                                v-if="item.issueNumber"
                                :href="`${issueUrl}${item.issueNumber}`"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-muted-foreground tabular-nums underline-offset-2 hover:underline"
                                >#{{ item.issueNumber }}</a
                            >
                        </div>
                        <p v-if="item.status === 'idea' && item.author" class="mt-1.5 text-xs text-muted-foreground">Suggested by {{ item.author }}</p>
                    </li>
                    <li v-if="drop && drop.month === column.month && drop.before === null" class="h-0.5 rounded bg-ring" aria-hidden="true" />
                    <li v-if="column.cards.length === 0 && !(drop && drop.month === column.month)" class="grid flex-1 place-items-center px-2 text-center text-xs text-muted-foreground">
                        {{ column.month === null ? 'No topics waiting.' : 'Nothing planned yet.' }}
                    </li>
                </ol>

                <Button
                    v-if="canManage && column.month !== null"
                    size="sm"
                    variant="ghost"
                    class="m-2 mt-0 justify-start text-xs text-muted-foreground"
                    :data-testid="`roadmap-add-${column.key}`"
                    @click="openSuggest(column.month)"
                >
                    <PhPlus aria-hidden="true" />Add a topic
                </Button>
            </section>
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
                    Something the portal should do, or do better. It goes to Topics, where the Admins plan it in.
                </DialogDescription>
            </DialogHeader>

            <div v-if="readOnly" class="space-y-3 text-[13px]" data-testid="roadmap-topic-view">
                <p v-if="editing.details" class="break-words whitespace-pre-line">{{ editing.details }}</p>
                <p v-else class="text-muted-foreground">No details.</p>
                <p class="text-xs text-muted-foreground">
                    {{ statusLabel(editing.status) }}<template v-if="editing.month">, {{ monthLabel(editing.month) }}</template>
                    <template v-if="editing.epicId && epicById[editing.epicId]">, {{ epicById[editing.epicId].title }}</template>
                    <template v-if="editing.author">. Suggested by {{ editing.author }}</template>
                </p>
            </div>

            <form v-else class="space-y-3" @submit.prevent="saveTopic">
                <div class="space-y-1">
                    <Label for="roadmap-title">Title</Label>
                    <Input id="roadmap-title" v-model="topicForm.title" maxlength="120" data-testid="roadmap-title" />
                    <p v-if="topicForm.errors.title" class="text-xs text-destructive" role="alert">{{ topicForm.errors.title }}</p>
                </div>
                <div class="space-y-1">
                    <Label for="roadmap-details">Details</Label>
                    <Textarea id="roadmap-details" v-model="topicForm.details" rows="4" maxlength="2000" data-testid="roadmap-details" />
                    <p v-if="topicForm.errors.details" class="text-xs text-destructive" role="alert">{{ topicForm.errors.details }}</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div v-if="epics.length" class="space-y-1">
                        <Label for="roadmap-epic">Epic</Label>
                        <NativeSelect id="roadmap-epic" v-model="topicForm.epic_id" data-testid="roadmap-epic">
                            <NativeSelectOption :value="null">None</NativeSelectOption>
                            <NativeSelectOption v-for="epic in epics" :key="epic.id" :value="epic.id">{{ epic.title }}</NativeSelectOption>
                        </NativeSelect>
                    </div>
                    <div class="space-y-1">
                        <Label for="roadmap-issue">GitHub issue</Label>
                        <Input id="roadmap-issue" v-model.number="topicForm.issue_number" type="number" min="1" placeholder="Number" data-testid="roadmap-issue" />
                    </div>
                    <template v-if="canManage">
                        <div class="space-y-1">
                            <Label for="roadmap-month">Month</Label>
                            <NativeSelect id="roadmap-month" v-model="topicForm.month" data-testid="roadmap-month">
                                <NativeSelectOption :value="null">Topics (not planned)</NativeSelectOption>
                                <NativeSelectOption v-for="month in months" :key="month" :value="month">{{ monthLabel(month) }}</NativeSelectOption>
                            </NativeSelect>
                        </div>
                        <div class="space-y-1">
                            <Label for="roadmap-status">Status</Label>
                            <NativeSelect id="roadmap-status" v-model="topicForm.status" data-testid="roadmap-status">
                                <NativeSelectOption v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</NativeSelectOption>
                            </NativeSelect>
                        </div>
                    </template>
                </div>
                <p v-if="editing?.author" class="text-xs text-muted-foreground">Suggested by {{ editing.author }}</p>

                <DialogFooter class="gap-2 sm:justify-between">
                    <Button
                        v-if="editing"
                        type="button"
                        variant="ghost"
                        class="text-destructive"
                        data-testid="roadmap-remove"
                        @click="removeOpen = true"
                    >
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
                <DialogDescription>A larger piece of work. Its topics can be planned across several months.</DialogDescription>
            </DialogHeader>
            <form class="space-y-3" @submit.prevent="saveEpic">
                <div class="space-y-1">
                    <Label for="epic-title">Title</Label>
                    <Input id="epic-title" v-model="epicForm.title" maxlength="120" data-testid="epic-title" />
                    <p v-if="epicForm.errors.title" class="text-xs text-destructive" role="alert">{{ epicForm.errors.title }}</p>
                </div>
                <div class="space-y-1">
                    <Label for="epic-details">Details</Label>
                    <Textarea id="epic-details" v-model="epicForm.details" rows="3" maxlength="2000" data-testid="epic-details" />
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label for="epic-starts">Starts</Label>
                        <Input id="epic-starts" v-model="epicForm.starts_month" type="month" data-testid="epic-starts" />
                        <p v-if="epicForm.errors.starts_month" class="text-xs text-destructive" role="alert">{{ epicForm.errors.starts_month }}</p>
                    </div>
                    <div class="space-y-1">
                        <Label for="epic-issue">GitHub issue</Label>
                        <Input id="epic-issue" v-model.number="epicForm.issue_number" type="number" min="1" placeholder="Number" data-testid="epic-issue" />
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
