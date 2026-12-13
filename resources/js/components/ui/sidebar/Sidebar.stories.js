import { PhChartBar, PhClipboardText, PhHouse, PhUsersThree } from '@phosphor-icons/vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarInset,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSkeleton,
    SidebarProvider,
    SidebarRail,
    SidebarSeparator,
    SidebarTrigger,
} from '.';

const parts = {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarInset,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSkeleton,
    SidebarProvider,
    SidebarRail,
    SidebarSeparator,
    SidebarTrigger,
};

const items = [
    { label: 'Home', icon: PhHouse, active: true },
    { label: 'Roster', icon: PhUsersThree },
    { label: 'Roll call', icon: PhClipboardText, badge: 3 },
    { label: 'Reports', icon: PhChartBar },
];

// The building blocks only, with placeholder entries. A story for the portal's real sidebar (AppSidebar, its nav and
// bookmarks) comes with the layout shell, after the rework mockups.
const shell = (collapsible) => ({
    components: parts,
    setup: () => ({ items }),
    template: `
        <SidebarProvider :default-open="true">
            <Sidebar collapsible="${collapsible}">
                <SidebarHeader><span class="px-2 text-body font-semibold">7th Cavalry</span></SidebarHeader>
                <SidebarContent>
                    <SidebarGroup>
                        <SidebarGroupLabel>Weekly cycle</SidebarGroupLabel>
                        <SidebarGroupContent>
                            <SidebarMenu>
                                <SidebarMenuItem v-for="item in items" :key="item.label">
                                    <SidebarMenuButton :is-active="item.active" :tooltip="item.label">
                                        <component :is="item.icon" />
                                        <span>{{ item.label }}</span>
                                    </SidebarMenuButton>
                                    <SidebarMenuBadge v-if="item.badge">{{ item.badge }}</SidebarMenuBadge>
                                </SidebarMenuItem>
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                    <SidebarSeparator />
                    <SidebarGroup>
                        <SidebarGroupLabel>Loading</SidebarGroupLabel>
                        <SidebarMenu>
                            <SidebarMenuItem><SidebarMenuSkeleton show-icon /></SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarGroup>
                </SidebarContent>
                <SidebarFooter><span class="px-2 text-caption text-muted-foreground">Footer</span></SidebarFooter>
                <SidebarRail />
            </Sidebar>
            <SidebarInset>
                <header class="flex h-12 items-center gap-2 border-b px-3">
                    <SidebarTrigger aria-label="Toggle sidebar" />
                    <span class="text-compact">Page</span>
                </header>
                <div class="p-4 text-compact text-muted-foreground">Page content</div>
            </SidebarInset>
        </SidebarProvider>`,
});

export default {
    title: 'UI/Sidebar',
    component: Sidebar,
    parameters: { layout: 'fullscreen' },
};

export const Expanded = { render: () => shell('offcanvas') };

// Collapses to icons, as the portal's does; toggle it with the trigger in the header.
export const IconCollapsible = { render: () => shell('icon') };
