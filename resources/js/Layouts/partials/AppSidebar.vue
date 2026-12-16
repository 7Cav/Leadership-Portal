<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { PhCaretDown, PhCaretUp, PhCheck, PhSidebarSimple } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import Guidon from '@/components/Guidon.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useIdentity } from '@/composables/useIdentity';
import { useViewAs } from '@/composables/useViewAs';
import { currentUnitId, scopeLabel, unitHref } from '@/lib/scopeSwitch';
import { isActive, navCount, navTooltip, visibleGroups } from '../navigation';
import SidebarBookmarks from './SidebarBookmarks.vue';

const page = usePage();
const { isAdmin } = useIdentity();
const { isMobile, setOpenMobile, state, toggleSidebar } = useSidebar();
const { active: viewingAs } = useViewAs();
const groups = computed(() => visibleGroups(isAdmin.value, page.props.features, page.props, viewingAs.value));

const counted = (item) => navCount(item, page.props);
const tip = (item) => navTooltip(item, page.props);

// The top of the scope, shared on every page; the full list is read only when the menu opens, since an Admin's is the
// whole regiment. Read again on each opening: view as or act as may have changed the scope since.
const tops = computed(() => page.props.scopeTop ?? []);
const label = computed(() => scopeLabel(tops.value));
// The switcher's top line: the one unit's full name (7th Cavalry Regiment), or the short label for several units.
const topLine = computed(() => (tops.value.length === 1 ? tops.value[0].name : label.value));
// Below the regiment a unit's name repeats across the Cav (1st Section), so its callsign follows it.
const topCallsign = computed(() => (tops.value.length === 1 && tops.value[0].parent_id !== null && !/^7cav$/i.test(tops.value[0].designation ?? '') ? tops.value[0].designation : null));
const scopeName = computed(() => (tops.value.length === 1 ? tops.value[0].name : tops.value.length ? `${tops.value.length} units` : 'Leadership Portal'));
// The crest spot shows the one top unit's guidon; the list shows each unit's own (decorative, its name is beside it).
const crestGuidon = computed(() => (tops.value.length === 1 ? (tops.value[0].guidon ?? null) : null));
const currentId = computed(() => currentUnitId(page.props));

const menuOpen = ref(false);
const status = ref('idle'); // idle | loading | ready | error
const units = ref([]);

