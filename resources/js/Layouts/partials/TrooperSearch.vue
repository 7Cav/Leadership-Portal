<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import RankInsignia from '@/components/RankInsignia.vue';
import { router, usePage } from '@inertiajs/vue3';
import { ListboxFilter } from 'reka-ui';
import { selectTopOnTab } from '@/lib/listboxTab';
import { PhGameController, PhMagnifyingGlass, PhSignOut, PhTreeStructure, PhWarningCircle } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Command, CommandGroup, CommandItem, CommandList } from '@/components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { rankStatus } from '@/lib/roster';
import { DEBOUNCE_MS, MAX_CHARS, MIN_CHARS, useTrooperSearch } from '@/composables/useTrooperSearch';
import { reloadPage, sessionEnded } from '@/lib/postJson';
import { useIdentity } from '@/composables/useIdentity';
import { useViewAs } from '@/composables/useViewAs';
import { visibleGroups } from '../navigation';

// The shell's search (Ctrl K or /): type part of a username (a leading rank and a space for the dot are fine, and a number
// finds that milpac id), pick a trooper, land on their milpac. The same box finds the menu's pages by name (here, from the
// sidebar's own list for this viewer), the units in scope by callsign or name, and troopers by a linked in-game name. The server answers with only
// the troopers in the viewer's scope (the milpac's own rule), so nothing here decides who may be seen. The list is
// the server's, not filtered again here, which is why the input is a bare ListboxFilter and not CommandInput (that
// one would also filter the rows by their text).
const { searchOpen } = useTrooperSearch();

const query = ref('');
const status = ref('idle'); // idle | loading | ready | error | throttled | tooLong
const results = ref([]);
const more = ref(false);
const units = ref([]);
const identities = ref([]);
// Whether the server limited the answer to the viewer's units (anyone but an acting Admin), so an empty list can say so.
const scoped = ref(true);

let timer = null;
let controller = null;
let latest = 0;

// Characters as the server counts them (`mb_strlen`, one per code point), not as `String.length` does (UTF-16 units,
// two for an emoji), so the dialog sends exactly the searches the server accepts.
const charCount = (text) => [...text].length;

function clearResults(next) {
    results.value = [];
    units.value = [];
    identities.value = [];
    more.value = false;
    status.value = next;
}

function cancel() {
    clearTimeout(timer);
    controller?.abort();
    controller = null;
}

