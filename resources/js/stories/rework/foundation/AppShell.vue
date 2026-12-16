<script setup>
import { computed } from 'vue';
import {
    PhBell,
    PhBookOpenText,
    PhCaretDown,
    PhCaretRight,
    PhClipboardText,
    PhClockCounterClockwise,
    PhFileCode,
    PhFileText,
    PhFootprints,
    PhGameController,
    PhHouse,
    PhKey,
    PhListMagnifyingGlass,
    PhArrowsClockwise,
    PhMagnifyingGlass,
    PhQuestion,
    PhSidebarSimple,
    PhTerminalWindow,
    PhTreeStructure,
    PhUsersThree,
} from '@phosphor-icons/vue';
import { kbd, SCOPE } from './foundation.js';

// The app shell Jens picked for Epic 1 (variant 4, "Enterprise console"), shared by every later epic's variants:
// global header (search, help, notifications, account), grouped left nav, breadcrumbs and the page header. The page
// body goes in the default slot, the page's buttons in #actions, anything right of the page (a flyout) in #aside, and
// a shell bar above the header (tutorial, View as, Act as) in #bar, sidebar bookmarks in #after-operations and the
// bookmark button after the trail in #crumb-after.
const props = defineProps({
    active: { type: String, required: true },
    crumbs: { type: Array, default: () => [] },
    title: { type: String, required: true },
    description: { type: String, default: null },
    admin: { type: Boolean, default: true },
    // The developer console (#console mockup): adds Console history under Administration (every Admin) and a
    // Developer group with the Console itself (only users with console access).
    developer: { type: Boolean, default: false },
    // Leaves room on the right for an #aside flyout of this width (px).
    asideWidth: { type: Number, default: 0 },
    // The Help group at the foot of the nav (Docs and Changelog), as in the live shell (Layouts/navigation.js).
    help: { type: Boolean, default: false },
});

const groups = computed(() => [
    { label: null, items: [{ id: 'home', label: 'Home', icon: PhHouse }] },
    {
        label: 'Operations',
        items: [
            { id: 'rollcall', label: 'Roll call', icon: PhClipboardText },
            { id: 'reports', label: 'Reports', icon: PhFileText },
            { id: 'roster', label: 'Roster', icon: PhUsersThree },
        ],
    },
    ...(props.admin
        ? [
              {
                  label: 'Administration',
                  items: [
                      { id: 'org', label: 'Org structure', icon: PhTreeStructure },
                      { id: 'sync', label: 'Roster sync', icon: PhArrowsClockwise },
                      { id: 'grants', label: 'Staff grants', icon: PhKey },
                      { id: 'audit', label: 'Audit log', icon: PhListMagnifyingGlass },
                      { id: 'templates', label: 'Templates', icon: PhFileCode },
                      { id: 'games', label: 'Games and servers', icon: PhGameController },
                      { id: 'activity', label: 'Activity log', icon: PhFootprints },
                      ...(props.developer ? [{ id: 'console-history', label: 'Console history', icon: PhClockCounterClockwise }] : []),
                  ],
              },
          ]
        : []),
    ...(props.developer ? [{ label: 'Developer', items: [{ id: 'console', label: 'Console', icon: PhTerminalWindow }] }] : []),
    ...(props.help
        ? [
              {
                  label: 'Help',
                  items: [
                      { id: 'docs', label: 'Docs', icon: PhBookOpenText },
                      { id: 'changelog', label: 'Changelog', icon: PhClockCounterClockwise },
                  ],
              },
          ]
        : []),
]);
</script>

