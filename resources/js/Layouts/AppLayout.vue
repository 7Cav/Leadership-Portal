<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { PhList, PhMagnifyingGlass, PhQuestion } from '@phosphor-icons/vue';
import { pageTrail } from '@/composables/usePageTrail';
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import { Button } from '@/components/ui/button';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import { toast } from 'vue-sonner';
import { Toaster } from '@/components/ui/sonner';
import { handleSlash, slashClaimed } from '@/composables/useSlashShortcut';
import { isSearchChord } from '@/lib/shortcuts';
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
import AccountMenu from './partials/AccountMenu.vue';
import TutorialCoach from './partials/TutorialCoach.vue';
import NotificationBell from './partials/NotificationBell.vue';
import BookmarkToggle from './partials/BookmarkToggle.vue';

// The persistent app shell (Story 1.15; the picked Enterprise console since Story 10.5, rework/foundation/AppShell.vue).
// A global header across the top (the portal's mark, the trooper search, help, notifications and the account menu), the
// grouped left nav under it, and the page body with its breadcrumb and the page's one notice. The view-as and act-as bars
// sit above everything. Set as the default layout for every page outside Auth/ in app.js, so it survives Inertia
// visits: the sidebar's collapsed state and open menus are not rebuilt on every navigation.
const page = usePage();
const { theme, syncFromDocument } = useTheme();
const { active: viewingAs } = useViewAs();
const { openSearch } = useTrooperSearch();
const actingAs = computed(() => page.props.actingAs != null);
// The hands-on tutorial (App\Tutorial): a blue frame round the whole portal, its notice and the coach card.
const inTutorial = computed(() => page.props.tutorialMode != null);

// The trail starts at the top of the viewer's scope as this request sees it (#426): 1/1/A/1-7 for a section leader,
// 7Cav for an Admin; an Administration page starts at Administration. Then Home or Administration (the nav group's `crumb`), then the page, linked while it is not the
// last step. Story 10.5 moved it from the header into the page body, above the page.
const scopeCrumb = computed(() => scopeLabel(page.props.scopeTop));
// An Administration page is about the portal, not a unit, so its trail starts at Administration.
const showsScope = computed(() => locate(page.url)?.group.id !== 'administration');