async function load() {
    status.value = 'loading';
    try {
        const response = await fetch('/scope/units', {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        units.value = (await response.json()).units ?? [];
        status.value = 'ready';
        // The list opens on the unit on screen, as the roster's unit picker does, so a long list starts where the
        // viewer already is.
        await nextTick();
        document.querySelector(`[data-testid="scope-switcher-menu"] [data-unit="${currentId.value}"]`)?.scrollIntoView?.({ block: 'center' });
    } catch {
        status.value = 'error';
    }
}

watch(menuOpen, (isOpen) => {
    if (isOpen) load();
});

function open(unit) {
    closeOnMobile();
    router.visit(unitHref(unit, page.url));
}

// The mobile sidebar is a sheet over the page: close it when a nav link is followed (including
// the page already open), or it would sit on top of the page the viewer asked for.
function closeOnMobile() {
    if (isMobile.value) setOpenMobile(false);
}
</script>

<template>
    <!-- Under the global header and the bars above it (`--shell-top`, set by AppLayout), not over them. -->
    <Sidebar collapsible="icon" class="!top-(--shell-top) h-[calc(100svh-var(--shell-top))]">
        <SidebarHeader class="border-b border-sidebar-border p-2" data-testid="unit-switcher">
            <!--
              The unit switcher (shell-f.html `#unitSwitcher`, #426): the top of the viewer's scope as this request
              sees it (view as and act as included), and a menu of every unit in that scope to open a page for.
              Navigation only: it never changes scope, and each page checks the unit again.
            -->
            <SidebarMenu>
                <SidebarMenuItem>
                    <DropdownMenu v-model:open="menuOpen">
                        <DropdownMenuTrigger as-child>
                            <SidebarMenuButton size="lg" data-testid="scope-switcher" :aria-label="`Scope: ${scopeName}`">
                                <!-- The unit's guidon in the crest spot (or the nearest one above it), sized to fit its 32px square;
                                     the regiment's shield for a scope of several units or no guidon. -->
                                <span v-if="crestGuidon" class="flex size-8 shrink-0 items-center justify-center" data-testid="scope-switcher-guidon">
                                    <Guidon :design="crestGuidon" :height="23" :alt="`Guidon of ${tops[0].designation}`" />
                                </span>
                                <img v-else src="/assets/cav-shield.png" alt="" class="size-8 shrink-0 object-contain" />
                                <!-- Live review 11DEC26: the unit's full name on top, what the control does below, and each caret
                                     lined up with its own line (up with the name, down with "Switch units"). -->
                                <span class="grid min-w-0 flex-1 leading-tight">
                                    <span class="truncate text-compact font-semibold" data-testid="scope-switcher-label">{{ topLine }}<span v-if="topCallsign" class="ml-1.5 font-mono text-micro font-normal text-muted-foreground" data-testid="scope-switcher-callsign">{{ topCallsign }}</span></span>
                                    <span class="truncate text-caption text-muted-foreground" data-testid="scope-switcher-hint">Switch units</span>
                                </span>
                                <span class="ml-auto flex flex-col items-center justify-between self-stretch py-[3px] text-muted-foreground" aria-hidden="true">
                                    <PhCaretUp class="size-3" weight="bold" />
                                    <PhCaretDown class="size-3" weight="bold" />
                                </span>
                            </SidebarMenuButton>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent class="w-72" align="start" :side-offset="6" data-testid="scope-switcher-menu">
                            <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Open a unit</DropdownMenuLabel>
                            <p v-if="status === 'loading'" class="px-2 py-1.5 text-caption text-muted-foreground" role="status">Loading your units</p>
                            <p v-else-if="status === 'error'" class="px-2 py-1.5 text-caption text-muted-foreground" role="alert">
                                Your units could not be loaded. Close the menu and open it again.
                            </p>
                            <p v-else-if="status === 'ready' && units.length === 0" class="px-2 py-1.5 text-caption text-muted-foreground">
                                No units in your scope.
                            </p>
                            <div v-else-if="status === 'ready'" class="max-h-[60vh] overflow-y-auto">
                                <DropdownMenuItem
                                    v-for="unit in units"
                                    :key="unit.id"
                                    class="gap-2"
                                    :style="{ paddingLeft: `${0.5 + Math.min(unit.depth, 6) * 0.75}rem` }"
                                    :data-unit="unit.id"
                                    :aria-current="unit.id === currentId ? 'true' : undefined"
                                    :class="unit.id === currentId && 'bg-accent'"
                                    @select="open(unit)"
                                >
                                    <Guidon :design="unit.guidon" :height="12" />
                                    <span class="font-medium">{{ unit.designation }}</span>
                                    <span v-if="unit.name !== unit.designation" class="truncate text-muted-foreground">{{ unit.name }}</span>
                                    <PhCheck v-if="unit.id === currentId" class="ml-auto size-4" aria-label="Unit on screen" />
                                </DropdownMenuItem>
                            </div>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="py-2">
            <!-- The primary-navigation landmark (the sidebar itself renders plain divs). The active item carries the gold
                 marker on its left edge (app.css, `[data-slot=primary-nav]`). On a screen under 1000 px high (a 1080p browser
                 window) the groups, labels and items sit closer, so Help is reachable without scrolling the sidebar. -->
            <nav aria-label="Primary" class="flex flex-col gap-3 [@media(max-height:1000px)]:gap-1.5" data-slot="primary-nav">
                <template v-for="group in groups" :key="group.id">
                    <SidebarGroup :data-testid="`nav-group-${group.id}`" class="py-0">
                        <SidebarGroupLabel v-if="group.label" class="h-7 text-caption font-semibold text-muted-foreground [@media(max-height:1000px)]:h-6">{{ group.label }}</SidebarGroupLabel>
                        <SidebarMenu class="gap-0.5">
                            <SidebarMenuItem v-for="item in group.items" :key="item.label">
                                <SidebarMenuButton v-if="item.href" as-child :is-active="isActive(page.url, item.href)" :tooltip="tip(item)" class="[@media(max-height:1000px)]:h-7">
                                    <Link
                                        :href="item.href"
                                        :aria-current="isActive(page.url, item.href) ? 'page' : undefined"
                                        :data-testid="`nav-${item.label}`"
                                        @click="closeOnMobile"
                                    >
                                        <component :is="item.icon" />
                                        <span>{{ item.label }}</span>
                                        <!-- Something new on that screen since the viewer last opened it (the changelog). -->
                                        <span
                                            v-if="item.dot && page.props[item.dot] === true"
                                            class="ml-auto size-2 shrink-0 rounded-full bg-info group-data-[collapsible=icon]:absolute group-data-[collapsible=icon]:top-1.5 group-data-[collapsible=icon]:right-1.5"
                                            :data-testid="`nav-dot-${item.label}`"
                                            ><span class="sr-only">New entries</span></span
                                        >
                                        <!-- Something on that screen waits for an Admin (the billets to confirm). -->
                                        <Badge v-if="counted(item)" variant="warn" class="ml-auto group-data-[collapsible=icon]:hidden" :data-testid="`nav-count-${item.label}`">
                                            {{ counted(item) }}<span class="sr-only"> waiting for an Admin</span>
                                        </Badge>
                                    </Link>
                                </SidebarMenuButton>

                                <!--
                                  No screen yet: a disabled control, not a dead link. It stays focusable
                                  (aria-disabled, not `disabled`) so keyboard users reach the tooltip, and
                                  carries a visible "Soon" for touch, where tooltips never open.
                                -->
                                <Tooltip v-else>
                                    <TooltipTrigger as-child>
                                        <SidebarMenuButton
                                            type="button"
                                            aria-disabled="true"
                                            :data-testid="`nav-${item.label}`"
                                            class="cursor-not-allowed hover:bg-transparent aria-disabled:pointer-events-auto"
                                            @click.prevent
                                        >
                                            <component :is="item.icon" />
                                            <span class="flex-1">{{ item.label }}</span>
                                            <Badge variant="neutral" class="group-data-[collapsible=icon]:hidden">Soon</Badge>
                                        </SidebarMenuButton>
                                    </TooltipTrigger>
                                    <TooltipContent side="right">{{ item.label }}: coming soon</TooltipContent>
                                </Tooltip>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarGroup>
                    <!-- The person's bookmarks, a group of their own right under Operations. -->
                    <SidebarBookmarks v-if="group.id === 'operations'" @navigate="closeOnMobile" />
                </template>
            </nav>
        </SidebarContent>

        <!-- Collapse to icons (or back); the choice is remembered as before (the sidebar_state cookie). Not on a phone,
             where the nav is a sheet the header's menu button opens. -->
        <SidebarFooter v-if="!isMobile" class="border-t border-sidebar-border p-2">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        :tooltip="state === 'collapsed' ? 'Expand' : undefined"
                        :aria-expanded="state === 'expanded'"
                        class="text-muted-foreground hover:text-foreground"
                        data-testid="sidebar-collapse"
                        @click="toggleSidebar"
                    >
                        <PhSidebarSimple />
                        <span>{{ state === 'collapsed' ? 'Expand' : 'Collapse' }}</span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
    </Sidebar>
</template>
