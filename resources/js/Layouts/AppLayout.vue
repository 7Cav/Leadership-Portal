<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { PhMagnifyingGlass, PhMoon, PhQuestion, PhSun, PhUserSwitch } from '@phosphor-icons/vue';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import { toast } from 'vue-sonner';
import { Toaster } from '@/components/ui/sonner';
import { handleSlash, slashClaimed } from '@/composables/useSlashShortcut';
import { useTheme } from '@/composables/useTheme';
import { useTrooperSearch } from '@/composables/useTrooperSearch';
import { useViewAs } from '@/composables/useViewAs';
import { zuluTime } from '@/lib/forumDate';
import { onHttpException } from '@/lib/httpError';
import { postJson } from '@/lib/postJson';
import { scopeLabel } from '@/lib/scopeSwitch';
import { isActive, locate } from './navigation';
import 'vue-sonner/style.css';
import AppSidebar from './partials/AppSidebar.vue';
import KeyboardShortcuts from './partials/KeyboardShortcuts.vue';
import TrooperSearch from './partials/TrooperSearch.vue';
import ActAsPicker from './partials/ActAsPicker.vue';
import ActingAsBanner from './partials/ActingAsBanner.vue';
import ViewAsBanner from './partials/ViewAsBanner.vue';
import ViewAsPicker from './partials/ViewAsPicker.vue';
import TutorialBanner from './partials/TutorialBanner.vue';
import TutorialCoach from './partials/TutorialCoach.vue';
import NotificationBell from './partials/NotificationBell.vue';
import BookmarkToggle from './partials/BookmarkToggle.vue';

// The persistent app shell (Story 1.15, binding design: mockups/v2/shell-f.html). Set as the
// default layout for every page outside Auth/ in app.js, so it survives Inertia visits: the
// sidebar's collapsed state and open menus are not rebuilt on every navigation.
const page = usePage();
const { theme, toggleTheme, syncFromDocument } = useTheme();
const { active: viewingAs, openPicker } = useViewAs();
const { openSearch } = useTrooperSearch();
const actingAs = computed(() => page.props.actingAs != null);
// The hands-on tutorial (App\Tutorial): a blue frame round the whole portal, the blue bar and the coach card.
const inTutorial = computed(() => page.props.tutorialMode != null);

// The trail starts at the top of the viewer's scope as this request sees it (#426): 1/1/A/1-7 for a section leader,
// 7CAV for an Admin. Then the page's own crumbs, from the nav it lives under.
const scopeCrumb = computed(() => scopeLabel(page.props.scopeTop));

const trail = computed(() => {
    const found = locate(page.url);
    if (!found) return [];

    const trail = found.group.crumb === false ? [found.item.label] : [found.group.label, found.item.label];

    // A page nested under a nav item names its own last crumb (the trooper's name) in a `crumb` prop.
    return found.nested && page.props.crumb ? [...trail, page.props.crumb] : trail;
});

// The "?" help (#411): the server opens the viewer's guide for this page, or docs home when none matches.
const docsOn = computed(() => page.props.features?.docs === true);
const helpHref = computed(() => `/docs/help?from=${encodeURIComponent(page.url)}`);
const onDocs = computed(() => isActive(page.url, '/docs'));

// The shell's own notices, in one NoticeStack above the page (Story 10.3). The reports the signed-in user still owes on the
// Saturday they fall due (`reportsDue`, null outside that window and while viewing or acting as someone), one line each
// linking to it. And, for a changelog editor only, a redeploy nobody has written an entry for or dismissed: adding an
// entry (an import counts) or dismissing it clears it for every editor.
const reportsDue = computed(() => (page.props.reportsDue?.reports?.length ? page.props.reportsDue : null));
const reportsDueAt = computed(() => (reportsDue.value ? zuluTime(reportsDue.value.due) : ''));
const changelogOutdated = computed(() => page.props.changelogOutdated === true);
const dismissingChangelog = ref(false);

function dismissChangelog() {
    dismissingChangelog.value = true;
    router.post(
        '/changelog/outdated/dismiss',
        {},
        {
            preserveScroll: true,
            onHttpException: onHttpException('The notice was not dismissed', (message) => toast.error(message)),
            onFinish: () => (dismissingChangelog.value = false),
        },
    );
}

