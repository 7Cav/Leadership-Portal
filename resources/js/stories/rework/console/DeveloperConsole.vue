<script setup>
import { computed, onMounted, ref } from 'vue';
import {
    PhArrowsOut,
    PhCaretDown,
    PhCommand,
    PhKeyReturn,
    PhMagnifyingGlass,
    PhMinus,
    PhPause,
    PhPlus,
    PhShieldCheck,
    PhSidebar,
    PhX,
} from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import FNotice from '../foundation/FNotice.vue';
import { floating, input, kbd, panel, text } from '../foundation/foundation.js';
import { closedLine, gate, logs, palette, scrollback, session, tabs } from './data.js';
import TerminalPane from './TerminalPane.vue';

// Settings › Developer console. Only users with console access see it (granted from the host shell with
// `php artisan portal:console <user>`, never in the portal). Opening a session takes a reason and a 7cav.us sign-in
// from the last 15 minutes; the session is a real `sh` in portal-app as www-data and closes after 30 minutes without
// input or 4 hours in all. The terminal is the one loud thing on the page; everything around it is the quiet
// Field manual foundation.
const props = defineProps({
    screen: {
        type: String,
        required: true,
        validator: (value) => ['gate', 'gate-fresh', 'shell', 'palette', 'idle', 'closed'].includes(value),
    },
});

// The Logs panel follows the file: it opens on the newest line.
const logList = ref(null);
onMounted(() => {
    if (logList.value) logList.value.scrollTop = logList.value.scrollHeight;
});

const atGate = computed(() => props.screen === 'gate' || props.screen === 'gate-fresh');
const fresh = computed(() => props.screen === 'gate-fresh');
const closed = computed(() => props.screen === 'closed');
const lines = computed(() => (closed.value ? [...scrollback.slice(0, -1), [], closedLine] : scrollback));

const LEVELS = {
    info: { word: 'Info', tone: 'text-muted-foreground' },
    warning: { word: 'Warning', tone: 'text-warning font-semibold' },
    error: { word: 'Error', tone: 'text-destructive font-semibold' },
};
const levelFilters = [
    { id: 'all', label: 'All', count: logs.counts.all, on: true },
    { id: 'info', label: 'Info', count: logs.counts.info },
    { id: 'warning', label: 'Warnings', count: logs.counts.warning },
    { id: 'error', label: 'Errors', count: logs.counts.error },
];

// The dark chrome around the terminal: tabs and tools on top, the session line underneath.
const tool = 'grid size-7 place-items-center rounded text-[hsl(75_8%_66%)] hover:bg-[hsl(75_6%_16%)] hover:text-[hsl(75_12%_90%)]';
</script>

