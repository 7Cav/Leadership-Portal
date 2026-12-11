<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { PhMagnifyingGlass, PhPause, PhPlay } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { LOG_LEVELS, countLevels, filterLogs } from '@/lib/console';

// The developer console's Logs panel (#834): the shared daily log file that portal-app, queue and scheduler all write,
// followed live (a read every 2 seconds from where the last ended), newest at the bottom as `tail -f` shows it.
// Filters by level, by source and by text; an entry with context opens to show it. Pause stops following.
const props = defineProps({
    endpoint: { type: String, default: '/settings/console/logs' },
    everyMs: { type: Number, default: 2000 },
    // The most entries kept on the page; the oldest go first.
    keep: { type: Number, default: 2000 },
});

const entries = ref([]);
const file = ref(null);
const following = ref(true);
const failed = ref(false);
const level = ref('all');
const source = ref(null);
const text = ref('');
const opened = ref(new Set());
const list = ref(null);

let offset = null;
let date = null;
let timer = null;

const today = () => new Date().toISOString().slice(0, 10);
const sources = computed(() => [...new Set(entries.value.map((entry) => entry.source).filter(Boolean))].sort());
const counts = computed(() => countLevels(entries.value));
const shown = computed(() => filterLogs(entries.value, { level: level.value, source: source.value, text: text.value }));

