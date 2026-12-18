<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
import { replay, useMotion } from '@/composables/useMotion';
import { useTheme } from '@/composables/useTheme';
import { useTrooperSearch } from '@/composables/useTrooperSearch';
import { useIdentity } from '@/composables/useIdentity';
import { useViewAs } from '@/composables/useViewAs';
import { setTutorialIcons } from '@/lib/favicon';
import { zuluTime } from '@/lib/forumDate';
import { onHttpException } from '@/lib/httpError';
import { postJson } from '@/lib/postJson';
import { printedStamp, printedTitle, printLight } from '@/lib/printTheme';
import { isActive, locate, visibleGroups } from './navigation';
import 'vue-sonner/style.css';
import AppSidebar from './partials/AppSidebar.vue';
import KeyboardShortcuts from './partials/KeyboardShortcuts.vue';
import TrooperSearch from './partials/TrooperSearch.vue';
import ActAsPicker from './partials/ActAsPicker.vue';
import ActingAsBanner from './partials/ActingAsBanner.vue';
import ShellBarMotion from './partials/ShellBarMotion.vue';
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
watch(inTutorial, (on) => setTutorialIcons(on), { immediate: true });
// Starting the tutorial draws its frame in, thicker with a glow, and settles to its width; it stays all tutorial (motion
// system, Tutorial D as picked 11DEC26). Only on the switch, never when a page loads already in the tutorial.
const tutorialFrame = ref(null);
const { onTurnsTrue } = useMotion();
onTurnsTrue(inTutorial, () => nextTick(() => replay(tutorialFrame.value, 'animate-motion-frame')));

// The page's place (Story 10.5 moved it from the header into the page body): the nav item, linked while it is not the
// last step, and whatever the page adds after it, as the Epic 1 shell draws it ("Roster › Alpha Company › 1st Platoon").
// An Administration page starts at Administration (the nav group's `crumb`). No scope and no Home step (Story 10.7
// story match): the scope already heads the sidebar, in its unit switcher, and Home is one click away there too. Home
// itself has no trail: its title says where you are.
// The sidebar's links for this viewer: a page reached from a sidebar shortcut (an AO leader's Server stats) names that
// shortcut on its trail, not the Administration tab an Admin opens it as.
const { isAdmin } = useIdentity();
const shownHrefs = computed(() => new Set(visibleGroups(isAdmin.value, page.props.features ?? {}, page.props, viewingAs.value).flatMap((group) => group.items.map((item) => item.href))));
const trail = computed(() => {
    const found = locate(page.url, shownHrefs.value);
    if (!found || found.group.id === 'home') return [];

    const steps = [];
    if (found.group.crumb) steps.push({ label: found.group.crumb, href: null });
    // An item with a short sidebar label can name itself in full on the trail (`title`: ICS, Initial Counseling Statement).
    steps.push({ label: found.item.title ?? found.item.label, href: found.item.href });

    // A page that adds its own steps (the roster's unit trail, a trooper's section) puts them after its nav item (Story 10.7).
    steps.push(...pageTrail.value);
    // A page nested under a nav item names its own last crumb (the trooper's name) in a `crumb` prop.
    if (found.nested && page.props.crumb) steps.push({ label: page.props.crumb, href: null });

    return steps;
});

// The "?" help (#411): the server opens the viewer's guide for this page, or docs home when none matches.
const docsOn = computed(() => page.props.features?.docs === true);
// A page that keeps a tab in its URL without a visit (Games and servers' ?tab=servers) leaves page.url behind, so the
// link reads the address bar again just before it is used (Story 10.19 review findings).
const helpFrom = ref(null);
watch(() => page.url, () => (helpFrom.value = null));
function refreshHelpFrom() {
    helpFrom.value = window.location.pathname + window.location.search;
}
const helpHref = computed(() => `/docs/help?from=${encodeURIComponent(helpFrom.value ?? page.url)}`);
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

// Printing (resources/css/print.css): the page prints light, and its first line says what it is and when it was
// printed, read as the print starts.
const printLine = ref('');
const stampPrint = () => (printLine.value = [printedTitle(document.title), printedStamp()].filter(Boolean).join(' · '));
let stopPrintLight = null;
onMounted(() => {
    stopPrintLight = printLight();
    window.addEventListener('beforeprint', stampPrint);
});
onBeforeUnmount(() => {
    stopPrintLight?.();
    window.removeEventListener('beforeprint', stampPrint);
});
</script>

