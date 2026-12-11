<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PhArrowsIn, PhArrowsOut, PhCaretDown, PhCaretUp, PhMagnifyingGlass, PhMinus, PhPlus, PhShieldCheck, PhSidebar, PhX } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import CommandPalette from '@/components/console/CommandPalette.vue';
import ConsoleTerminal from '@/components/console/ConsoleTerminal.vue';
import LogsPanel from '@/components/console/LogsPanel.vue';
import { FONT_SIZES, clock, endingText, hoursMinutes } from '@/lib/console';
import { forumDate, zuluTime } from '@/lib/forumDate';
import { postJson } from '@/lib/postJson';

// Developer › Console (#834, the mockup in rework/console): a real `sh` in portal-app as www-data, for the
// people granted console access from the host shell. Opening takes a reason and a 7cav.us sign-in from the last 15
// minutes (else the round trip to 7cav.us, which brings the reason back and opens straight away). Each tab is its own
// session with its own single-use token. A session closes after 30 minutes without input (warned 2 minutes before)
// or 4 hours after it opened (a tab added without a fresh sign-in, with the tab it was added beside); a closed tab keeps
// its scrollback until the page is left. Nothing here decides what is recorded: the bridge records every line before
// the shell gets it.
const props = defineProps({
    signIn: { type: Object, required: true },
    resume: { type: String, default: null },
    error: { type: String, default: null },
    recent: { type: Array, default: () => [] },
    limits: { type: Object, required: true },
});

const REASON_MAX = 200;
const reason = ref(props.resume ?? '');
const opening = ref(false);
const problem = ref(props.error);

// `[{ n, session, token, openedAt, expiresAt, status, ended, idleMs, lastInput }]`, in the order opened.
const tabs = ref([]);
const activeN = ref(null);
const terminals = ref({});
const active = computed(() => tabs.value.find((tab) => tab.n === activeN.value) ?? null);
const anyOpen = computed(() => tabs.value.some((tab) => tab.status !== 'closed'));

const fontSize = ref(FONT_SIZES.start);
const showLogs = ref(true);
const paletteOpen = ref(false);
const findOpen = ref(false);
const findText = ref('');
const findInput = ref(null);
const fullScreen = ref(false);
const frame = ref(null);

const now = ref(Date.now());
let ticker = null;

const signedIn = computed(() => (props.signIn.at ? `${forumDate(props.signIn.at)} at ${zuluTime(props.signIn.at)}` : null));

async function openTab() {
    const text = reason.value.trim();
    if (!text || opening.value) return;
    opening.value = true;
    problem.value = null;
    const n = tabs.value.reduce((max, tab) => Math.max(max, tab.n), 0) + 1;

    try {
        const { ok, status, data } = await postJson('/settings/console/sessions', { reason: text, tab: n });
        if (ok) {
            tabs.value.push({ n, session: data.session, token: data.token, openedAt: data.openedAt, expiresAt: data.expiresAt, status: 'connecting', ended: null, idleMs: null, lastInput: Date.now() });
            activeN.value = n;
            return;
        }
        if (status === 409 && data?.refused === 'sign-in-stale') {
            // The round trip to 7cav.us: a full page visit that comes back here and opens with the same reason.
            router.post('/settings/console/confirm', { reason: text });
            return;
        }
        problem.value = data?.message ?? (status === 422 ? 'Give a reason of at most 200 characters.' : 'The session could not be opened. Try again.');
    } catch {
        problem.value = 'The portal did not answer. Check your connection, then try again.';
    } finally {
        opening.value = false;
    }
}

function submitGate() {
    if (props.signIn.fresh) openTab();
    else router.post('/settings/console/confirm', { reason: reason.value.trim() });
}

function update(tab, state) {
    tab.status = state.status;
    if (state.status === 'closed') {
        tab.ended = state.ended;
        tab.message = state.message ?? null;
        tab.idleMs = null;
    }
    if (state.expiresAt) tab.expiresAt = state.expiresAt;
}

function input(tab) {
    now.value = Date.now();
    tab.lastInput = now.value;
    tab.idleMs = null;
}