async function run(q) {
    const id = ++latest;
    controller = new AbortController();
    try {
        const response = await fetch(`/troopers/search?q=${encodeURIComponent(q)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: controller.signal,
        });
        if (id !== latest) return;
        // A session that ended while the page sat open: reload into sign-in, as the other JSON fetches do.
        if (sessionEnded(response.status)) {
            reloadPage();
            return;
        }
        if (response.status === 429) {
            status.value = 'throttled';
            return;
        }
        // The server's length check (2 to 64 characters) is not a broken connection. The dialog only sends a search it
        // counts in range, so a refusal means the server counted more, as for a space PHP's trim keeps: say too long.
        if (response.status === 422) {
            clearResults(charCount(q) < MIN_CHARS ? 'idle' : 'tooLong');
            return;
        }
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const body = await response.json();
        if (id !== latest) return;
        results.value = body.troopers;
        units.value = body.units ?? [];
        identities.value = body.identities ?? [];
        more.value = body.more;
        scoped.value = body.scoped !== false;
        status.value = 'ready';
    } catch (error) {
        if (error?.name === 'AbortError' || id !== latest) return;
        status.value = 'error';
    }
}

// Waits for a pause in typing, and drops an answer that a newer search has overtaken.
watch(query, (value) => {
    cancel();
    const q = value.trim();
    const length = charCount(q);
    if (length < MIN_CHARS || length > MAX_CHARS) {
        latest++;
        clearResults(length > MAX_CHARS ? 'tooLong' : 'idle');
        return;
    }
    status.value = 'loading';
    timer = setTimeout(() => run(q), DEBOUNCE_MS);
});

// Try again shows the search under way, and drops a request still out (or a search waiting on the debounce) first, so
// only this one's answer can land.
function retry() {
    cancel();
    status.value = 'loading';
    run(query.value.trim());
}

// Each opening starts blank: an old search would show troopers from a scope the viewer may since have left.
watch(searchOpen, (open) => {
    if (open) return;
    cancel();
    query.value = '';
});

onBeforeUnmount(cancel);

// The menu's pages this viewer has in the sidebar, by label or full title. Found here, not on the server: the sidebar
// already knows which ones the viewer sees.
const PAGE_LIMIT = 5;
const page = usePage();
const { isAdmin } = useIdentity();
const { active: viewingAs } = useViewAs();
const pages = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (charCount(q) < MIN_CHARS) return [];

    return visibleGroups(isAdmin.value, page.props?.features ?? {}, page.props ?? {}, viewingAs.value)
        .flatMap((group) => group.items.filter((item) => item.href).map((item) => ({ ...item, group: group.label })))
        .filter((item) => [item.label, item.title].some((text) => text?.toLowerCase().includes(q)))
        .slice(0, PAGE_LIMIT);
});
const found = computed(() => results.value.length + units.value.length + identities.value.length + pages.value.length > 0);

function go(href) {
    searchOpen.value = false;
    router.visit(href);
}

function choose(trooper) {
    go(`/troopers/${trooper.id}`);
}
</script>

<template>
    <Dialog v-model:open="searchOpen">
        <DialogContent
            data-testid="trooper-search"
            :show-close-button="false"
            class="top-[12vh] translate-y-0 gap-0 overflow-hidden rounded-lg bg-popover p-0 shadow-floating sm:max-w-[560px]"
        >
            <DialogTitle class="sr-only">Search</DialogTitle>
            <DialogDescription class="sr-only">Search the troopers in your units by username or game name, your units, and the pages in the menu.</DialogDescription>

            <Command class="rounded-none bg-transparent">
                <div class="flex h-12 items-center gap-2 border-b px-3">
                    <PhMagnifyingGlass class="size-4 shrink-0 opacity-50" aria-hidden="true" />
                    <ListboxFilter
                        v-model="query"
                        auto-focus
                        :maxlength="MAX_CHARS"
                        placeholder="Find a trooper, unit or page, such as SGT Vasquez.R or 1/A/1-7"
                        aria-label="Search troopers, units and pages"
                        autocomplete="off"
                        spellcheck="false"
                        data-testid="trooper-search-input"
                        @keydown="selectTopOnTab"
                        class="flex h-10 w-full rounded-md bg-transparent py-3 text-[14px] outline-hidden placeholder:text-muted-foreground"
                    />
                </div>

                <p v-if="status === 'idle'" class="px-4 py-8 text-center text-[13px] text-muted-foreground" data-testid="trooper-search-hint">
                    Type at least {{ MIN_CHARS }} letters of a username, unit or page.
                </p>

                <div v-else-if="status === 'loading'" class="space-y-1 p-2" aria-busy="true" data-testid="trooper-search-loading">
                    <span class="sr-only">Searching</span>
                    <div v-for="row in 4" :key="row" class="flex items-center gap-3 px-2 py-2">
                        <Skeleton class="h-[1.375rem] w-12" />
                        <Skeleton class="h-3.5 w-28" />
                        <Skeleton class="ml-auto h-3.5 w-20" />
                    </div>
                </div>

                <div v-else-if="status === 'error'" role="alert" class="flex flex-col items-center gap-3 px-6 py-8 text-center" data-testid="trooper-search-error">
                    <PhWarningCircle class="size-6 text-destructive" aria-hidden="true" />
                    <p class="max-w-[42ch] text-[13px] text-muted-foreground">The search did not load. Check your connection, then try again.</p>
                    <Button variant="secondary" size="sm" @click="retry">Try again</Button>
                </div>

                <p v-else-if="status === 'tooLong'" class="px-6 py-8 text-center text-[13px] text-muted-foreground" data-testid="trooper-search-too-long">
                    That is longer than any name. Search with at most {{ MAX_CHARS }} characters.
                </p>

                <p v-else-if="status === 'throttled'" role="alert" class="px-6 py-8 text-center text-[13px] text-muted-foreground" data-testid="trooper-search-throttled">
                    Too many searches in a short time. Wait a moment, then keep typing.
                </p>

                <div v-else-if="!found" class="px-6 py-8 text-center text-[13px] text-muted-foreground" data-testid="trooper-search-empty">
                    <p>Nothing in your scope matches "{{ query.trim() }}".</p>
                    <p v-if="scoped" class="mx-auto mt-1 max-w-[46ch] text-[12px]" data-testid="trooper-search-scope-note">
                        Only troopers in your units are shown.
                    </p>
                </div>

                <CommandList v-else class="max-h-[min(420px,60vh)] p-1" data-testid="trooper-search-results">
                    <CommandGroup v-if="pages.length" heading="Pages">
                        <CommandItem
                            v-for="item in pages"
                            :key="item.href"
                            :value="`page:${item.href}`"
                            :data-testid="`search-page-${item.href}`"
                            class="gap-2.5 py-2 text-[13.5px]"
                            @select="go(item.href)"
                        >
                            <component :is="item.icon" class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span class="min-w-0 truncate font-medium">{{ item.title ?? item.label }}</span>
                            <span v-if="item.group" class="ml-auto shrink-0 text-[12px] text-muted-foreground">{{ item.group }}</span>
                        </CommandItem>
                    </CommandGroup>
                    <CommandGroup v-if="units.length" heading="Units">
                        <CommandItem
                            v-for="unit in units"
                            :key="unit.id"
                            :value="`unit:${unit.id}`"
                            :data-testid="`search-unit-${unit.id}`"
                            class="gap-2.5 py-2 text-[13.5px]"
                            @select="go(`/roster/${unit.id}`)"
                        >
                            <PhTreeStructure class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span class="shrink-0 font-mono text-[12.5px] font-medium">{{ unit.designation }}</span>
                            <span v-if="unit.name !== unit.designation" class="min-w-0 truncate text-muted-foreground">{{ unit.name }}</span>
                            <span class="ml-auto flex shrink-0 items-center gap-1">
                                <Button
                                    v-if="unit.rollcall"
                                    variant="ghost"
                                    size="sm"
                                    class="h-6 px-2 text-[12px]"
                                    tabindex="-1"
                                    :data-testid="`search-unit-rollcall-${unit.id}`"
                                    @click.stop="go(`/rollcall/${unit.id}`)"
                                    @pointerdown.stop
                                    >Roll call</Button
                                >
                                <Button
                                    v-if="unit.report"
                                    variant="ghost"
                                    size="sm"
                                    class="h-6 px-2 text-[12px]"
                                    tabindex="-1"
                                    :data-testid="`search-unit-reports-${unit.id}`"
                                    @click.stop="go(`/reports/${unit.id}`)"
                                    @pointerdown.stop
                                    >Reports</Button
                                >
                                <span class="px-1 text-[12px] text-muted-foreground">Roster</span>
                            </span>
                        </CommandItem>
                    </CommandGroup>
                    <CommandGroup v-if="results.length" heading="Troopers">
                        <CommandItem
                            v-for="trooper in results"
                            :key="trooper.id"
                            :value="trooper.id"
                            :data-testid="`trooper-search-result-${trooper.id}`"
                            class="gap-2.5 py-2 text-[13.5px]"
                            @select="choose(trooper)"
                        >
                            <RankInsignia :rank="trooper.rank" />
                            <StatusLabel v-bind="rankStatus(trooper.rank, trooper.rankFull)" class="w-12 justify-center tabular-nums">{{ trooper.rank || '?' }}</StatusLabel>
                            <span class="min-w-0 truncate font-medium" :class="trooper.departed && 'text-muted-foreground'">{{ trooper.name }}</span>
                            <Badge v-if="trooper.departed" variant="neutral" class="shrink-0 text-[11px]"><PhSignOut />Departed</Badge>
                            <span class="ml-auto shrink-0 font-mono text-[12px] text-muted-foreground">{{ trooper.section?.designation ?? 'Not placed' }}</span>
                        </CommandItem>
                    </CommandGroup>
                    <CommandGroup v-if="identities.length" heading="By game name">
                        <CommandItem
                            v-for="trooper in identities"
                            :key="`identity-${trooper.id}`"
                            :value="`identity:${trooper.id}`"
                            :data-testid="`search-identity-${trooper.id}`"
                            class="gap-2.5 py-2 text-[13.5px]"
                            @select="choose(trooper)"
                        >
                            <RankInsignia :rank="trooper.rank" />
                            <StatusLabel v-bind="rankStatus(trooper.rank, trooper.rankFull)" class="w-12 justify-center tabular-nums">{{ trooper.rank || '?' }}</StatusLabel>
                            <span class="min-w-0 truncate font-medium" :class="trooper.departed && 'text-muted-foreground'">{{ trooper.name }}</span>
                            <span class="flex min-w-0 items-center gap-1 truncate text-[12px] text-muted-foreground"><PhGameController class="size-3.5 shrink-0" aria-hidden="true" />{{ trooper.identity }}</span>
                            <span class="ml-auto shrink-0 font-mono text-[12px] text-muted-foreground">{{ trooper.section?.designation ?? 'Not placed' }}</span>
                        </CommandItem>
                    </CommandGroup>
                </CommandList>

                <p v-if="status === 'ready' && more" class="border-t px-4 py-2 text-[12px] text-muted-foreground" data-testid="trooper-search-more">
                    Showing the first {{ results.length }}. Type more of the name to narrow it down.
                </p>
            </Command>
        </DialogContent>
    </Dialog>
</template>
