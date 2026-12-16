<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { PhEnvelopeSimple, PhMagnifyingGlass, PhX } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { weekLabel } from '@/lib/forumDate';
import { makeupPmUrl, practiceWhen } from '@/lib/makeupPm';
import { fullName } from '@/lib/rollcall';

// The make-up finder (0.9.0), by a trooper who owes a make-up: the other sections' practices this Cav week that play
// the section's game, so the leader can point them to one. Attending another section's practice is a make-up for their
// own practice that week. The list comes from the server once per page (`makeupPractices`, the same for every trooper);
// the ones still to come are listed first, the ended ones after, dimmed. Picking one names it in the makeup PM's title.
const props = defineProps({
    trooper: { type: Object, required: true },
    // The weeks the make-up is owed for (`Y-m-d`), for the PM's title.
    weeks: { type: Array, default: () => [] },
    // `MakeupPractices::forSection()`: `{ state, game, week, servers, items: [{ sectionId, designation, start, ended, moved }] }`.
    practices: { type: Object, required: true },
    // The running Cav week (`Y-m-d`): a list of next week says so.
    currentWeek: { type: String, required: true },
});

const open = ref(false);
const picked = ref(null);
const page = usePage();

const name = computed(() => fullName(props.trooper));
const items = computed(() => props.practices.items ?? []);
const nextWeek = computed(() => props.practices.week !== props.currentWeek);
const heading = computed(() => `Other ${props.practices.game} practices, ${nextWeek.value ? 'next week' : 'this week'}`);
const empty = computed(() => {
    if (props.practices.state === 'no_game') return 'This section plays no game, so no other section shares its practice.';
    if (!items.value.length) return `No other ${props.practices.game} section has a practice set this week or next.`;

    return null;
});
const choice = computed(() => items.value.find((item) => item.sectionId === picked.value) ?? null);
const pmHref = computed(() => makeupPmUrl(page.props.forum?.baseUrl, props.trooper.name, props.weeks, choice.value));
const servers = computed(() => props.practices.servers ?? []);
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button variant="ghost" size="xs" class="shrink-0 text-muted-foreground" :aria-label="`Find a make-up for ${name}`" data-testid="makeup-finder">
                <PhMagnifyingGlass aria-hidden="true" />Find a make-up
            </Button>
        </PopoverTrigger>
        <PopoverContent align="end" :side-offset="6" class="w-[360px] max-w-[calc(100vw-2rem)] bg-card p-4 text-body" data-testid="makeup-finder-popover">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="font-semibold">{{ practices.state === 'no_game' ? 'No practices to point to' : heading }}</p>
                    <p v-if="!empty" class="text-caption text-muted-foreground" data-testid="makeup-finder-week">
                        {{ weekLabel(practices.week) }}. Attending one counts as {{ name }}'s make-up.
                    </p>
                </div>
                <button type="button" class="grid size-6 shrink-0 place-items-center rounded hover:bg-muted" aria-label="Close" @click="open = false">
                    <PhX class="size-3.5" aria-hidden="true" />
                </button>
            </div>

            <p v-if="empty" class="mt-2 text-caption text-muted-foreground" data-testid="makeup-finder-empty">{{ empty }}</p>
            <fieldset v-else class="mt-3" data-testid="makeup-finder-list">
                <legend class="sr-only">Practices to point {{ name }} to</legend>
                <label
                    v-for="item in items"
                    :key="item.sectionId"
                    class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted has-[:checked]:bg-muted"
                    :class="item.ended && 'text-muted-foreground'"
                    :data-section="item.sectionId"
                    :data-ended="item.ended || undefined"
                >
                    <input v-model="picked" type="radio" :name="`makeup-practice-${trooper.id}`" class="size-4" :value="item.sectionId" />
                    <span class="min-w-0 flex-1 truncate font-medium">{{ item.designation }}</span>
                    <Badge v-if="item.ended" variant="neutral">Ended</Badge>
                    <Badge v-else-if="item.moved" variant="info" title="Moved off its usual slot this week">Moved</Badge>
                    <span class="text-caption tabular-nums" data-testid="makeup-finder-when">{{ practiceWhen(item.start) }}</span>
                </label>
            </fieldset>

            <p v-if="!empty && servers.length" class="mt-2 text-caption text-muted-foreground" data-testid="makeup-finder-servers">
                {{ servers.length === 1 ? 'Server' : 'Servers' }}: {{ servers.join(', ') }}
            </p>

            <div v-if="pmHref" class="mt-3 flex items-center justify-between gap-2 border-t border-border pt-3">
                <span class="text-caption text-muted-foreground">{{ choice ? `The PM names ${choice.designation}` : empty ? '' : 'Pick one to name it in the PM' }}</span>
                <Button as-child size="sm" variant="secondary">
                    <a :href="pmHref" target="_blank" rel="noopener noreferrer" data-testid="makeup-finder-pm">
                        <PhEnvelopeSimple aria-hidden="true" />Send makeup PM
                    </a>
                </Button>
            </div>
        </PopoverContent>
    </Popover>
</template>