<template>
    <div :class="[SCOPE, 'flex min-h-screen flex-col bg-background text-body text-foreground']">
        <!-- A shell bar (#bar: view as, act as, the tutorial) rides above the header, and both stay put as the page scrolls,
             as in the live shell. -->
        <div class="sticky top-0 z-30">
            <slot name="bar" />
            <header class="flex h-12 shrink-0 items-center gap-4 border-b border-border bg-card px-4">
                <div class="flex w-[224px] items-center gap-2.5">
                    <img src="/assets/cav-shield.png" alt="" class="size-6 object-contain" />
                    <span class="font-semibold">Leadership Portal</span>
                </div>
                <label class="mx-auto flex h-8 w-full max-w-[520px] items-center gap-2 rounded-md border border-input bg-background px-2.5 text-muted-foreground">
                    <PhMagnifyingGlass class="size-4" aria-hidden="true" />
                    <span class="sr-only">Search</span>
                    <input class="min-w-0 flex-1 bg-transparent text-foreground outline-none placeholder:text-muted-foreground" placeholder="Search troopers, units and reports" />
                    <kbd :class="kbd">⌘K</kbd>
                </label>
                <div class="flex items-center gap-1">
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Help"><PhQuestion class="size-[18px]" aria-hidden="true" /></button>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Notifications"><PhBell class="size-[18px]" aria-hidden="true" /></button>
                    <button type="button" class="ml-2 flex h-9 items-center gap-2.5 rounded-md pr-1.5 pl-1 hover:bg-muted">
                        <span class="grid size-7 place-items-center rounded-full bg-[hsl(75_14%_22%)] text-caption font-semibold text-white">RH</span>
                        <span class="text-left leading-tight">
                            <span class="block font-medium">CPT R. Hale</span>
                            <span class="block text-caption text-muted-foreground">Alpha Company</span>
                        </span>
                        <PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </button>
                </div>
            </header>
        </div>

        <div class="flex min-h-0 flex-1">
            <aside class="flex w-[240px] shrink-0 flex-col border-r border-sidebar-border bg-sidebar" aria-label="Main">
                <nav class="flex-1 px-3 py-3">
                    <div v-for="group in groups" :key="group.label ?? 'top'" class="mb-4">
                        <p v-if="group.label" class="mb-1 px-2 text-caption font-semibold text-muted-foreground">{{ group.label }}</p>
                        <ul class="space-y-0.5">
                            <li v-for="item in group.items" :key="item.id">
                                <a
                                    href="#"
                                    class="relative flex h-8 items-center gap-2.5 rounded-md px-2 hover:bg-muted"
                                    :class="item.id === active ? 'bg-muted font-semibold before:absolute before:top-1.5 before:bottom-1.5 before:-left-3 before:w-1 before:rounded-r before:bg-primary' : ''"
                                    :aria-current="item.id === active ? 'page' : undefined"
                                >
                                    <component :is="item.icon" class="size-4 text-muted-foreground" aria-hidden="true" />
                                    {{ item.label }}
                                </a>
                            </li>
                        </ul>
                        <!-- The person's bookmarks sit right under Operations (SidebarBookmarks), when a story shows them. -->
                        <slot v-if="group.label === 'Operations'" name="after-operations" />
                    </div>
                </nav>
                <button type="button" class="flex h-10 items-center gap-2.5 border-t border-sidebar-border px-5 text-muted-foreground hover:text-foreground">
                    <PhSidebarSimple class="size-4" aria-hidden="true" />
                    Collapse
                </button>
            </aside>

            <main class="relative min-w-0 flex-1 px-8 py-6">
                <div :style="asideWidth ? { marginRight: `${asideWidth + 20}px` } : null">
                    <nav v-if="crumbs.length" class="mb-2 flex items-center gap-1.5 text-caption text-muted-foreground" aria-label="Breadcrumb">
                        <template v-for="(crumb, index) in crumbs" :key="crumb">
                            <PhCaretRight v-if="index > 0" class="size-3" aria-hidden="true" />
                            <a v-if="index < crumbs.length - 1" href="#" class="hover:text-foreground hover:underline">{{ crumb }}</a>
                            <span v-else aria-current="page">{{ crumb }}</span>
                        </template>
                        <!-- The bookmark button sits at the end of the trail (BookmarkToggle), when a story shows it. -->
                        <slot name="crumb-after" />
                    </nav>
                    <div class="mb-5 flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0">
                            <h1 class="text-page-title leading-8 font-semibold">{{ title }}</h1>
                            <p v-if="description || $slots.description" class="mt-1 text-muted-foreground"><slot name="description">{{ description }}</slot></p>
                        </div>
                        <div v-if="$slots.actions" class="flex flex-wrap gap-2"><slot name="actions" /></div>
                    </div>
                    <slot />
                </div>
                <aside v-if="$slots.aside" class="absolute top-0 right-0 bottom-0 border-l border-border bg-card" :style="{ width: `${asideWidth}px` }">
                    <slot name="aside" />
                </aside>
            </main>
        </div>
    </div>
</template>