<template>
    <AppShell active="console" developer :crumbs="['Developer', 'Console']" title="Console">
        <template #description>
            <template v-if="atGate">A shell in portal-app as www-data, the same as <code class="font-mono text-compact">docker compose exec portal-app sh</code>.</template>
            <template v-else>Session {{ session.id }}, opened at {{ session.openedAt }} for: {{ session.reason }}</template>
        </template>
        <template v-if="!atGate && !closed" #actions><FButton variant="danger">End session</FButton></template>

        <!-- The gate: a reason, and a 7cav.us sign-in from the last 15 minutes -->
        <div v-if="atGate" class="grid max-w-[1040px] grid-cols-[minmax(0,1fr)_340px] items-start gap-6">
            <form :class="[panel, 'space-y-5 p-6']" @submit.prevent>
                <h2 :class="text.section">Open a session</h2>

                <div>
                    <label for="console-reason" class="mb-1 block font-semibold">Reason</label>
                    <p id="console-reason-hint" :class="[text.secondary, 'mb-1.5']">What are you checking? Admins see it in Console history beside every line you enter.</p>
                    <textarea id="console-reason" rows="2" :class="[input, 'h-auto py-1.5']" aria-describedby="console-reason-hint" placeholder="e.g. LOA sync failed twice tonight">LOA sync failed twice tonight</textarea>
                </div>

                <div class="flex items-start gap-3 rounded-md border border-border bg-muted/60 px-4 py-3">
                    <PhShieldCheck class="mt-0.5 size-5 shrink-0" :class="fresh ? 'text-success' : 'text-gold-ink'" aria-hidden="true" />
                    <div v-if="fresh">
                        <p class="font-semibold">You signed in {{ gate.lastSignIn.fresh }}</p>
                        <p class="text-muted-foreground">Recent enough. The session opens straight away.</p>
                    </div>
                    <div v-else>
                        <p class="font-semibold">Confirm it's you on 7cav.us</p>
                        <p class="text-muted-foreground">Your last sign-in was {{ gate.lastSignIn.stale }}. A console session needs one from the last 15 minutes, so you go to 7cav.us and come straight back here.</p>
                    </div>
                </div>

                <dl class="grid grid-cols-[112px_minmax(0,1fr)] gap-x-3 gap-y-2 border-t border-border pt-4">
                    <dt class="text-muted-foreground">Recorded</dt>
                    <dd>Who, when, from which address, your reason, and every line you enter, in tinker too.</dd>
                    <dt class="text-muted-foreground">Not recorded</dt>
                    <dd>What the commands print.</dd>
                    <dt class="text-muted-foreground">Closes</dt>
                    <dd>After 30 minutes without input, or 4 hours after it opened.</dd>
                </dl>

                <div class="flex items-center gap-3">
                    <FButton variant="primary" size="lg">{{ fresh ? 'Open session' : 'Confirm on 7cav.us and open' }}</FButton>
                    <FButton variant="link" href="#">Cancel</FButton>
                </div>
            </form>

            <section :class="[panel, 'p-5']" aria-labelledby="console-recent">
                <h2 id="console-recent" class="mb-3 font-semibold">Your recent sessions</h2>
                <ul class="divide-y divide-border">
                    <li v-for="item in gate.recent" :key="item.when" class="py-2.5 first:pt-0 last:pb-0">
                        <p>{{ item.reason }}</p>
                        <p :class="text.secondary">{{ item.when }}, {{ item.lasted.toLowerCase() }}</p>
                    </li>
                </ul>
                <a href="#" :class="[text.link, 'mt-4 inline-block text-compact']">All sessions in Console history</a>
            </section>
        </div>

        <!-- A session -->
        <div v-else class="space-y-3">
            <FNotice v-if="screen === 'idle'" tone="warning" title="Your session closes in 1:52">
                Nothing was entered for 28 minutes. Press any key in the terminal, or stay connected here.
                <template #action><FButton>Stay connected</FButton></template>
            </FNotice>
            <FNotice v-if="closed" tone="info" title="Session closed after 30 minutes without input">
                The shell has ended. Its lines are in Console history; the scrollback below stays until you leave the page.
                <template #action><FButton variant="primary">Open a new session</FButton></template>
            </FNotice>

            <div class="flex min-h-[520px] gap-4" :class="screen === 'idle' || closed ? 'h-[calc(100vh-288px)]' : 'h-[calc(100vh-208px)]'">
                <!-- Terminal -->
                <div class="relative flex min-w-0 flex-1 flex-col overflow-hidden rounded-md border border-[hsl(75_6%_18%)] bg-[hsl(75_10%_7%)]">
                    <div class="flex h-10 shrink-0 items-stretch border-b border-[hsl(75_6%_16%)] bg-[hsl(75_8%_10%)] pr-2">
                        <div class="flex items-stretch" role="tablist" aria-label="Shells">
                            <div
                                v-for="tab in tabs"
                                :key="tab.id"
                                class="flex items-center gap-2 border-r border-[hsl(75_6%_16%)] pr-1.5 pl-3 font-mono text-caption"
                                :class="tab.active ? 'bg-[hsl(75_10%_7%)] text-[hsl(75_12%_90%)] shadow-[inset_0_2px_0_hsl(43_90%_58%)]' : 'text-[hsl(75_8%_60%)] hover:text-[hsl(75_12%_86%)]'"
                            >
                                <button type="button" role="tab" :aria-selected="tab.active" class="h-full">{{ tab.id }}&nbsp;&nbsp;{{ tab.label }}</button>
                                <button type="button" :class="[tool, 'size-5']" :aria-label="`Close tab ${tab.id}`"><PhX class="size-3" aria-hidden="true" /></button>
                            </div>
                            <button type="button" :class="[tool, 'mx-1.5 self-center']" aria-label="Open another tab"><PhPlus class="size-3.5" aria-hidden="true" /></button>
                        </div>
                        <div class="ml-auto flex items-center gap-1">
                            <button type="button" class="flex h-7 items-center gap-2 rounded px-2 text-caption text-[hsl(75_8%_70%)] hover:bg-[hsl(75_6%_16%)] hover:text-[hsl(75_12%_90%)]" :aria-expanded="screen === 'palette'">
                                Commands
                                <span class="flex gap-0.5"><kbd class="inline-grid h-5 min-w-5 place-items-center rounded border border-[hsl(75_6%_24%)] px-1 font-mono text-micro">Ctrl</kbd><kbd class="inline-grid h-5 min-w-5 place-items-center rounded border border-[hsl(75_6%_24%)] px-1 font-mono text-micro">K</kbd></span>
                            </button>
                            <span class="mx-1 h-4 w-px bg-[hsl(75_6%_20%)]" aria-hidden="true" />
                            <button type="button" :class="tool" aria-label="Find in the scrollback"><PhMagnifyingGlass class="size-4" aria-hidden="true" /></button>
                            <button type="button" :class="tool" aria-label="Smaller text"><PhMinus class="size-4" aria-hidden="true" /></button>
                            <button type="button" :class="tool" aria-label="Larger text"><PhPlus class="size-4" aria-hidden="true" /></button>
                            <button type="button" :class="[tool, 'text-[hsl(43_90%_60%)]']" aria-label="Logs panel" aria-pressed="true"><PhSidebar class="size-4 -scale-x-100" aria-hidden="true" /></button>
                            <button type="button" :class="tool" aria-label="Full screen"><PhArrowsOut class="size-4" aria-hidden="true" /></button>
                        </div>
                    </div>

                    <div class="min-h-0 flex-1">
                        <TerminalPane :lines="lines" :closed="closed" />
                    </div>

                    <div class="flex h-7 shrink-0 items-center gap-4 border-t border-[hsl(75_6%_16%)] bg-[hsl(75_8%_10%)] px-3 font-mono text-micro text-[hsl(75_8%_62%)]">
                        <span><span class="text-[hsl(43_90%_60%)]">www-data@portal-app</span> /var/www/html</span>
                        <span>{{ session.size }}</span>
                        <template v-if="closed"><span class="text-[hsl(36_90%_62%)]">Closed at 20:16Z</span></template>
                        <template v-else>
                            <span :class="screen === 'idle' ? 'text-[hsl(36_90%_62%)]' : ''">Idle {{ screen === 'idle' ? '28:08' : session.idle }}</span>
                            <span :class="screen === 'idle' ? 'text-[hsl(36_90%_62%)]' : ''">Closes in {{ screen === 'idle' ? '1:52' : session.endsIn }}</span>
                        </template>
                        <span class="ml-auto font-sans">Every line you enter is recorded</span>
                    </div>

                    <!-- Ctrl+K: insert a snippet at the prompt; nothing runs until Enter in the terminal -->
                    <div v-if="screen === 'palette'" class="absolute inset-0 top-10 bg-[hsl(75_10%_4%/0.55)]">
                        <div :class="[floating, 'mx-auto mt-10 w-[600px] max-w-[calc(100%-32px)] overflow-hidden']" role="dialog" aria-label="Commands">
                            <label class="flex h-11 items-center gap-2.5 border-b border-border px-3.5">
                                <PhCommand class="size-4 text-muted-foreground" aria-hidden="true" />
                                <span class="sr-only">Find a command</span>
                                <input class="min-w-0 flex-1 bg-transparent outline-none" :value="palette.query" />
                                <kbd :class="kbd">Esc</kbd>
                            </label>
                            <div class="max-h-[340px] overflow-y-auto p-1.5" role="listbox" aria-label="Commands">
                                <div v-for="group in palette.groups" :key="group.label" class="mb-1 last:mb-0">
                                    <p class="px-2.5 pt-1.5 pb-1 text-caption font-semibold text-muted-foreground">{{ group.label }}</p>
                                    <div
                                        v-for="item in group.items"
                                        :key="item.command"
                                        role="option"
                                        :aria-selected="item.active || false"
                                        class="flex items-center gap-3 rounded px-2.5 py-2"
                                        :class="item.active ? 'bg-muted shadow-[inset_3px_0_0_var(--primary)]' : 'hover:bg-muted/60'"
                                    >
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate font-mono text-compact">{{ item.command }}</p>
                                            <p :class="text.secondary">{{ item.does }}</p>
                                        </div>
                                        <PhKeyReturn v-if="item.active" class="size-4 text-muted-foreground" aria-hidden="true" />
                                    </div>
                                </div>
                            </div>
                            <p class="border-t border-border bg-muted/50 px-3.5 py-2 text-caption text-muted-foreground">Enter puts the command at the prompt. Nothing runs until you press Enter in the terminal.</p>
                        </div>
                    </div>
                </div>

                <!-- Logs -->
                <section :class="[panel, 'flex w-[380px] shrink-0 flex-col overflow-hidden']" aria-labelledby="console-logs">
                    <header class="space-y-2.5 border-b border-border px-4 py-3">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <h2 id="console-logs" class="font-semibold">Logs</h2>
                                <p :class="[text.secondary, 'truncate font-mono']">{{ logs.file }}</p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <span class="flex items-center gap-1.5 text-caption text-success"><span class="size-1.5 rounded-full bg-success" aria-hidden="true" />Following</span>
                                <FButton size="sm" variant="ghost"><PhPause class="size-3.5" aria-hidden="true" />Pause</FButton>
                            </div>
                        </div>
                        <div class="flex rounded-md border border-border p-0.5" role="group" aria-label="Level">
                            <button
                                v-for="filter in levelFilters"
                                :key="filter.id"
                                type="button"
                                class="flex h-6 flex-1 items-center justify-center gap-1 rounded text-caption"
                                :class="filter.on ? 'bg-muted font-semibold' : 'text-muted-foreground hover:text-foreground'"
                                :aria-pressed="filter.on || false"
                            >
                                {{ filter.label }} <span class="tabular-nums text-muted-foreground">{{ filter.count }}</span>
                            </button>
                        </div>
                        <div class="flex gap-2">
                            <label class="flex h-8 min-w-0 flex-1 items-center gap-2 rounded-md border border-input bg-card px-2.5">
                                <PhMagnifyingGlass class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                <span class="sr-only">Search the logs</span>
                                <input class="min-w-0 flex-1 bg-transparent text-compact outline-none placeholder:text-muted-foreground" placeholder="Search the logs" />
                            </label>
                            <button type="button" class="inline-flex h-8 items-center gap-1 rounded-md border border-input bg-card px-2 text-caption hover:bg-muted">All sources<PhCaretDown class="size-3 text-muted-foreground" aria-hidden="true" /></button>
                        </div>
                    </header>
                    <ol ref="logList" class="min-h-0 flex-1 overflow-y-auto py-1 font-mono text-caption leading-[18px]">
                        <li v-for="(line, index) in logs.lines" :key="index" class="border-l-2 px-3.5 py-1.5" :class="line.level === 'error' ? 'border-destructive bg-destructive/5' : line.level === 'warning' ? 'border-warning bg-warning/6' : 'border-transparent'">
                            <p class="flex gap-2 text-muted-foreground">
                                <span>{{ line.at }}</span>
                                <span :class="LEVELS[line.level].tone">{{ LEVELS[line.level].word }}</span>
                                <span class="ml-auto">{{ line.source }}</span>
                            </p>
                            <p class="font-sans text-compact break-words">{{ line.text }}</p>
                            <p v-if="line.detail" class="mt-0.5 text-muted-foreground">{{ line.detail }}</p>
                        </li>
                    </ol>
                    <p class="border-t border-border px-4 py-2 text-caption text-muted-foreground">Written by portal-app, queue and scheduler. Kept 14 days.</p>
                </section>
            </div>
        </div>
    </AppShell>
</template>