<template>
    <a
        href="#main"
        @click="focusMain"
        class="sr-only z-50 rounded-md border bg-card px-3 py-1.5 text-compact font-medium focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
    >
        Skip to content
    </a>

    <!-- `--shell-top` is the height of the sticky top: the header (h-12), plus h-9 for each of the view-as and act-as bars
         that shows. The sidebar starts under it, and a page's own sticky parts offset from it so they stop below it. -->
    <SidebarProvider
        class="flex-col"
        :style="{ '--sidebar-width': '15rem', '--shell-top': `${3 + (viewingAs ? 2.25 : 0) + (actingAs ? 2.25 : 0) + (inTutorial ? 2.25 : 0)}rem` }"
    >
        <div class="sticky top-0 z-30 w-full print:hidden">
            <!-- Tutorial D: the tutorial bar slides down while the frame draws in (no edge glow: the frame stays). -->
            <ShellBarMotion :mode="inTutorial ? 'tutorial' : null">
                <TutorialBanner v-if="inTutorial" />
            </ShellBarMotion>
            <ShellBarMotion :mode="actingAs ? 'act' : viewingAs ? 'view' : null">
                <ActingAsBanner />
                <ViewAsBanner />
            </ShellBarMotion>
            <header class="flex h-12 items-center gap-3 border-b border-border bg-card px-3 sm:gap-4 sm:px-4" data-testid="global-header">
                <!-- On a phone and tablet the nav is a sheet this opens; on a wide screen it is always there. -->
                <SidebarTrigger class="lg:hidden" aria-label="Open navigation"><PhList /></SidebarTrigger>
                <Link href="/home" class="flex shrink-0 items-center gap-2.5 rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring lg:w-[208px]" data-testid="portal-mark">
                    <img src="/assets/cav-shield.png" alt="" class="size-6 object-contain" />
                    <span class="hidden text-body font-semibold sm:inline">Leadership Portal</span>
                </Link>

                <!-- The trooper search (Find trooper before Story 10.5), drawn as the console's search field. It opens the
                     search dialog, which finds troopers as before. -->
                <button
                    type="button"
                    class="mx-auto flex h-8 w-full max-w-[520px] min-w-0 items-center gap-2 rounded-md border border-input bg-background px-2.5 text-left text-body text-muted-foreground outline-none hover:border-ring/60 focus-visible:ring-2 focus-visible:ring-ring"
                    data-testid="trooper-search-trigger"
                    aria-haspopup="dialog"
                    :aria-keyshortcuts="slashClaimed ? (isMac ? 'Meta+K' : 'Control+K') : `/ ${isMac ? 'Meta+K' : 'Control+K'}`"
                    @click="openSearch"
                >
                    <PhMagnifyingGlass class="size-4 shrink-0" aria-hidden="true" />
                    <span class="min-w-0 flex-1 truncate">Find a trooper, unit or page</span>
                    <kbd class="hidden rounded-sm border border-border bg-muted px-1 font-mono text-micro leading-4 sm:inline" aria-hidden="true">{{
                        isMac ? '⌘K' : 'Ctrl K'
                    }}</kbd>
                </button>

                <div class="flex shrink-0 items-center gap-1">
                    <!-- Help (#411): this page's guide, only while the docs are on. -->
                    <Button v-if="docsOn" as-child variant="ghost" size="icon-sm" :class="onDocs ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'">
                        <Link :href="helpHref" data-testid="help-trigger" @pointerdown="refreshHelpFrom" @focus="refreshHelpFrom" title="Help for this page" aria-label="Help for this page">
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
                <!-- Full width from the sidebar to the right edge, as the Epic 1 shell draws every page (Story 10.7 story
                     match): no centred column. A page that reads better narrow (a guide) sets its own width. -->
                <div class="w-full px-4 pt-5 sm:px-6 lg:px-8 lg:pt-6 print:hidden">
                    <!-- The page's place, and its bookmark button: quiet, shown while the pointer is on this line or the
                         button has focus (always on a touch screen), so the line reads as the shell's short trail. -->
                    <div v-if="trail.length" class="group/trail flex min-h-6 items-center gap-1" data-testid="page-trail">
                        <Breadcrumb class="min-w-0">
                            <BreadcrumbList class="flex-nowrap gap-1.5 text-caption whitespace-nowrap sm:gap-1.5">
                                <template v-for="(crumb, index) in trail" :key="crumb.label">
                                    <BreadcrumbSeparator v-if="index > 0" class="hidden sm:block" />
                                    <!-- On a phone only the current page shows; its trail and separators collapse. -->
                                    <BreadcrumbItem :class="index < trail.length - 1 ? 'hidden sm:inline-flex' : 'min-w-0'">
                                        <BreadcrumbPage v-if="index === trail.length - 1" class="truncate" data-testid="breadcrumb-current">{{ crumb.label }}</BreadcrumbPage>
                                        <BreadcrumbLink v-else-if="crumb.href" as-child><Link :href="crumb.href">{{ crumb.label }}</Link></BreadcrumbLink>
                                        <template v-else>{{ crumb.label }}</template>
                                    </BreadcrumbItem>
                                </template>
                            </BreadcrumbList>
                        </Breadcrumb>
                        <BookmarkToggle quiet />
                    </div>

                    <!-- The shell's messages go through the page's one notice (Story 10.3): the reports due
                         today and an outdated changelog, the most urgent first. -->
                    <NoticeStack class="mt-3 empty:hidden">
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

                <!-- In the tutorial a phone keeps room at the bottom for the coach card, so the page's last lines can scroll out
                     from under it (13DEC26). -->
                <main id="main" ref="mainEl" class="w-full flex-1 px-4 pt-2 pb-6 outline-none sm:px-6 lg:px-8" :class="inTutorial && 'max-sm:pb-36'">
                    <p class="mb-3 hidden border-b border-border pb-2 text-micro text-muted-foreground print:block" data-testid="print-line">7Cav Leadership Portal · {{ printLine }}</p>
                    <slot />
                </main>
            </SidebarInset>
        </div>
    </SidebarProvider>

    <!-- The tutorial's frame: on top of everything and click-through, so the page works as it always does. -->
    <div
        v-if="inTutorial"
        ref="tutorialFrame"
        aria-hidden="true"
        data-testid="tutorial-frame"
        class="pointer-events-none fixed inset-0 z-[60] border-4 border-changelog [--motion-tone:var(--changelog)]"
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
