<script setup>
import { Comment, Fragment, h, ref, useId, useSlots } from 'vue';

// Several page messages in one place (Story 10.3): only the most urgent Notice shows, the rest fold into "N more" that
// opens them in a list right below it. Most urgent first (critical, warning, info, success), then in the order given;
// a notice marked `data-pinned` comes before them all (the tutorial's, whose Exit must never fold away).
// The folded notices are not rendered until opened, so a screen reader announces only the one that shows.
//
// The default slot holds <Notice> elements, each with its own v-if; a notice that is not shown simply drops out. A
// render function rather than a template, because the stack sorts the slot's own vnodes.
const RANK = { critical: 0, warning: 1, info: 2, success: 3 };

const slots = useSlots();
const open = ref(false);
const listId = useId();

// The slot's notices, flattened out of v-for fragments and stripped of the comments a false v-if leaves.
function flatten(nodes) {
    return nodes.flatMap((node) => {
        if (node.type === Comment) return [];
        if (node.type === Fragment) return flatten(node.children ?? []);

        return [node];
    });
}

function ordered() {
    const rank = (node) => (node.props?.['data-pinned'] !== undefined ? -1 : (RANK[node.props?.tone ?? 'info'] ?? RANK.info));

    return flatten(slots.default?.() ?? [])
        .map((node, index) => ({ node, index }))
        .sort((a, b) => rank(a.node) - rank(b.node) || a.index - b.index)
        .map(({ node }) => node);
}

function render() {
    const [first, ...rest] = ordered();
    // Nothing left folded: close, so a notice that turns up later folds again rather than showing (and being announced) unasked.
    if (rest.length === 0 && open.value) open.value = false;
    if (!first) return null;
    if (!rest.length) return h('div', { 'data-slot': 'notice-stack' }, [first]);

    const toggle = h(
        'button',
        {
            type: 'button',
            class: 'text-compact font-medium underline underline-offset-2 hover:decoration-2',
            'aria-expanded': open.value ? 'true' : 'false',
            'aria-controls': open.value ? listId : undefined,
            'data-testid': 'notice-stack-more',
            onClick: () => (open.value = !open.value),
        },
        open.value ? 'Show fewer' : `${rest.length} more`,
    );
    const list = open.value ? h('ul', { id: listId, class: 'space-y-2' }, rest.map((node, i) => h('li', { key: node.key ?? i }, [node]))) : null;

    return h('div', { 'data-slot': 'notice-stack', class: 'space-y-2' }, [first, list, toggle]);
}
</script>

<template>
    <component :is="render" />
</template>