async function read() {
    // A new day is a new file: start it from its end.
    if (date !== today()) {
        date = today();
        offset = null;
    }
    const query = new URLSearchParams({ date, ...(offset !== null ? { offset: String(offset) } : {}) });
    try {
        const response = await fetch(`${props.endpoint}?${query}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        // Signed out (401, 419) or no longer allowed (403, 404): reading again will not help, so the panel stops.
        if ([401, 403, 404, 419].includes(response.status)) {
            following.value = false;
            clearTimeout(timer);
            failed.value = true;
            return;
        }
        if (!response.ok) throw new Error(`The log answered ${response.status}`);
        const data = await response.json();
        failed.value = false;
        file.value = data.file;
        offset = data.offset;
        if (data.reset) entries.value = [];
        if (data.entries.length) {
            const atBottom = !list.value || list.value.scrollHeight - list.value.scrollTop - list.value.clientHeight < 24;
            entries.value = [...entries.value, ...data.entries].slice(-props.keep);
            if (atBottom) {
                await nextTick();
                if (list.value) list.value.scrollTop = list.value.scrollHeight;
            }
        }
    } catch (error) {
        console.error('The console log could not be read', error);
        failed.value = true;
    }
}

function schedule() {
    clearTimeout(timer);
    if (following.value) timer = setTimeout(async () => {
        await read();
        schedule();
    }, props.everyMs);
}

function toggleFollowing() {
    following.value = !following.value;
    if (following.value) read().then(schedule);
    else clearTimeout(timer);
}

function toggle(entry) {
    const next = new Set(opened.value);
    next.has(entry.id) ? next.delete(entry.id) : next.add(entry.id);
    opened.value = next;
}

onMounted(() => read().then(schedule));
onBeforeUnmount(() => clearTimeout(timer));

const LEVEL_WORD = { info: 'Info', warning: 'Warning', error: 'Error' };
const LEVEL_TONE = { info: 'text-muted-foreground', warning: 'text-warning font-semibold', error: 'text-destructive font-semibold' };
const time = (at) => (at ? at.slice(11) : '');
</script>

<template>
    <section class="flex min-h-0 w-[380px] shrink-0 flex-col overflow-hidden rounded-md border border-border bg-card" aria-labelledby="console-logs" data-testid="console-logs">
        <header class="space-y-2.5 border-b border-border px-4 py-3">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <h2 id="console-logs" class="font-semibold">Logs</h2>
                    <p class="truncate font-mono text-[12px] text-muted-foreground">{{ file ?? 'Reading…' }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <span v-if="failed" class="text-[12px] text-destructive" role="status">Could not read the log</span>
                    <span v-else-if="following" class="flex items-center gap-1.5 text-[12px] text-success" role="status"><span class="size-1.5 rounded-full bg-success" aria-hidden="true" />Following</span>
                    <span v-else class="text-[12px] text-muted-foreground" role="status">Paused</span>
                    <Button size="sm" variant="ghost" data-testid="logs-pause" @click="toggleFollowing">
                        <component :is="following ? PhPause : PhPlay" class="size-3.5" aria-hidden="true" />{{ following ? 'Pause' : 'Follow' }}
                    </Button>
                </div>
            </div>
            <div class="flex rounded-md border border-border p-0.5" role="group" aria-label="Level">
                <button
                    v-for="filter in LOG_LEVELS"
                    :key="filter.id"
                    type="button"
                    class="flex h-6 flex-1 items-center justify-center gap-1 rounded text-[12px]"
                    :class="level === filter.id ? 'bg-muted font-semibold' : 'text-muted-foreground hover:text-foreground'"
                    :aria-pressed="level === filter.id"
                    :data-testid="`logs-level-${filter.id}`"
                    @click="level = filter.id"
                >
                    {{ filter.label }} <span class="text-muted-foreground tabular-nums">{{ counts[filter.id] }}</span>
                </button>
            </div>
            <div class="flex gap-2">
                <label class="flex h-8 min-w-0 flex-1 items-center gap-2 rounded-md border border-input bg-card px-2.5">
                    <PhMagnifyingGlass class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    <span class="sr-only">Search the logs</span>
                    <input v-model="text" class="min-w-0 flex-1 bg-transparent text-[13px] outline-none placeholder:text-muted-foreground" placeholder="Search the logs" data-testid="logs-search" />
                </label>
                <label class="sr-only" for="logs-source">Source</label>
                <select id="logs-source" v-model="source" class="h-8 rounded-md border border-input bg-card px-2 text-[12px]" data-testid="logs-source">
                    <option :value="null">All sources</option>
                    <option v-for="name in sources" :key="name" :value="name">{{ name }}</option>
                </select>
            </div>
        </header>
        <ol ref="list" class="min-h-0 flex-1 overflow-y-auto py-1 font-mono text-[12px] leading-[18px]" data-testid="logs-list">
            <li v-if="!shown.length" class="px-4 py-6 text-center font-sans text-[13px] text-muted-foreground">{{ entries.length ? 'No line matches these filters.' : 'Nothing logged today yet.' }}</li>
            <li
                v-for="entry in shown"
                :key="entry.id"
                class="border-l-2 px-3.5 py-1.5"
                :class="entry.level === 'error' ? 'border-destructive bg-destructive/5' : entry.level === 'warning' ? 'border-warning bg-warning/6' : 'border-transparent'"
                :data-testid="`log-${entry.id}`"
            >
                <p class="flex gap-2 text-muted-foreground">
                    <span>{{ time(entry.at) }}</span>
                    <span :class="LEVEL_TONE[entry.level]">{{ LEVEL_WORD[entry.level] }}</span>
                    <span class="ml-auto">{{ entry.source }}</span>
                </p>
                <p class="font-sans text-[13px] break-words">{{ entry.text }}</p>
                <button v-if="entry.context" type="button" class="mt-0.5 text-[12px] text-muted-foreground underline underline-offset-2" :aria-expanded="opened.has(entry.id)" @click="toggle(entry)">
                    {{ opened.has(entry.id) ? 'Hide context' : 'Context' }}
                </button>
                <pre v-if="entry.context && opened.has(entry.id)" class="mt-1 whitespace-pre-wrap break-all text-muted-foreground">{{ entry.context }}</pre>
            </li>
        </ol>
        <p class="border-t border-border px-4 py-2 text-[12px] text-muted-foreground">Written by portal-app, queue and scheduler. Kept 14 days.</p>
    </section>
</template>
