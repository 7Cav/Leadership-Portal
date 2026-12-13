<script setup>
import { nextTick, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { PhArrowDown, PhArrowUp, PhBookmarkSimple, PhDotsThree, PhTrash } from '@phosphor-icons/vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import MotionSparks from '@/components/motion/MotionSparks.vue';
import { useBookmarks } from '@/composables/useBookmarks';
import { replay, useMotion } from '@/composables/useMotion';

// The sidebar's Bookmarks group, right under Operations: the person's bookmarks in their order. Not shown with
// none, nor during view as, act as or the tutorial. Each has a small menu to move it or remove it.
defineEmits(['navigate']);

const page = usePage();
const { items, landing, remove, move } = useBookmarks();

// A bookmark just added lands (motion system, "Drop in with sparks", picked 11DEC26 in Storybook,
// Rework/Animations/Bookmarking): its row's room opens, the row drops in from above past its place and back, a small
// burst goes off at its icon as it lands, and it flashes gold. The first bookmark brings the group in with it.
const list = ref(null);
const sparkId = ref(null);
const { reduced } = useMotion();
watch(
    () => items.value.map((item) => item.id),
    (now, before) => {
        if (!landing.value || reduced.value) return;
        const added = now.filter((id) => !before.includes(id));
        if (added.length !== 1) return;
        landing.value = false;
        const id = added[0];
        nextTick(() => {
            const row = list.value?.$el?.querySelector(`[data-bookmark="${id}"]`);
            if (!row) return;
            if (!before.length) replay(row.closest('[data-testid="nav-group-bookmarks"]'), 'animate-motion-fade');
            row.style.overflow = 'hidden';
            row.style.setProperty('--motion-height', `${row.offsetHeight}px`);
            replay(row, 'animate-motion-slide-down');
            // Clipped only while the room opens, so the burst can leave the row as the drop lands.
            window.setTimeout(() => (row.style.overflow = ''), 260);
            const link = row.querySelector('[data-testid="bookmark-link"]');
            replay(link, 'animate-motion-drop');
            sparkId.value = id;
            window.setTimeout(() => (sparkId.value = null), 1300);
            window.setTimeout(() => replay(link, 'animate-motion-highlight'), 620);
        });
    },
);

function pathOf(url) {
    return (url ?? '').split(/[?#]/)[0].replace(/\/+$/, '') || '/';
}
</script>

<template>
    <SidebarGroup v-if="items.length" data-testid="nav-group-bookmarks" class="py-0">
        <SidebarGroupLabel class="h-7 text-caption font-semibold text-muted-foreground">Bookmarks</SidebarGroupLabel>
        <SidebarMenu ref="list" class="gap-0.5">
            <SidebarMenuItem v-for="(item, index) in items" :key="item.id" :data-bookmark="item.id">
                <SidebarMenuButton as-child :is-active="pathOf(page.url) === item.href" :tooltip="item.label">
                    <Link
                        :href="item.href"
                        :aria-current="pathOf(page.url) === item.href ? 'page' : undefined"
                        data-testid="bookmark-link"
                        @click="$emit('navigate')"
                    >
                        <PhBookmarkSimple />
                        <span class="truncate">{{ item.label }}</span>
                    </Link>
                </SidebarMenuButton>
                <span v-if="sparkId === item.id" class="pointer-events-none absolute top-1/2 left-4" data-testid="bookmark-sparks"><MotionSparks play :count="8" :reach="26" :delay="260" /></span>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <SidebarMenuAction show-on-hover data-testid="bookmark-menu" :aria-label="`Options for ${item.label}`">
                            <PhDotsThree weight="bold" />
                        </SidebarMenuAction>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent side="right" align="start" data-testid="bookmark-menu-content">
                        <DropdownMenuItem v-if="index > 0" data-testid="bookmark-up" @select="move(item.id, 'up')">
                            <PhArrowUp /> Move up
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="index < items.length - 1" data-testid="bookmark-down" @select="move(item.id, 'down')">
                            <PhArrowDown /> Move down
                        </DropdownMenuItem>
                        <DropdownMenuItem data-testid="bookmark-remove" @select="remove(item.id)">
                            <PhTrash /> Remove
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