const trail = computed(() => {
    const found = locate(page.url);
    if (!found) return [];

    const steps = [];
    if (found.group.crumb === 'Home') steps.push({ label: 'Home', href: '/home' });
    else if (found.group.crumb) steps.push({ label: found.group.crumb, href: null });
    steps.push({ label: found.item.label, href: found.item.href });

    // A page nested under a nav item names its own last crumb (the trooper's name) in a `crumb` prop.
    if (found.nested && page.props.crumb) steps.push({ label: page.props.crumb, href: null });
    // A page that adds its own steps (the roster's unit trail) puts them after its nav item (Story 10.7).
    steps.push(...pageTrail.value);

    return steps;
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

// `/` opens the trooper search from any page, unless the page claims it for a search of its own (the roster's filter);
// ⌘K (Ctrl K) opens it from anywhere, as in any console, unless a page already took the press for a search of its own
// (the docs pages' guide search, which listens in the capture phase and prevents the default).
function onKeydown(event) {
    if (isSearchChord(event)) {
        if (event.defaultPrevented) return;
        event.preventDefault();
        openSearch();

        return;
    }
    handleSlash(event, openSearch);
}
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform ?? '');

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

    <!-- `--shell-top` is the height of the sticky top: the header (h-12), plus h-9 for each of the view-as and act-as bars
         that shows. The sidebar starts under it, and a page's own sticky parts offset from it so they stop below it. -->
    <SidebarProvider
        class="flex-col"
        :style="{ '--sidebar-width': '15rem', '--shell-top': `${3 + (viewingAs ? 2.25 : 0) + (actingAs ? 2.25 : 0)}rem` }"
    >
        <div class="sticky top-0 z-30 w-full">
            <ActingAsBanner />
            <ViewAsBanner />
            <header class="flex h-12 items-center gap-3 border-b border-border bg-card px-3 sm:gap-4 sm:px-4" data-testid="global-header">
                <!-- On a phone and tablet the nav is a sheet this opens; on a wide screen it is always there. -->
                <SidebarTrigger class="lg:hidden" aria-label="Open navigation"><PhList /></SidebarTrigger>
                <Link href="/home" class="flex shrink-0 items-center gap-2.5 rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring lg:w-[208px]" data-testid="portal-mark">
                    <img src="/assets/cav-shield.png" alt="" class="size-6 object-contain" />
                    <span class="hidden text-[14px] font-semibold sm:inline">Leadership Portal</span>
                </Link>

                <!-- The trooper search (Find trooper before Story 10.5), drawn as the console's search field. It opens the
                     search dialog, which finds troopers as before. -->
                <button
                    type="button"
                    class="mx-auto flex h-8 w-full max-w-[520px] min-w-0 items-center gap-2 rounded-md border border-input bg-background px-2.5 text-left text-[14px] text-muted-foreground outline-none hover:border-ring/60 focus-visible:ring-2 focus-visible:ring-ring"
                    data-testid="trooper-search-trigger"
                    aria-haspopup="dialog"
                    :aria-keyshortcuts="slashClaimed ? (isMac ? 'Meta+K' : 'Control+K') : `/ ${isMac ? 'Meta+K' : 'Control+K'}`"
                    @click="openSearch"
                >
                    <PhMagnifyingGlass class="size-4 shrink-0" aria-hidden="true" />
                    <span class="min-w-0 flex-1 truncate">Find a trooper</span>
                    <kbd class="hidden rounded-sm border border-border bg-muted px-1 font-mono text-[11px] leading-4 sm:inline" aria-hidden="true">{{
                        isMac ? '⌘K' : 'Ctrl K'
                    }}</kbd>
                </button>

                <div class="flex shrink-0 items-center gap-1">
                    <!-- Help (#411): this page's guide, only while the docs are on. -->
                    <Button v-if="docsOn" as-child variant="ghost" size="icon-sm" :class="onDocs ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'">
                        <Link :href="helpHref" data-testid="help-trigger" title="Help for this page" aria-label="Help for this page">
                            <PhQuestion class="size-[18px]" />
                        </Link>
                    </Button>
                    <NotificationBell />
                    <AccountMenu class="ml-1 sm:ml-2" />
                </div>
            </header>
        </div>

        <div class="flex w-full flex-1">
            <AppSidebar />

            <SidebarInset class="min-w-0">
                <div class="w-full max-w-[1440px] px-4 pt-5 sm:px-6" :class="onDocs ? '' : 'mx-auto'">
                    <!-- The page's place: the scope, Home or Administration, then the page; and its bookmark button. -->
                    <div v-if="trail.length" class="flex min-h-6 items-center gap-2">
                        <Breadcrumb class="min-w-0">
                            <BreadcrumbList class="flex-nowrap gap-1.5 text-[12px] whitespace-nowrap sm:gap-1.5">
                                <BreadcrumbItem v-if="showsScope" class="hidden sm:inline-flex" data-testid="breadcrumb-scope">{{ scopeCrumb }}</BreadcrumbItem>
                                <template v-for="(crumb, index) in trail" :key="crumb.label">
                                    <BreadcrumbSeparator v-if="showsScope || index > 0" class="hidden sm:block" />
                                    <!-- On a phone only the current page shows; its trail and separators collapse. -->
                                    <BreadcrumbItem :class="index < trail.length - 1 ? 'hidden sm:inline-flex' : 'min-w-0'">
                                        <BreadcrumbPage v-if="index === trail.length - 1" class="truncate" data-testid="breadcrumb-current">{{ crumb.label }}</BreadcrumbPage>
                                        <BreadcrumbLink v-else-if="crumb.href" as-child><Link :href="crumb.href">{{ crumb.label }}</Link></BreadcrumbLink>
                                        <template v-else>{{ crumb.label }}</template>
                                    </BreadcrumbItem>
                                </template>
                            </BreadcrumbList>
                        </Breadcrumb>
                        <!-- Bookmark the page on screen, beside its place; only where it can be bookmarked. -->
                        <BookmarkToggle />
                    </div>

                    <!-- The shell's messages go through the page's one notice (Story 10.3): the tutorial, the reports due
                         today and an outdated changelog, the most urgent first. -->
                    <NoticeStack class="mt-3 empty:hidden">
                        <TutorialBanner v-if="inTutorial" data-pinned />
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
                    class="w-full max-w-[1440px] flex-1 px-4 pt-4 pb-5 outline-none sm:px-6"
                    :class="onDocs ? '' : 'mx-auto'"
                    :data-docs-width="onDocs ? 'left' : null"
                >
                    <slot />
                </main>
            </SidebarInset>
        </div>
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