function idle(tab, closesInMs) {
    now.value = Date.now();
    tab.idleMs = closesInMs;
    tab.idleFrom = now.value;
}

function stay() {
    const tab = active.value;
    if (!tab) return;
    terminals.value[tab.n]?.stay();
    input(tab);
}

// End session: every tab still open. The bridge is told directly, and the server closes it too in case the socket is gone.
async function endAll() {
    for (const tab of tabs.value.filter((item) => item.status !== 'closed')) await endTab(tab);
}

async function endTab(tab) {
    terminals.value[tab.n]?.end();
    try {
        const { ok, status } = await postJson(`/settings/console/sessions/${tab.session}/end`, {});
        if (ok) return;
        console.error(`Ending console session ${tab.session} answered ${status}`);
    } catch (error) {
        console.error(`Ending console session ${tab.session} failed`, error);
    }
    // The bridge was told directly, and the portal closes a session nothing holds within a minute; say so.
    problem.value = 'The portal did not confirm the end of the session. It closes on its own within a minute.';
}

async function closeTab(tab) {
    if (tab.status !== 'closed') await endTab(tab);
    tabs.value = tabs.value.filter((item) => item.n !== tab.n);
    if (activeN.value === tab.n) activeN.value = tabs.value.at(-1)?.n ?? null;
}

const idleLeft = computed(() => (active.value?.idleMs != null ? active.value.idleMs - (now.value - active.value.idleFrom) : null));
const idleFor = computed(() => (active.value ? now.value - active.value.lastInput : 0));
const closesIn = computed(() => (active.value?.expiresAt ? new Date(active.value.expiresAt).getTime() - now.value : null));

function pick(command) {
    terminals.value[activeN.value]?.insert(command);
}

function zoom(step) {
    fontSize.value = Math.min(FONT_SIZES.max, Math.max(FONT_SIZES.min, fontSize.value + step));
}

async function toggleFind() {
    findOpen.value = !findOpen.value;
    if (findOpen.value) {
        await nextTick();
        findInput.value?.focus();
    } else {
        terminals.value[activeN.value]?.clearFind();
        terminals.value[activeN.value]?.focus();
    }
}

const find = (backwards = false) => terminals.value[activeN.value]?.find(findText.value, backwards);

function toggleFullScreen() {
    if (document.fullscreenElement) document.exitFullscreen();
    else frame.value?.requestFullscreen?.();
}
const onFullScreen = () => (fullScreen.value = document.fullscreenElement === frame.value);