// A one-line outcome the server flashed for this render (`flash.notice`), such as where a leave sync request went.
// Watched by the whole object, which is new on every response, so the same notice twice in a row still shows twice.
watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.notice) toast(flash.notice);
    },
    { immediate: true },
);

// app.blade.php themes <html> before this module loads; pick that up so the toggle starts right.
onMounted(syncFromDocument);

// The browser's time zone, kept with the account so the portal knows when clocks change where a platoon leader lives
// (16NOV26). Sent once when it differs; never while acting as or viewing as someone (`timezone` false), or in the tutorial.
onMounted(() => {
    const user = page.props.auth?.user;
    const zone = (() => {
        try {
            return Intl.DateTimeFormat().resolvedOptions().timeZone;
        } catch {
            return null;
        }
    })();
    if (!user || user.timezone === undefined || user.timezone === false || !zone || zone === user.timezone || page.props.viewAs || page.props.tutorialMode) return;
    postJson('/me/timezone', { timezone: zone }).catch(() => {});
});

// `/` opens the trooper search from any page, unless the page claims it for a search of its own (the roster's filter).
const onKeydown = (event) => handleSlash(event, openSearch);

// The skip link moves focus into <main>. <main> takes focus only for that moment: with a standing tabindex every click
// on the page focused it, a dialog closing then handed focus back to it, and focusing it scrolled the page so <main>
// sat at the top of the window, under the header.
const mainEl = ref(null);
function focusMain(event) {
    const main = mainEl.value;
    if (!main) return;
    event.preventDefault();
    main.setAttribute('tabindex', '-1');
    main.addEventListener('blur', () => main.removeAttribute('tabindex'), { once: true });
    main.focus();
}
onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <a
        href="#main"
        @click="focusMain"
        class="sr-only z-50 rounded-md border bg-card px-3 py-1.5 text-[13px] font-medium focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
    >
        Skip to content
    </a>

    <SidebarProvider>
        <AppSidebar />

        <!-- `--shell-top` is the sticky bar's height (header h-12, plus h-9 for each of the tutorial, acting-as and view-as bars
             that shows). A page's own sticky parts offset from it so they stop below the bar, not under it. -->
        <SidebarInset class="min-w-0" :style="{ '--shell-top': `${3 + (viewingAs ? 2.25 : 0) + (actingAs ? 2.25 : 0) + (inTutorial ? 2.25 : 0)}rem` }">
            <!-- The banner shares the sticky bar with the header, so a view-as preview stays in sight. -->
            <div class="sticky top-0 z-30">
                <TutorialBanner />
                <ActingAsBanner />
                <ViewAsBanner />
                <header class="flex h-12 items-center gap-2 border-b border-border bg-background/90 px-3 backdrop-blur sm:px-4">
                    <SidebarTrigger aria-label="Toggle sidebar" />
                    <Separator orientation="vertical" class="mx-1 data-[orientation=vertical]:h-4" />

                    <Breadcrumb class="min-w-0">
                        <BreadcrumbList class="flex-nowrap gap-1.5 text-[13px] whitespace-nowrap sm:gap-1.5">
                            <BreadcrumbItem class="hidden sm:inline-flex" data-testid="breadcrumb-scope">{{ scopeCrumb }}</BreadcrumbItem>
                            <template v-for="(crumb, index) in trail" :key="crumb">
                                <BreadcrumbSeparator class="hidden sm:block" />
                                <!-- On a phone only the current page shows; its trail and separators collapse. -->
                                <BreadcrumbItem :class="index < trail.length - 1 ? 'hidden sm:inline-flex' : 'min-w-0'">
                                    <BreadcrumbPage v-if="index === trail.length - 1" class="truncate font-medium" data-testid="breadcrumb-current">
                                        {{ crumb }}
                                    </BreadcrumbPage>
                                    <template v-else>{{ crumb }}</template>
                                </BreadcrumbItem>
                            </template>
                        </BreadcrumbList>
                    </Breadcrumb>
                    <!-- Bookmark the page on screen, beside its name; only where it can be bookmarked. -->
                    <BookmarkToggle />

                    <div class="ml-auto flex items-center gap-1.5">
                        <Button
                            variant="ghost"
                            size="sm"
                            class="text-muted-foreground"
                            data-testid="trooper-search-trigger"
                            aria-haspopup="dialog"
                            :aria-keyshortcuts="slashClaimed ? undefined : '/'"
                            @click="openSearch"
                        >
                            <PhMagnifyingGlass />
                            <span class="hidden sm:inline">Find trooper</span>
                            <span class="sr-only sm:hidden">Find trooper</span>
                            <kbd
                                v-if="!slashClaimed"
                                class="hidden rounded-sm border border-border bg-muted px-1 font-mono text-[11px] leading-4 text-muted-foreground sm:inline"
                                aria-hidden="true"
                                >/</kbd
                            >
                        </Button>
                        <!-- Help (#411): between Find trooper and View as, only while the docs are on. -->
                        <Button
                            v-if="docsOn"
                            as-child
                            variant="ghost"
                            size="sm"
                            :class="onDocs ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'"
                        >
                            <Link :href="helpHref" data-testid="help-trigger" title="Help for this page" aria-label="Help for this page">
                                <PhQuestion weight="bold" />
                                <span class="hidden sm:inline" aria-hidden="true">Help</span>
                            </Link>
                        </Button>
                        <!-- View as (Story 1.13): in the top bar on every page, as the issue asks (UX-DR2). -->
                        <Button
                            variant="ghost"
                            size="sm"
                            data-testid="view-as-trigger"
                            aria-haspopup="dialog"
                            :data-active="viewingAs"
                            :class="viewingAs ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'"
                            @click="openPicker"
                        >
                            <PhUserSwitch />
                            <span class="hidden sm:inline">View as</span>
                            <span class="sr-only sm:hidden">View as</span>
                        </Button>
                        <NotificationBell />
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            data-testid="theme-toggle"
                            :aria-label="theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                            @click="toggleTheme"
                        >
                            <PhSun v-if="theme === 'dark'" />
                            <PhMoon v-else />
                        </Button>
                    </div>
                </header>
            </div>

            <div class="w-full max-w-[1440px] px-4 pt-5 empty:hidden sm:px-6" :class="onDocs ? '' : 'mx-auto'">
                <NoticeStack>
                    <Notice v-if="reportsDue" tone="warning" data-testid="report-due-banner">
                        <ul class="space-y-0.5">
                            <li v-for="report in reportsDue.reports" :key="report.href" data-testid="report-due-item">
                                <Link :href="report.href" class="underline underline-offset-2 hover:decoration-2">
                                    <template v-if="report.kind === 'staff'">Your staff report</template>
                                    <template v-else>Your {{ report.label }} weekly report</template>
                                </Link>
                                is due at {{ reportsDueAt }} today.
                            </li>
                        </ul>
                    </Notice>
                    <Notice v-if="changelogOutdated" title="Changelog outdated" data-testid="changelog-outdated-banner">
                        A new version is live with no entry for it.
                        <template #action>
                            <Button variant="secondary" size="sm" as-child>
                                <Link href="/changelog?add=1" data-testid="changelog-outdated-add">Add entry</Link>
                            </Button>
                            <Button variant="ghost" size="sm" :disabled="dismissingChangelog" data-testid="changelog-outdated-dismiss" @click="dismissChangelog">Dismiss</Button>
                        </template>
                    </Notice>
                </NoticeStack>
            </div>

            <!-- The docs sit against the sidebar rather than centred: their own contents column is a second sidebar,
                 and centring the page left a wide gap between the two on large screens. -->
            <main
                id="main"
                ref="mainEl"
                class="w-full max-w-[1440px] flex-1 px-4 py-5 outline-none sm:px-6"
                :class="onDocs ? '' : 'mx-auto'"
                :data-docs-width="onDocs ? 'left' : null"
            >
                <slot />
            </main>
        </SidebarInset>
    </SidebarProvider>

    <!-- The tutorial's frame: on top of everything and click-through, so the page works as it always does. -->
    <div
        v-if="inTutorial"
        aria-hidden="true"
        data-testid="tutorial-frame"
        class="pointer-events-none fixed inset-0 z-[60] border-4 border-changelog"
    />
    <TutorialCoach />

    <ViewAsPicker />
    <ActAsPicker />
    <TrooperSearch />

    <!-- `?` on any page lists every keyboard shortcut (lib/shortcuts.js). -->
    <KeyboardShortcuts />

    <!-- The one toast region for every page, following the theme toggle: a page calls vue-sonner's
         `toast()`, never mounts its own. -->
    <!-- In the tutorial the coach card holds the bottom corners, so messages show at the top. -->
    <Toaster :theme="theme" :position="inTutorial ? 'top-center' : 'bottom-right'" close-button />
</template>
