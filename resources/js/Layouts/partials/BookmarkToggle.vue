<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { PhBookmarkSimple } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useBookmarks } from '@/composables/useBookmarks';
import { replay } from '@/composables/useMotion';

// The top bar's bookmark button, beside the breadcrumb: only on a page that can be bookmarked, filled when it already
// is. Pressed again, it removes the bookmark. With every slot in use it adds nothing and says why. `quiet` (the shell's
// trail line, Story 10.7 story match) keeps it out of sight until the pointer is on that line (`group/trail`) or it has
// keyboard focus; a touch screen, with no hover, always shows it.
defineProps({ quiet: { type: Boolean, default: false } });
const { current, full, limit, hidden, add, remove } = useBookmarks();

const bookmarked = computed(() => current.value?.bookmarkId != null);
const blocked = computed(() => !bookmarked.value && full.value);
const hint = computed(() => {
    if (bookmarked.value) return 'Remove bookmark';
    if (blocked.value && hidden.value > 0) {
        return `All ${limit.value} bookmark slots are in use, ${hidden.value} by pages switched off for now. Remove one to add this page.`;
    }
    if (blocked.value) return `All ${limit.value} bookmark slots are in use. Remove one to add this page.`;

    return 'Bookmark this page';
});

// Adding a bookmark pops the icon as it fills (motion system), once the server has it; not when a page opens bookmarked.
const icon = ref(null);
let adding = false;
watch(bookmarked, (now) => {
    if (!now || !adding) return;
    adding = false;
    nextTick(() => replay(icon.value?.$el ?? icon.value, 'animate-motion-pop'));
});

function toggle() {
    if (blocked.value) return;
    if (bookmarked.value) remove(current.value.bookmarkId);
    else {
        adding = true;
        add(current.value);
    }
}
</script>

<template>
    <Tooltip v-if="current">
        <TooltipTrigger as-child>
            <Button
                variant="ghost"
                size="icon-sm"
                class="shrink-0 text-muted-foreground"
                :class="quiet && 'size-6 opacity-0 transition-opacity group-hover/trail:opacity-100 focus-visible:opacity-100 data-[state=delayed-open]:opacity-100 [@media(hover:none)]:opacity-100'"
                data-testid="bookmark-toggle"
                :aria-label="hint"
                :aria-pressed="bookmarked"
                :aria-disabled="blocked || undefined"
                :data-bookmarked="bookmarked"
                @click="toggle"
            >
                <PhBookmarkSimple ref="icon" :weight="bookmarked ? 'fill' : 'regular'" />
            </Button>
        </TooltipTrigger>
        <TooltipContent side="bottom" class="max-w-64">{{ hint }}</TooltipContent>
    </Tooltip>
</template>
