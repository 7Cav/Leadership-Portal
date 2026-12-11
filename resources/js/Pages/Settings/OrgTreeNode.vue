<script setup>
import { shownCallsign } from '@/lib/callsign';
import { computed } from 'vue';
import { PhArrowBendDownRight, PhCaretDown, PhCaretRight } from '@phosphor-icons/vue';
import Guidon from '@/components/Guidon.vue';

defineOptions({ name: 'OrgTreeNode' });

// One row of the Org structure explorer (Story 10.20, the picked workspace tree): the caret, the unit's guidon and name,
// a dot when its lead is vacant, the game chip on the unit that set a game, Inactive on a deactivated one, and its
// callsign on the right. The row has no tools of its own: choosing it opens the unit on the right, where it is edited.
const props = defineProps({
    node: { type: Object, required: true },
    selectedId: { type: Number, default: null },
    // The unit just picked from the search box: its row glows briefly so the eye lands on it.
    highlightId: { type: Number, default: null },
    collapsed: { type: Object, required: true }, // reactive Set of collapsed unit ids
    depth: { type: Number, default: 0 },
});

const emit = defineEmits(['select', 'toggle', 'reference']);

// The game chip: only on a row below the regiment that has a game of its own and no unit above with one, as the game's
// short code. Units under it show no game; the unit's Game line says which one applies.
const gameChip = computed(() => {
    const { node } = props;
    if (!node.game || !node.sets_game || node.type === 'regiment') return null;
    const name = `${node.game.name}${node.game.retired ? ' (retired)' : ''}`;
    return { text: node.game.abbreviation ?? node.game.name, title: node.game.from ? `${name}, from ${node.game.from}` : name };
});

// A billet commands this unit and nobody serving holds it. Not said of an empty unit, shown muted only when asked for.
const vacancy = computed(() => (props.node.lead_vacant && !props.node.empty ? (props.node.vacancy_label ?? props.node.lead_vacant_label ?? 'Lead: vacant') : null));
const indent = computed(() => ({ paddingLeft: `${8 + props.depth * 16}px` }));
// The callsign, unless it only repeats the name (a group named by its callsign).
const callsign = computed(() => (props.node.callsign && props.node.callsign !== props.node.name ? shownCallsign(props.node.callsign) : null));
</script>

<template>
    <!--
      A reference row: a unit shown here as well as at its own place (ACD under RDC, DEVCOM's staff under DEVCOM). It has
      no branch; choosing it opens the unit where it really sits.
    -->
    <li v-if="node.ref" role="none">
        <div
            :data-testid="`unit-ref-${node.refParentId}-${node.id}`"
            role="treeitem"
            tabindex="0"
            :aria-selected="false"
            :title="`${node.name}, ${node.refNote}`"
            class="flex h-8 cursor-pointer items-center gap-1.5 pr-3 text-[13px] text-muted-foreground hover:bg-muted/60"
            :style="indent"
            @click="emit('reference', node.id)"
            @keydown.enter.space.prevent="emit('reference', node.id)"
        >
            <PhArrowBendDownRight class="size-3.5 shrink-0" aria-hidden="true" />
            <span class="min-w-0 truncate">{{ node.name }} <span class="text-[11px]">{{ node.refNote }}</span></span>
            <span
                v-if="gameChip"
                :data-testid="`ref-game-${node.refParentId}-${node.id}`"
                class="shrink-0 rounded-sm border border-border px-1 font-mono text-[10px] font-semibold tracking-wide"
                :title="gameChip.title"
                >{{ gameChip.text }}</span
            >
            <span class="ml-auto shrink-0 font-mono text-[11px]">{{ callsign ?? '' }}</span>
        </div>
    </li>
    <li v-else role="none">
        <div
            :data-testid="`unit-row-${node.id}`"
            role="treeitem"
            tabindex="0"
            :aria-selected="node.id === selectedId"
            :aria-current="node.id === selectedId ? 'true' : undefined"
            :aria-expanded="node.children.length ? !collapsed.has(node.id) : undefined"
            :data-highlighted="node.id === highlightId || undefined"
            class="relative flex h-8 cursor-pointer items-center gap-1.5 pr-3 text-[13px] transition-shadow duration-700 hover:bg-muted/60"
            :class="{
                'text-muted-foreground': node.empty,
                'opacity-60': node.inactive,
                'bg-primary/10 font-semibold': node.id === selectedId,
                'ring-2 ring-primary ring-inset duration-150': node.id === highlightId,
            }"
            :style="indent"
            @click="emit('select', node.id)"
            @keydown.enter.space.prevent="emit('select', node.id)"
        >
            <button
                v-if="node.children.length"
                type="button"
                :aria-expanded="!collapsed.has(node.id)"
                :aria-label="collapsed.has(node.id) ? `Expand ${node.name}` : `Collapse ${node.name}`"
                class="-mx-[3px] grid size-5 shrink-0 place-items-center rounded-sm text-muted-foreground hover:bg-muted hover:text-foreground"
                @click.stop="emit('toggle', node.id)"
            >
                <PhCaretRight v-if="collapsed.has(node.id)" class="size-3.5" />
                <PhCaretDown v-else class="size-3.5" />
            </button>
            <span v-else class="size-3.5 shrink-0" aria-hidden="true"></span>

            <!-- The unit's saved guidon (#446); nothing for a unit with none. -->
            <Guidon :design="node.guidon" :height="12" />
            <span class="min-w-0 truncate" :title="node.name">{{ node.name }}</span>
            <span
                v-if="vacancy"
                :data-testid="`lead-vacant-${node.id}`"
                class="size-1.5 shrink-0 rounded-full bg-warning"
                role="img"
                :aria-label="vacancy"
                :title="vacancy"
            ></span>
            <!-- The game chip, on the unit that set it: the game's short code, its full name on hover. -->
            <span
                v-if="gameChip"
                :data-testid="`unit-game-${node.id}`"
                class="shrink-0 rounded-sm border border-border bg-muted/50 px-1 font-mono text-[10px] font-semibold tracking-wide text-foreground/80"
                :title="gameChip.title"
                :aria-label="`Game: ${gameChip.title}`"
                >{{ gameChip.text }}</span
            >
            <!-- Deactivated by an Admin; a unit under it is greyed with it, without the tag. -->
            <span
                v-if="node.deactivated_at"
                :data-testid="`unit-inactive-${node.id}`"
                class="shrink-0 rounded-sm border border-border px-1 text-[10px] font-medium text-muted-foreground"
                >Inactive</span
            >
            <span class="ml-auto shrink-0 pl-2 font-mono text-[11px] font-normal text-muted-foreground">{{ callsign ?? '' }}</span>
        </div>

        <ul v-if="node.children.length && !collapsed.has(node.id)" role="group">
            <OrgTreeNode
                v-for="child in node.children"
                :key="child.ref ? `ref-${child.id}` : child.id"
                :node="child"
                :selected-id="selectedId"
                :highlight-id="highlightId"
                :collapsed="collapsed"
                :depth="depth + 1"
                @select="(id) => emit('select', id)"
                @toggle="(id) => emit('toggle', id)"
                @reference="(id) => emit('reference', id)"
            />
        </ul>
    </li>
</template>
