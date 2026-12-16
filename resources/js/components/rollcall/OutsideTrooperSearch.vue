<script setup>
import { PhCircleNotch, PhX } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { rankStatus } from '@/lib/roster';
import { MAX_CHARS, MIN_CHARS } from '@/composables/useTrooperSearch';
import { useRemoteSearch } from '@/composables/useRemoteSearch';

// The unmatched list's search for a trooper from outside the section (0.9.0): anyone in the regiment, found by name
// through the Guests list's own search (the server says who may ask, and answers name, rank and own unit only). A
// trooper who is no longer serving is shown but cannot be picked, since a link needs a serving trooper.
const props = defineProps({
    sectionId: { type: Number, required: true },
    // The player being linked, to name the search for screen readers.
    playerName: { type: String, required: true },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['pick', 'close']);

const { query, status, results, more } = useRemoteSearch((q) => `/rollcall/${props.sectionId}/guests/search?q=${q}`);
</script>

<template>
    <div class="rounded-md border border-border p-2.5" data-testid="outside-search">
        <div class="flex items-center gap-2">
            <Input
                v-model="query"
                autofocus
                autocomplete="off"
                spellcheck="false"
                :maxlength="MAX_CHARS"
                :disabled="disabled"
                placeholder="Find anyone in the regiment by name"
                :aria-label="`Trooper from outside this section for ${playerName}`"
                data-testid="outside-search-input"
            />
            <Button variant="ghost" size="icon-sm" aria-label="Back to this section's troopers" data-testid="outside-search-close" @click="emit('close')"><PhX /></Button>
        </div>
        <p v-if="status === 'idle'" class="mt-2 text-caption text-muted-foreground">Type at least {{ MIN_CHARS }} letters of a name.</p>
        <p v-else-if="status === 'loading'" class="mt-2 inline-flex items-center gap-1.5 text-caption text-muted-foreground" aria-busy="true">
            <PhCircleNotch class="size-3.5 animate-spin" aria-hidden="true" />Searching
        </p>
        <p v-else-if="status === 'error'" role="alert" class="mt-2 text-caption text-destructive" data-testid="outside-search-error">
            The search did not load. Check your connection, then type again.
        </p>
        <p v-else-if="status === 'tooLong'" class="mt-2 text-caption text-muted-foreground">That is longer than any name. Search with at most {{ MAX_CHARS }} characters.</p>
        <p v-else-if="status === 'throttled'" role="alert" class="mt-2 text-caption text-muted-foreground">Too many searches in a short time. Wait a moment, then keep typing.</p>
        <p v-else-if="!results.length" class="mt-2 text-caption text-muted-foreground" data-testid="outside-search-empty">
            No trooper outside this section matches "{{ query.trim() }}".
        </p>
        <ul v-else class="mt-2 max-h-56 divide-y divide-border overflow-y-auto rounded-md border border-border" data-testid="outside-results">
            <li v-for="trooper in results" :key="trooper.id">
                <button
                    type="button"
                    class="flex w-full items-center gap-2.5 px-2.5 py-2 text-left hover:bg-accent/70 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="disabled || trooper.serving === false"
                    :data-testid="`outside-result-${trooper.id}`"
                    @click="emit('pick', trooper)"
                >
                    <StatusLabel v-bind="rankStatus(trooper.rank)" class="w-12 justify-center tabular-nums">{{ trooper.rank || '?' }}</StatusLabel>
                    <span class="min-w-0 truncate font-medium">{{ trooper.name }}</span>
                    <span class="ml-auto shrink-0 font-mono text-caption text-muted-foreground">
                        {{ trooper.section ?? 'No section' }}<template v-if="trooper.serving === false"> · not serving</template>
                    </span>
                </button>
            </li>
        </ul>
        <p v-if="status === 'ready' && more" class="mt-1.5 text-caption text-muted-foreground">Showing the first {{ results.length }}. Type more of the name to narrow it down.</p>
    </div>
</template>
