<script setup>
import { ref, watch } from 'vue';
import RankInsignia from '@/components/RankInsignia.vue';
import { router } from '@inertiajs/vue3';
import { ListboxFilter } from 'reka-ui';
import { selectTopOnTab } from '@/lib/listboxTab';
import { PhMagnifyingGlass, PhSignOut, PhWarningCircle } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Command, CommandGroup, CommandItem, CommandList } from '@/components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { rankStatus } from '@/lib/roster';
import { MAX_CHARS, MIN_CHARS, useTrooperSearch } from '@/composables/useTrooperSearch';
import { useRemoteSearch } from '@/composables/useRemoteSearch';

// The shell's trooper search: type part of a username (a leading rank and a space for the dot are fine, and a number
// finds that milpac id), pick a trooper, land on their milpac. The server answers with only
// the troopers in the viewer's scope (the milpac's own rule), so nothing here decides who may be seen. The list is
// the server's, not filtered again here, which is why the input is a bare ListboxFilter and not CommandInput (that
// one would also filter the rows by their text).
const { searchOpen } = useTrooperSearch();

// Whether the server limited the answer to the viewer's units (anyone but an acting Admin), so an empty list can say so.
const scoped = ref(true);

const { query, status, results, more, retry } = useRemoteSearch((q) => `/troopers/search?q=${q}`, {
    map: (body) => {
        scoped.value = body.scoped !== false;
        return body.troopers;
    },
});

// Each opening starts blank: an old search would show troopers from a scope the viewer may since have left.
watch(searchOpen, (open) => {
    if (!open) query.value = '';
});

function choose(trooper) {
    searchOpen.value = false;
    router.visit(`/troopers/${trooper.id}`);
}
</script>

<template>
    <Dialog v-model:open="searchOpen">
        <DialogContent
            data-testid="trooper-search"
            :show-close-button="false"
            class="top-[12vh] translate-y-0 gap-0 overflow-hidden rounded-lg bg-popover p-0 shadow-floating sm:max-w-[560px]"
        >
            <DialogTitle class="sr-only">Find a trooper</DialogTitle>
            <DialogDescription class="sr-only">Search the troopers in your units by username, then open their page.</DialogDescription>

            <Command class="rounded-none bg-transparent">
                <div class="flex h-12 items-center gap-2 border-b px-3">
                    <PhMagnifyingGlass class="size-4 shrink-0 opacity-50" aria-hidden="true" />
                    <ListboxFilter
                        v-model="query"
                        auto-focus
                        :maxlength="MAX_CHARS"
                        placeholder="Find a trooper by username, such as SGT Vasquez.R"
                        aria-label="Search troopers by username"
                        autocomplete="off"
                        spellcheck="false"
                        data-testid="trooper-search-input"
                        @keydown="selectTopOnTab"
                        class="flex h-10 w-full rounded-md bg-transparent py-3 text-[14px] outline-hidden placeholder:text-muted-foreground"
                    />
                </div>

                <p v-if="status === 'idle'" class="px-4 py-8 text-center text-[13px] text-muted-foreground" data-testid="trooper-search-hint">
                    Type at least {{ MIN_CHARS }} letters of a username.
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

                <div v-else-if="!results.length" class="px-6 py-8 text-center text-[13px] text-muted-foreground" data-testid="trooper-search-empty">
                    <p>No trooper in your scope matches "{{ query.trim() }}".</p>
                    <p v-if="scoped" class="mx-auto mt-1 max-w-[46ch] text-[12px]" data-testid="trooper-search-scope-note">
                        Only troopers in your units are shown.
                    </p>
                </div>

                <CommandList v-else class="max-h-[min(420px,60vh)] p-1" data-testid="trooper-search-results">
                    <CommandGroup heading="Troopers">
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
                </CommandList>

                <p v-if="status === 'ready' && more" class="border-t px-4 py-2 text-[12px] text-muted-foreground" data-testid="trooper-search-more">
                    Showing the first {{ results.length }}. Type more of the name to narrow it down.
                </p>
            </Command>
        </DialogContent>
    </Dialog>
</template>