// Ctrl+K (Cmd+K on a Mac) anywhere on the page once a tab exists; the terminal handles it itself when it has the focus.
function onKey(event) {
    if (tabs.value.length && (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        paletteOpen.value = true;
    }
}

onMounted(() => {
    ticker = setInterval(() => (now.value = Date.now()), 1000);
    document.addEventListener('fullscreenchange', onFullScreen);
    window.addEventListener('keydown', onKey);
    // Back from the 7cav.us round trip with the reason typed before it: open straight away.
    if (props.resume) openTab();
});

onBeforeUnmount(() => {
    clearInterval(ticker);
    document.removeEventListener('fullscreenchange', onFullScreen);
    window.removeEventListener('keydown', onKey);
});

const tool = 'grid size-7 place-items-center rounded text-[hsl(75_8%_66%)] hover:bg-[hsl(75_6%_16%)] hover:text-[hsl(75_12%_90%)] disabled:opacity-40';
const darkKbd = 'inline-grid h-5 min-w-5 place-items-center rounded border border-[hsl(75_6%_24%)] px-1 font-mono text-[11px]';
</script>

<template>
    <Head title="Settings · Developer console · 7Cav Leadership Portal" />
    <div data-testid="developer-console-page">
        <PageHeader title="Console">
            <template #meta>
                <template v-if="!active">A shell in portal-app as www-data, the same as <code class="font-mono text-[13px]">docker compose exec portal-app sh</code>.</template>
                <template v-else>Session {{ active.session }}, opened at {{ zuluTime(active.openedAt) }} for: {{ reason }}</template>
            </template>
            <template v-if="anyOpen" #actions><Button variant="danger" data-testid="console-end" @click="endAll">End session</Button></template>
        </PageHeader>

        <Notice v-if="problem" tone="critical" class="mb-4" live="alert" data-testid="console-problem">{{ problem }}</Notice>

        <!-- The gate: a reason, and a 7cav.us sign-in from the last 15 minutes -->
        <div v-if="!tabs.length" class="grid max-w-[1040px] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
            <form class="space-y-5 rounded-md border border-border bg-card p-6" data-testid="console-gate" @submit.prevent="submitGate">
                <h2 class="text-[16px] font-semibold">Open a session</h2>

                <div>
                    <label for="console-reason" class="mb-1 block font-semibold">Reason</label>
                    <p id="console-reason-hint" class="mb-1.5 text-[13px] text-muted-foreground">What are you checking? Admins see it in Console history beside every line you enter.</p>
                    <Textarea id="console-reason" v-model="reason" rows="2" :maxlength="REASON_MAX" aria-describedby="console-reason-hint" placeholder="e.g. LOA sync failed twice tonight" required data-testid="console-reason" />
                </div>

                <div class="flex items-start gap-3 rounded-md border border-border bg-muted/60 px-4 py-3" data-testid="console-sign-in">
                    <PhShieldCheck class="mt-0.5 size-5 shrink-0" :class="signIn.fresh ? 'text-success' : 'text-gold-ink'" aria-hidden="true" />
                    <div v-if="signIn.fresh">
                        <p class="font-semibold">You signed in {{ signedIn }}</p>
                        <p class="text-muted-foreground">Recent enough. The session opens straight away.</p>
                    </div>
                    <div v-else>
                        <p class="font-semibold">Confirm it's you on 7cav.us</p>
                        <p class="text-muted-foreground">
                            <template v-if="signedIn">Your last sign-in was {{ signedIn }}. </template>A console session needs one from the last {{ signIn.freshMinutes }} minutes, so you go to 7cav.us and come straight back here.
                        </p>
                    </div>
                </div>

                <dl class="grid grid-cols-[112px_minmax(0,1fr)] gap-x-3 gap-y-2 border-t border-border pt-4">
                    <dt class="text-muted-foreground">Recorded</dt>
                    <dd>Who, when, from which address, your reason, and every line you enter, in tinker too.</dd>
                    <dt class="text-muted-foreground">Not recorded</dt>
                    <dd>What the commands print.</dd>
                    <dt class="text-muted-foreground">Closes</dt>
                    <dd>After {{ limits.idleMinutes }} minutes without input, or {{ limits.limitHours }} hours after it opened.</dd>
                </dl>

                <div class="flex items-center gap-3">
                    <Button type="submit" variant="primary" size="lg" :disabled="!reason.trim() || opening" data-testid="console-open">{{ signIn.fresh ? 'Open session' : 'Confirm on 7cav.us and open' }}</Button>
                    <Link href="/" class="underline underline-offset-2 hover:decoration-2">Cancel</Link>
                </div>
            </form>

            <section class="rounded-md border border-border bg-card p-5" aria-labelledby="console-recent">
                <h2 id="console-recent" class="mb-3 font-semibold">Your recent sessions</h2>
                <ul v-if="recent.length" class="divide-y divide-border">
                    <li v-for="item in recent" :key="item.id" class="py-2.5 first:pt-0 last:pb-0">
                        <p>{{ item.reason }}</p>
                        <p class="text-[13px] text-muted-foreground">{{ forumDate(item.openedAt) }} {{ zuluTime(item.openedAt) }}, {{ item.lasted ?? 'still open' }}</p>
                    </li>
                </ul>
                <p v-else class="text-[13px] text-muted-foreground">None yet.</p>
                <Link href="/settings/console-history" class="mt-4 inline-block text-[13px] underline underline-offset-2 hover:decoration-2">All sessions in Console history</Link>
            </section>
        </div>

        <!-- A session -->
        <div v-else class="space-y-3">
            <Notice v-if="active?.status !== 'closed' && idleLeft !== null && idleLeft > 0" tone="warning" :title="`Your session closes in ${clock(idleLeft)}`" live="alert" data-testid="console-idle">
                Nothing was entered for {{ limits.idleMinutes - limits.warnMinutes }} minutes. Press any key in the terminal, or stay connected here.
                <template #action><Button data-testid="console-stay" @click="stay">Stay connected</Button></template>
            </Notice>
            <Notice v-if="active?.status === 'closed'" :tone="active.ended === 'error' ? 'critical' : 'info'" :title="endingText(active.ended)" live="status" data-testid="console-closed">
                <template v-if="active.message">{{ active.message }} </template>The shell has ended. Its lines are in Console history; the scrollback below stays until you leave the page.
                <template #action><Button variant="primary" :disabled="opening" @click="openTab">Open a new session</Button></template>
            </Notice>

            <div class="flex h-[calc(100vh-240px)] min-h-[520px] gap-4">
                <!-- Terminal -->
                <div ref="frame" class="relative flex min-w-0 flex-1 flex-col overflow-hidden rounded-md border border-[hsl(75_6%_18%)] bg-[hsl(75_10%_7%)]">
                    <div class="flex h-10 shrink-0 items-stretch border-b border-[hsl(75_6%_16%)] bg-[hsl(75_8%_10%)] pr-2">
                        <div class="flex items-stretch overflow-x-auto" role="tablist" aria-label="Shells">
                            <div
                                v-for="tab in tabs"
                                :key="tab.n"
                                class="flex items-center gap-2 border-r border-[hsl(75_6%_16%)] pr-1.5 pl-3 font-mono text-[12px]"
                                :class="tab.n === activeN ? 'bg-[hsl(75_10%_7%)] text-[hsl(75_12%_90%)] shadow-[inset_0_2px_0_hsl(43_90%_58%)]' : 'text-[hsl(75_8%_60%)] hover:text-[hsl(75_12%_86%)]'"
                            >
                                <button type="button" role="tab" :aria-selected="tab.n === activeN" class="h-full whitespace-nowrap" :data-testid="`console-tab-${tab.n}`" @click="activeN = tab.n">
                                    {{ tab.n }}&nbsp;&nbsp;sh<span v-if="tab.status === 'closed'" class="text-[hsl(75_8%_50%)]"> (closed)</span>
                                </button>
                                <button type="button" :class="[tool, 'size-5']" :aria-label="`Close tab ${tab.n}`" @click="closeTab(tab)"><PhX class="size-3" aria-hidden="true" /></button>
                            </div>
                            <button type="button" :class="[tool, 'mx-1.5 self-center']" aria-label="Open another tab" :disabled="opening" data-testid="console-new-tab" @click="openTab"><PhPlus class="size-3.5" aria-hidden="true" /></button>
                        </div>
                        <div class="ml-auto flex shrink-0 items-center gap-1">
                            <button type="button" class="flex h-7 items-center gap-2 rounded px-2 text-[12px] text-[hsl(75_8%_70%)] hover:bg-[hsl(75_6%_16%)] hover:text-[hsl(75_12%_90%)]" :aria-expanded="paletteOpen" data-testid="console-commands" @click="paletteOpen = true">
                                Commands
                                <span class="flex gap-0.5"><kbd :class="darkKbd">Ctrl</kbd><kbd :class="darkKbd">K</kbd></span>
                            </button>
                            <span class="mx-1 h-4 w-px bg-[hsl(75_6%_20%)]" aria-hidden="true" />
                            <button type="button" :class="[tool, findOpen && 'text-[hsl(43_90%_60%)]']" aria-label="Find in the scrollback" :aria-pressed="findOpen" @click="toggleFind"><PhMagnifyingGlass class="size-4" aria-hidden="true" /></button>
                            <button type="button" :class="tool" aria-label="Smaller text" :disabled="fontSize <= FONT_SIZES.min" @click="zoom(-1)"><PhMinus class="size-4" aria-hidden="true" /></button>
                            <button type="button" :class="tool" aria-label="Larger text" :disabled="fontSize >= FONT_SIZES.max" @click="zoom(1)"><PhPlus class="size-4" aria-hidden="true" /></button>
                            <button type="button" :class="[tool, showLogs && 'text-[hsl(43_90%_60%)]']" aria-label="Logs panel" :aria-pressed="showLogs" @click="showLogs = !showLogs"><PhSidebar class="size-4 -scale-x-100" aria-hidden="true" /></button>
                            <button type="button" :class="tool" :aria-label="fullScreen ? 'Leave full screen' : 'Full screen'" @click="toggleFullScreen">
                                <component :is="fullScreen ? PhArrowsIn : PhArrowsOut" class="size-4" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <form v-if="findOpen" class="flex h-9 shrink-0 items-center gap-1 border-b border-[hsl(75_6%_16%)] bg-[hsl(75_8%_10%)] px-2" role="search" @submit.prevent="find()">
                        <label for="console-find" class="sr-only">Find in the scrollback</label>
                        <input
                            id="console-find"
                            ref="findInput"
                            v-model="findText"
                            class="h-7 w-64 rounded border border-[hsl(75_6%_24%)] bg-[hsl(75_10%_7%)] px-2 font-mono text-[12px] text-[hsl(75_12%_90%)] outline-none focus:border-[hsl(43_90%_58%)]"
                            placeholder="Find"
                            data-testid="console-find"
                            @keydown.esc.prevent="toggleFind"
                            @keydown.enter.shift.prevent="find(true)"
                        />
                        <button type="button" :class="tool" aria-label="Previous match" @click="find(true)"><PhCaretUp class="size-4" aria-hidden="true" /></button>
                        <button type="submit" :class="tool" aria-label="Next match"><PhCaretDown class="size-4" aria-hidden="true" /></button>
                        <button type="button" :class="tool" aria-label="Close find" @click="toggleFind"><PhX class="size-4" aria-hidden="true" /></button>
                    </form>

                    <div class="relative min-h-0 flex-1">
                        <div v-for="tab in tabs" v-show="tab.n === activeN" :key="tab.n" class="absolute inset-0">
                            <ConsoleTerminal
                                :ref="(el) => (el ? (terminals[tab.n] = el) : delete terminals[tab.n])"
                                :session="tab.session"
                                :token="tab.token"
                                :font-size="fontSize"
                                :active="tab.n === activeN"
                                @state="update(tab, $event)"
                                @idle="idle(tab, $event)"
                                @input="input(tab)"
                                @palette="paletteOpen = true"
                                @clipboard="problem = $event"
                            />
                        </div>
                    </div>

                    <div class="flex h-7 shrink-0 items-center gap-4 border-t border-[hsl(75_6%_16%)] bg-[hsl(75_8%_10%)] px-3 font-mono text-[11px] text-[hsl(75_8%_62%)]" data-testid="console-status">
                        <span><span class="text-[hsl(43_90%_60%)]">www-data@portal-app</span> /var/www/html</span>
                        <template v-if="active?.status === 'closed'"><span class="text-[hsl(36_90%_62%)]">Closed</span></template>
                        <template v-else-if="active?.status === 'connecting'"><span>Connecting…</span></template>
                        <template v-else-if="active">
                            <span :class="idleLeft !== null ? 'text-[hsl(36_90%_62%)]' : ''">Idle {{ clock(idleFor) }}</span>
                            <span v-if="closesIn !== null" :class="idleLeft !== null ? 'text-[hsl(36_90%_62%)]' : ''">Closes in {{ idleLeft !== null ? clock(idleLeft) : hoursMinutes(closesIn) }}</span>
                        </template>
                        <span class="ml-auto font-sans">Every line you enter is recorded</span>
                    </div>
                </div>

                <LogsPanel v-if="showLogs" />
            </div>
        </div>

        <CommandPalette v-model:open="paletteOpen" @pick="pick" />
    </div>
</template>
