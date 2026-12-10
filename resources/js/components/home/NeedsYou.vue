<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PhCaretRight, PhCheckCircle } from '@phosphor-icons/vue';
import { attentionLine } from '@/lib/home';
import NeedsAttention from '@/components/home/NeedsAttention.vue';

// "Needs you" on Home (Story 10.15, the picked Epic 5 briefing): the first few things that need the leader as a numbered
// list, worst kind first in the server's order (clock change, holding, at risk, LOA review, make-up owed), each a link
// to the screen that resolves it, and nothing else on the row, as the story draws it. "N more" opens the whole list
// grouped by kind (NeedsAttention), with "see all" per kind and the side links the numbered rows leave out (the makeup
// PM, the LOA post on the forum; both also on the trooper's page). The server decides what belongs; this only draws it.
const props = defineProps({
    // `{ items, totals }` from HomeController.
    attention: { type: Object, required: true },
});

const TOP = 4;

const all = ref(false);

const top = computed(() => props.attention.items.slice(0, TOP).map((item) => ({ item, line: attentionLine(item) })));
const total = computed(() => Object.values(props.attention.totals ?? {}).reduce((sum, count) => sum + (count ?? 0), 0));
const more = computed(() => Math.max(total.value, props.attention.items.length) - top.value.length);
</script>

<template>
    <section aria-labelledby="needs-you-title" data-testid="needs-you">
        <h2 id="needs-you-title" class="mb-3 text-[16px] font-semibold">Needs you</h2>

        <p v-if="!attention.items.length" class="flex items-center gap-3 text-muted-foreground" data-testid="all-clear">
            <PhCheckCircle class="size-5 shrink-0 text-success" weight="fill" aria-hidden="true" />
            All clear. Nothing needs you this week: nothing is holding the chain, nobody is at risk or owes a make-up, and no LOA post needs review.
        </p>

        <template v-else-if="!all">
            <ol class="divide-y divide-border overflow-hidden rounded-md border border-border bg-card">
                <li v-for="({ item, line }, index) in top" :key="item.id">
                    <Link
                        :href="item.href"
                        class="flex items-center gap-4 px-5 py-3 transition-colors hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ring"
                        :data-item="item.kind"
                    >
                        <span class="grid size-6 shrink-0 place-items-center rounded-full border border-border text-[12px] font-semibold tabular-nums" aria-hidden="true">{{ index + 1 }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">{{ line.label }}</span>
                            <span class="block text-[12px] text-muted-foreground">{{ line.detail }}</span>
                        </span>
                        <span class="hidden text-[13px] whitespace-nowrap text-muted-foreground sm:inline">{{ line.action }}</span>
                        <PhCaretRight class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    </Link>
                </li>
            </ol>
            <button v-if="more > 0" type="button" class="mt-2 text-[13px] underline underline-offset-2 hover:decoration-2" aria-expanded="false" data-testid="needs-you-more" @click="all = true">
                {{ more }} more
            </button>
        </template>

        <template v-else>
            <NeedsAttention :attention="attention" />
            <button type="button" class="mt-2 text-[13px] underline underline-offset-2 hover:decoration-2" aria-expanded="true" data-testid="needs-you-fewer" @click="all = false">
                Show the top {{ TOP }}
            </button>
        </template>
    </section>
</template>
