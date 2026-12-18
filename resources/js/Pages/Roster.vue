<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Head, Link, router, usePage } from "@inertiajs/vue3";
import { shownCallsign } from "@/lib/callsign";
import { toast } from "vue-sonner";
import {
    PhArrowsClockwise,
    PhArrowsInLineVertical,
    PhArrowsOutLineVertical,
    PhCaretDown,
    PhCaretRight,
    PhCheck,
    PhDotsThree,
    PhDownloadSimple,
    PhFlag,
    PhLockSimple,
    PhSliders,
    PhUsersThree,
    PhWarning,
} from "@phosphor-icons/vue";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from "@/components/ui/dialog";
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from "@/components/ui/tooltip";
import EmptyState from "@/components/EmptyState.vue";
import Notice from "@/components/Notice.vue";
import NoticeStack from "@/components/NoticeStack.vue";
import PageHeader from "@/components/patterns/PageHeader.vue";
import SavedViews from "@/components/patterns/SavedViews.vue";
import UnplacedView from "@/components/roster/UnplacedView.vue";
import Guidon from "@/components/Guidon.vue";
import LoaSyncNote from "@/components/LoaSyncNote.vue";
import MissingCallsigns from "@/components/home/MissingCallsigns.vue";
import MissingIdentities from "@/components/home/MissingIdentities.vue";
import { missingIdentityGroups } from "@/lib/missingIdentities";
import MissingPracticeSlots from "@/components/MissingPracticeSlots.vue";
import MatrixView from "@/components/roster/MatrixView.vue";
import OrbatView from "@/components/roster/OrbatView.vue";
import StrengthView from "@/components/roster/StrengthView.vue";
import GuidonGenerator from "@/components/roster/GuidonGenerator.vue";
import PracticeGuestsPanel from "@/components/roster/PracticeGuestsPanel.vue";
import AccountabilityPanel from "@/components/roster/AccountabilityPanel.vue";
import PatchPanel from "@/components/roster/PatchPanel.vue";
import AirframeListPanel from "@/components/roster/AirframeListPanel.vue";
import PresenceMinimumPanel from "@/components/roster/PresenceMinimumPanel.vue";
import { useNow } from "@/composables/useNow";
import { useViewAs } from "@/composables/useViewAs";
import { forumDate, forumDateTime, zuluTime } from "@/lib/forumDate";
import { percentLabel } from "@/lib/roster";
import { localTime, timeAgo } from "@/lib/timeAgo";
import { Checkbox } from "@/components/ui/checkbox";
import { usePageTrail } from "@/composables/usePageTrail";

// The roster (Stories 2.8, 4.6, 4.7, 4.9; rebuilt in 10.7 as the picked rework/epic2 Variant A "Data grid"). One page,
// tabs in its header kept in the URL (`?view=`): the order of battle (one grid grouped by section, under saved views
// kept in `?show=`), the attendance matrix and the unit's strength by week; Admin opens from the header's More menu,
// beside the unit picker, with the sync and the order of battle's folding. A trooper's name opens their page, as does
// a row of the attendance grid (10.10: the trooper page took over the side sheet). Every number
// comes from RosterController, which reads the shared KPI service; nothing here re-derives a KPI.
const props = defineProps({
    unit: { type: Object, default: null },
    trail: { type: Array, required: true },
    scopeOptions: { type: Array, required: true },
    weeks: { type: Array, required: true },
    // The viewed unit's sections with no practice slot set, `[{ id, designation }]`; leaders only.
    sectionsWithoutSlot: { type: Array, default: () => [] },
    // The unit's troopers with wings in their AO but no callsign there, for the AO's HQ only (18DEC26).
    missingCallsigns: { type: Array, default: () => [] },
    currentWeek: { type: String, required: true },
    units: { type: Array, required: true },
    troopers: { type: Array, required: true },
    sync: { type: Object, required: true },
    // Where leave comes from and when it last synced (`LoaSyncState::toArray()`, 4.3, AD-20): the LOA weeks,
    // "On LOA" and at-risk all move with it.
    loaSync: { type: Object, default: null },
    can: { type: Object, required: true },
    links: { type: Object, required: true },
    // "Guests at our practices" for a section, platoon or company (JSAM evidence, 2026-10-23): `{ criteria, rows }`,
    // or null for a battalion or the regiment.
    guests: { type: Object, default: null },
    // A battalion's practice presence minimum (#558): `{ minutes, isDefault, default, canEdit }`, null for other units.
    presenceMinimum: { type: Object, default: null },
    // What counts for the unit's HQ staff report or a section's makeups (`AccountabilityRules::props()`), null above a battalion.
    accountability: { type: Object, default: null },
    // The unit's patch for the Admin tab (#757), for whoever may change it: `{ address, current }`.
    patch: { type: Object, default: null },
    // A platoon's, or a higher unit's, approved airframes or vehicles for the Admin tab (17DEC26), for whoever commands it:
    // `{ own, inherited, canEdit }`. Null for a section and for anyone else.
    airframes: { type: Object, default: null },
    // On a company's or platoon's Admin tab, `{ platoons, sections }` under it the viewer may change, each like `accountability`.
    accountabilityUnits: { type: Object, default: () => ({ platoons: [], sections: [] }) },
    // The Strength tab (`StrengthTrends`): `{ range, weeks, change, children }`, sent only while that tab is open.
    strengthTrends: { type: Object, default: null },
    // The Unplaced view, Admin only (`{ rows, total, units }`); null for everyone else, who get no such view.
    unplaced: { type: Object, default: null },
});

const page = usePage();
const VIEWS = ["orbat", "matrix", "strength"];

function queryParam(name) {
    const url = page.url ?? "";
    const search = url.includes("?") ? url.slice(url.indexOf("?")) : "";

    return new URLSearchParams(search).get(name);
}

// The Admin tab only for a viewer the server lets change something on it (`can.admin`); asked for without that, the
// roster opens on the order of battle like any other unknown view.
const allowedView = (v) =>
    VIEWS.includes(v) || (v === "admin" && props.can?.admin === true);
const view = ref(allowedView(queryParam("view")) ? queryParam("view") : "orbat");
watch(
    () => props.can?.admin,
    () => {
        if (!allowedView(view.value)) view.value = "orbat";
    },
);
const query = ref("");
const filter = ref("all");
// A trooper opens on their own page (10.10, where the roster's side sheet went). An old link that still names one in
// `?trooper=` goes there too, in place of the roster in the history, so Back does not land on the link and forward again.
function openTrooper(id) {
    router.visit(`${props.links.trooper}${id}`);
}
onMounted(() => {
    const old = Number(queryParam("trooper"));
    if (old) router.visit(`${props.links.trooper}${old}`, { replace: true });
});

// The view lives in the URL so a link or a reload lands on the same screen.
// A client-side replace: switching views needs no new data from the server. Built from the address bar, so the saved
// view (`?show=`, which SavedViews keeps there itself) stays.
function syncUrl() {
    const url = new URL(page.url, "http://localhost");
    const show = typeof window === "undefined" ? null : new URL(window.location.href).searchParams.get("show");
    if (show) url.searchParams.set("show", show);
    url.searchParams.set("view", view.value);
    url.searchParams.delete("trooper");
    router.replace({
        url: `${url.pathname}${url.search}`,
        preserveState: true,
        preserveScroll: true,
    });
}
watch(view, syncUrl);

// The strength numbers are not part of the roster load: picking the tab, or a range on it, asks for
// just that prop with a partial reload.
const strengthLoading = ref(false);

// The Admin tab's platoon and section accountability, each folded behind its name (Story 10.25: a button and v-show,
// the folds' pattern, rather than <details>).
const openAccountability = ref(new Set());
function toggleAccountability(unitId) {
    const next = new Set(openAccountability.value);
    if (next.has(unitId)) next.delete(unitId);
    else next.add(unitId);
    openAccountability.value = next;
}
function loadStrength(range) {
    strengthLoading.value = true;
    router.reload({
        only: ["strengthTrends"],
        data: { view: "strength", ...(range ? { range } : {}) },
        preserveScroll: true,
        onFinish: () => (strengthLoading.value = false),
    });
}
watch(
    view,
    (v) => {
        if (v === "strength" && !props.strengthTrends) loadStrength();
    },
    { immediate: true },
);

const root = computed(() => props.units[0] ?? null);

// New Recruits are hidden until asked for (2026-10-24), unless the roster is opened on their group itself.
const showRecruits = ref(false);
const recruitIds = computed(
    () => new Set(props.units.filter((u, index) => index > 0 && u.kind === "recruit").map((u) => u.id)),
);
const shownUnits = computed(() =>
    showRecruits.value ? props.units : props.units.filter((u) => !recruitIds.value.has(u.id)),
);
const shownTroopers = computed(() =>
    showRecruits.value ? props.troopers : props.troopers.filter((t) => !recruitIds.value.has(t.sectionId)),
);
// The order of battle's saved views: everyone serving, the tagged leaders, the departed, and for an Admin the troopers
// the sync could not place (a warning count, as the list on Org structure had).
const savedView = ref("all");
const savedViews = computed(() => [
    { key: "all", label: "All troopers", count: shownTroopers.value.filter((t) => !t.departed).length },
    { key: "leaders", label: "Leaders", count: shownTroopers.value.filter((t) => !t.departed && t.role).length },
    { key: "departed", label: "Departed", count: shownTroopers.value.filter((t) => t.departed).length },
    ...(props.unplaced ? [{ key: "unplaced", label: "Unplaced", count: props.unplaced.total, tone: props.unplaced.total ? "warn" : undefined }] : []),
]);

// The page's one notice: a stale roster first, then troopers the capture cannot see and sections with no practice slot.
const identityGroups = computed(() => missingIdentityGroups(props.troopers));
const showsIdentities = computed(() => identityGroups.value.some((group) => group.automatic !== false));
// On the Attendance tab the leave behind On LOA and at risk is named in the header (10.9): where it comes from and when
// it was last read, and a notice once that read is stale or has never happened.
const loaNotice = computed(() => {
    if (view.value !== "matrix" || !props.loaSync) return null;

    return props.loaSync.neverSynced ? "never" : props.loaSync.stale ? "stale" : null;
});
const loaLine = computed(() => {
    const sync = props.loaSync;
    if (!sync) return null;
    if (sync.neverSynced) return "LOA: never synced";
    const at = `${forumDateTime(sync.lastSyncedAt)}Z`;

    return sync.stale ? `LOA: last good sync ${at}` : `LOA from ${sync.source}, synced ${at}`;
});

const hasNotice = computed(() => props.unit && (props.sync.stale || loaNotice.value || showsIdentities.value || props.missingCallsigns.length > 0 || props.sectionsWithoutSlot.length > 0));

// The units above this one, then this one; the shell's own breadcrumb already says Roster.
// The unit trail goes into the shell's breadcrumb after Roster, by name: "Roster › Alpha Company › 1st Platoon".
const crumbs = computed(() =>
    props.trail.map((crumb, index) => ({
        label: crumb.name ?? crumb.callsign,
        href: crumb.inScope && index < props.trail.length - 1 ? unitHref(crumb.id) : null,
    })),
);
usePageTrail(crumbs);

const strength = computed(() => root.value?.kpis.strength ?? 0);
const sectionCount = computed(
    () => props.units.filter((u) => u.type === "section").length,
);
const platoonCount = computed(
    () => props.units.filter((u) => u.type === "platoon").length,
);

const composition = computed(() => {
    if (!props.unit || props.unit.type === "section") return null;
    const parts = [];
    if (platoonCount.value && props.unit.type !== "platoon")
        parts.push(
            `${platoonCount.value} platoon${platoonCount.value === 1 ? "" : "s"}`,
        );
    parts.push(
        `${sectionCount.value} section${sectionCount.value === 1 ? "" : "s"}`,
    );

    return `in ${parts.join(" and ")}`;
});

// Unit navigation: a real visit, since another unit means another subtree of data. A partial reload (the tutorial
// coach reading its checklist every few seconds) stays on this unit, so the roster is not blanked for it.
const navigating = ref(false);
let offStart;
let offFinish;
onMounted(() => {
    offStart = router.on("start", (event) => {
        const { visit } = event.detail;
        const partial = (visit.only?.length ?? 0) > 0 || (visit.except?.length ?? 0) > 0;
        if (!partial && visit.url.pathname.startsWith("/roster"))
            navigating.value = true;
    });
    offFinish = router.on("finish", () => (navigating.value = false));
});
onBeforeUnmount(() => {
    offStart?.();
    offFinish?.();
});

// Opening a unit from a row ("Show 1/1/A/1-7 only") lands on that unit's own roster; this is the way back
// up to the unit above it, on the same tab. Only offered when the reader can open that unit.
const parentCrumb = computed(() => {
    const crumb = props.trail.length > 1 ? props.trail[props.trail.length - 2] : null;

    return crumb?.inScope ? crumb : null;
});

// The unit picker opens on the unit being shown, so a long list starts where the reader already is.
const scopeMenuOpen = ref(false);
// The attendance view folds the guests panel away (Story 10.9 story match).
const guestsOpen = ref(false);
watch(scopeMenuOpen, async (open) => {
    if (!open) return;
    await nextTick();
    document.querySelector('[data-testid="roster-scope-menu"] [aria-current="true"]')?.scrollIntoView({ block: 'center' });
});

// The picker reads the unit in words, under the unit above it: "Alpha Company › 1st Platoon".
const pickerLabel = computed(() =>
    props.trail
        .slice(-2)
        .map((crumb) => crumb.name ?? crumb.callsign)
        .join(" › ") || (props.unit?.name ?? "Choose a unit"),
);

// The order of battle, for the More menu's Expand all and Collapse all.
const orbat = ref(null);

function unitHref(id) {
    return `/roster/${id}?view=${view.value}`;
}

// Source and freshness (AD-20): the time is always the last successful sync.
function clock(iso) {
    const at = new Date(iso);
    const today = new Date().toISOString().slice(0, 10) === iso.slice(0, 10);

    return today ? zuluTime(at) : `${forumDate(iso)} ${zuluTime(at)}`;
}
// The stamp sits inside its own tooltip, so the relative time joins the text and the viewer's local
// time joins that tooltip (the shared clock keeps "35 min ago" current).
const now = useNow();
const syncLabel = computed(() =>
    props.sync.lastSuccessAt
        ? `${props.sync.source}, synced ${clock(props.sync.lastSuccessAt)} (${timeAgo(props.sync.lastSuccessAt, now.value)})`
        : `${props.sync.source}, never synced`,
);
const syncDetail = computed(() => {
    const lines = [
        "Ranks, billets and placements come from milpac and refresh on every roster sync. Roll call and SP marks come from section leaders; RC and SP cover the last 4 Cav weeks.",
    ];
    if (props.sync.lastSuccessAt) {
        lines.push(`Last synced ${localTime(props.sync.lastSuccessAt)} your time.`);
    }
    if (props.sync.stale && props.sync.lastAttempt) {
        lines.push(
            `The last attempt (${clock(props.sync.lastAttempt.at)}) ${props.sync.lastAttempt.status === "partial" ? "skipped some rows" : "failed"}; this is the last good copy.`,
        );
    } else if (props.sync.stale) {
        lines.push("No sync has succeeded recently; this is the last good copy.");
    }

    return lines.join(" ");
});
// Why the stamp warns: the last attempt's outcome, or, with no failed attempt to name, an overdue sync.
const staleReason = computed(() => {
    if (!props.sync.lastAttempt) return "overdue";

    return props.sync.lastAttempt.status === "partial"
        ? "last attempt incomplete"
        : "last attempt failed";
});

// While previewing someone else (1.13) the server refuses every write, so the control says so up
// front instead of failing on click.
const { active: viewAs, subject: viewAsSubject } = useViewAs();

// The order of battle's stamp, as the picked grid words it: "Cav roster, synced 1702Z today". A stale roster still warns.
const orbatSyncLabel = computed(() => {
    const at = props.sync.lastSuccessAt;
    if (!at) return "Cav roster, never synced";
    const today = new Date().toISOString().slice(0, 10) === at.slice(0, 10);

    return `Cav roster, synced ${today ? `${zuluTime(new Date(at))} today` : clock(at)}`;
});

// The unit leader's own last sync of this echelon, apart from the roster-wide stamp.
const unitSyncLabel = computed(() => {
    const run = props.sync.unit;
    if (!run?.at) return null;
    const at = clock(run.at);

    return run.status === "failure"
        ? `This unit's sync failed ${at}`
        : `This unit synced ${at}${run.status === "partial" ? ", some rows skipped" : ""}`;
});

// The guidon generator (#446), for those who may save this unit's guidon (the server sends `can.editGuidon`).
const guidonOpen = ref(false);

const syncing = ref(false);
function syncNow() {
    if (viewAs.value || syncing.value) return;
    syncing.value = true;
    // An Admin refreshes the whole roster; a leader refreshes only the echelon on screen.
    router.post(
        props.can.sync
            ? "/settings/roster-sync"
            : `/units/${props.unit.id}/roster-sync`,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () =>
                toast.success("Roster sync started", {
                    description:
                        "Reload in a minute to see the refreshed roster.",
                }),
            // A failed request is an HTTP exception or a network error, never a validation error, so
            // each gets its own message instead of Inertia's raw error dialog (returning false).
            onHttpException: (response) => {
                toast.error("Could not start the roster sync", {
                    description:
                        response.status === 403
                            ? "Only an Admin or this unit's leader can start a roster sync."
                            : response.status === 409
                              ? "A sync of this unit, or of a unit above or below it, is already queued or running. Reload in a minute to see it."
                              : response.status === 429
                                ? "Too many requests; wait a few minutes and try again."
                                : response.status === 419
                                  ? "Your session expired; reload the page and try again."
                                  : `(error ${response.status}). Try again.`,
                });

                return false;
            },
            onNetworkError: () => {
                toast.error("Could not start the roster sync", {
                    description:
                        "Could not reach the portal. Check your connection and try again.",
                });

                return false;
            },
            onFinish: () => (syncing.value = false),
        },
    );
}
</script>

<template>
    <Head :title="unit ? `Roster ${shownCallsign(unit.callsign) ?? unit.name} · 7Cav Leadership Portal` : 'Roster · 7Cav Leadership Portal'" />

    <PageHeader :title="unit ? unit.name : 'Roster'">
        <template v-if="unit" #title-suffix>
            <Guidon v-if="unit.guidon" :design="unit.guidon" :height="20" class="ml-2.5 align-[-2px]" />
            <span v-if="unit.label" class="ml-2 align-middle text-body font-normal text-muted-foreground" data-testid="unit-label">· {{ unit.label }}</span>
        </template>

        <template v-if="unit" #meta>
            <span class="lg:whitespace-nowrap"
            ><template v-if="view === 'matrix'">
                <!-- As the picked stories: a platoon or wider names its strength, a section its callsign and leader. -->
                <span v-if="root && root.type !== 'section'" data-testid="scope-line"><span class="tabular-nums">{{ strength }}</span> troopers</span>
                <span v-else data-testid="scope-line"><span class="font-mono text-compact">{{ shownCallsign(unit.callsign) ?? unit.name }}</span><template v-if="root?.leader">{{ " · " }}{{ root.leader.displayName }}</template></span>
                <template v-if="loaLine">
                    ·
                    <span :class="(loaSync.stale || loaSync.neverSynced) && 'font-semibold text-warning'" data-testid="loa-line">{{ loaLine }}</span>
                </template>
            </template>
            <span v-else data-testid="scope-line"
                ><!-- The order of battle says what the picked grid says: strength and sections, then the sync. -->
                <template v-if="view === 'orbat'"><template v-if="strength"><span class="tabular-nums">{{ strength }}</span> active troopers<template v-if="composition">{{ " " }}{{ composition }}</template></template
                    ><template v-else>No troopers assigned yet</template></template
                ><template v-else><span class="font-mono text-compact">{{ shownCallsign(unit.callsign) ?? unit.name }}</span><template v-if="strength"
                    >{{ " · " }}<span class="tabular-nums">{{ strength }}</span> active troopers<template v-if="composition">{{ " " }}{{ composition }}</template
                    >{{ " · " }}<span class="whitespace-nowrap">RC 30d <span class="font-medium text-foreground tabular-nums">{{ percentLabel(root.kpis.rc) }}</span></span
                    >{{ " · " }}<span class="whitespace-nowrap">SP 30d <span class="font-medium text-foreground tabular-nums">{{ percentLabel(root.kpis.sp) }}</span></span></template
                ><template v-else>{{ " · " }}No troopers assigned yet</template></template></span
            >
            <template v-if="view !== 'matrix'">
            ·
            <Tooltip>
                <TooltipTrigger as-child>
                    <span
                        tabindex="0"
                        class="inline-flex items-center gap-1 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :class="sync.stale && 'font-semibold text-warning'"
                        data-testid="roster-sync-stamp"
                    >
                        <PhWarning v-if="sync.stale" class="size-3.5" aria-hidden="true" />{{ view === "orbat" ? orbatSyncLabel : syncLabel }}<template v-if="sync.stale">, {{ staleReason }}</template>
                    </span>
                </TooltipTrigger>
                <TooltipContent class="max-w-72">{{ syncDetail }}</TooltipContent>
            </Tooltip>
            <!-- On the order of battle only a failed or partial unit sync shows; the roster-wide stamp says the rest. -->
            <template v-if="unitSyncLabel && (view !== 'orbat' || sync.unit.status !== 'success')">
                ·
                <span :class="sync.unit.status !== 'success' && 'text-warning'" :data-variant="sync.unit.status === 'success' ? 'neutral' : 'warn'" data-testid="roster-unit-sync">{{ unitSyncLabel }}</span>
            </template>
            </template></span
            >
        </template>

        <template #actions>
            <label v-if="recruitIds.size && view === 'matrix'" for="roster-show-recruits" class="flex items-center gap-1.5 text-compact text-muted-foreground">
                <Checkbox id="roster-show-recruits" v-model="showRecruits" data-testid="show-recruits" />
                Show New Recruits
            </label>
            <DropdownMenu v-if="scopeOptions.length" v-model:open="scopeMenuOpen">
                <DropdownMenuTrigger as-child>
                    <Button data-testid="roster-scope" :aria-label="`Unit: ${pickerLabel}. Change unit`">
                        <span class="max-w-72 truncate max-sm:max-w-[calc(100vw-7.5rem)]">{{ pickerLabel }}</span>
                        <PhCaretDown class="size-3.5 text-muted-foreground" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="max-h-[min(28rem,calc(100dvh-6rem))] w-72 overflow-y-auto" data-testid="roster-scope-menu">
                    <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Show the roster for</DropdownMenuLabel>
                    <DropdownMenuItem v-for="option in scopeOptions" :key="option.id" as-child>
                        <Link
                            :href="unitHref(option.id)"
                            class="gap-2"
                            :style="{ paddingLeft: `${0.5 + Math.min(option.depth - scopeOptions[0].depth, 4) * 0.75}rem` }"
                            :aria-current="option.id === unit?.id ? 'true' : undefined"
                            :class="option.id === unit?.id && 'bg-accent'"
                            :data-testid="`scope-option-${option.id}`"
                        >
                            <span class="font-medium">{{ shownCallsign(option.callsign) ?? option.name }}</span>
                            <Guidon :design="option.guidon" :height="12" />
                            <span class="truncate text-muted-foreground">{{ option.name }}</span>
                            <PhCheck v-if="option.id === unit?.id" class="ml-auto" aria-label="Current unit" />
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <!-- Less used actions, as the picked grid has none beside the picker: the sync, the Admin view, and the
                 order of battle's folding, way up and New Recruits switch. -->
            <DropdownMenu v-if="unit">
                <DropdownMenuTrigger as-child>
                    <Button size="icon" aria-label="More roster actions" data-testid="roster-more"><PhDotsThree weight="bold" /></Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-60" data-testid="roster-more-menu">
                    <template v-if="can.sync || can.syncUnit">
                        <DropdownMenuItem v-if="viewAs" disabled :title="`Read-only while viewing as ${viewAsSubject}`" data-testid="roster-sync-now">
                            <PhLockSimple />{{ can.sync ? "Sync now" : "Sync this unit" }}
                        </DropdownMenuItem>
                        <DropdownMenuItem v-else :disabled="syncing" data-testid="roster-sync-now" @select="syncNow">
                            <PhArrowsClockwise :class="syncing && 'motion-safe:animate-spin'" />{{ syncing ? "Starting sync" : can.sync ? "Sync now" : "Sync this unit" }}
                        </DropdownMenuItem>
                    </template>
                    <DropdownMenuItem v-if="can.admin" data-testid="view-admin" @select="view = 'admin'"><PhSliders />Admin</DropdownMenuItem>
                    <template v-if="view === 'orbat'">
                        <DropdownMenuSeparator v-if="can.sync || can.syncUnit || can.admin" />
                        <DropdownMenuItem :disabled="!orbat?.canFold" data-testid="expand-all" @select="orbat?.expandAll()"><PhArrowsOutLineVertical />Expand all</DropdownMenuItem>
                        <DropdownMenuItem :disabled="!orbat?.canFold" data-testid="collapse-all" @select="orbat?.collapseAll()"><PhArrowsInLineVertical />Collapse all</DropdownMenuItem>
                        <DropdownMenuCheckboxItem v-if="recruitIds.size" v-model="showRecruits" data-testid="show-recruits-menu" @select.prevent>Show New Recruits</DropdownMenuCheckboxItem>
                        <DropdownMenuItem v-if="parentCrumb" as-child>
                            <Link :href="unitHref(parentCrumb.id)" data-testid="roster-up"><PhCaretRight class="rotate-180" />Return to {{ parentCrumb.name ?? parentCrumb.callsign }}</Link>
                        </DropdownMenuItem>
                    </template>
                    <DropdownMenuSeparator v-if="can.sync || can.syncUnit || can.admin || view === 'orbat'" />
                    <DropdownMenuItem as-child>
                        <a :href="`/roster/${unit.id}/export`" download data-testid="roster-export"><PhDownloadSimple />Download CSV</a>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </template>

        <template v-if="hasNotice" #notice>
            <NoticeStack>
                <Notice v-if="sync.stale" tone="warning" :title="sync.lastSuccessAt ? `Showing the roster from ${clock(sync.lastSuccessAt)}` : 'The roster has never synced'" data-testid="roster-stale">
                    <template v-if="sync.lastAttempt"
                        >The last sync, {{ clock(sync.lastAttempt.at) }}, {{ sync.lastAttempt.status === "partial" ? "skipped some rows" : "failed" }}.</template
                    >
                    <template v-else>No sync has succeeded recently.</template>
                    Changes on the forum since then are not here yet.
                    <template v-if="can.sync" #action>
                        <Button size="sm" as-child><Link href="/settings/roster-sync" data-testid="roster-see-runs">See sync runs</Link></Button>
                    </template>
                </Notice>
                <Notice v-if="loaNotice === 'stale'" tone="warning" :title="`LOAs shown as of ${forumDateTime(loaSync.lastSyncedAt)}Z`" data-testid="loa-stale">
                    The latest LOA sync {{ loaSync.latestStatus && loaSync.latestStatus !== "success" ? "did not succeed" : "is overdue" }}. A leave posted since then is not
                    shown yet, so On LOA and at risk may be out of date.
                    <template v-if="can.sync" #action>
                        <Button size="sm" as-child><Link href="/settings/roster-sync?tab=loa" data-testid="loa-see-sync">See LOA sync</Link></Button>
                    </template>
                </Notice>
                <Notice v-else-if="loaNotice === 'never'" tone="info" title="LOAs have never been read from the forum" data-testid="loa-never">
                    Nobody shows as on leave until the first LOA sync, so a trooper on leave may still be flagged at risk.
                    <template v-if="can.sync" #action>
                        <Button size="sm" as-child><Link href="/settings/roster-sync?tab=loa" data-testid="loa-see-sync">See LOA sync</Link></Button>
                    </template>
                </Notice>
                <MissingIdentities v-if="showsIdentities" tone="warning" :groups="identityGroups" :own="false" />
                <MissingPracticeSlots v-if="sectionsWithoutSlot.length" tone="critical" :sections="sectionsWithoutSlot" :own="false" />
                <MissingCallsigns v-if="missingCallsigns.length" :groups="missingCallsigns" />
            </NoticeStack>
        </template>

        <template v-if="unit" #tabs>
            <Tabs v-model="view">
                <TabsList aria-label="Roster view">
                    <TabsTrigger value="orbat" data-testid="view-orbat">Order of battle</TabsTrigger>
                    <TabsTrigger value="matrix" data-testid="view-matrix">Attendance</TabsTrigger>
                    <TabsTrigger value="strength" data-testid="view-strength">Strength</TabsTrigger>
                </TabsList>
            </Tabs>
        </template>
    </PageHeader>

    <div class="space-y-4">
        <section v-if="!unit" class="rounded-md border border-border bg-card py-14">
            <EmptyState :icon="PhUsersThree" title="No roster in your scope yet">
                The roster shows the unit your milpac billet commands, or a unit an Admin granted you. Neither applies to your
                account yet. If that is wrong, ask an Admin.
            </EmptyState>
        </section>

        <template v-else>
            <!-- The Strength tab has no toolbar, so its way back sits above the charts. -->
            <Button v-if="view === 'strength' && parentCrumb" variant="secondary" size="sm" as-child class="w-fit">
                <Link :href="unitHref(parentCrumb.id)" data-testid="roster-up"
                    ><PhCaretRight class="rotate-180" aria-hidden="true" />Return to {{ shownCallsign(parentCrumb.callsign) ?? parentCrumb.name }}</Link
                >
            </Button>
            <section v-if="view === 'admin'" class="grid gap-3" data-testid="roster-admin">
                <div v-if="can.editGuidon" class="flex items-center gap-3 rounded-md border border-border bg-card p-4">
                    <h2 class="text-section leading-6 font-semibold">Guidon</h2>
                    <Guidon v-if="unit.guidon" :design="unit.guidon" :height="16" />
                    <Button size="sm" variant="secondary" class="ml-auto" data-testid="roster-guidon" @click="guidonOpen = true"><PhFlag />Edit guidon</Button>
                </div>
                <PatchPanel v-if="can.editPatch && patch" :patch="patch" :unit-id="unit.id" />
                <AirframeListPanel v-if="airframes" :airframes="airframes" :unit-id="unit.id" />
                <AccountabilityPanel v-if="accountability" :accountability="accountability" :unit-id="unit.id" />
                <template v-for="group in [{ key: 'platoons', title: 'Platoon HQ' }, { key: 'sections', title: 'Sections' }]" :key="group.key">
                    <div v-if="accountabilityUnits?.[group.key]?.length" class="rounded-md border border-border bg-card p-4" :data-testid="`accountability-${group.key}`">
                        <h2 class="text-section leading-6 font-semibold">{{ group.title }}</h2>
                        <div v-for="child in accountabilityUnits[group.key]" :key="child.unitId" class="mt-2 border-t border-border pt-2" :data-testid="`accountability-unit-${child.unitId}`">
                            <button
                                type="button"
                                class="flex items-center gap-1.5 rounded-sm text-body outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                :aria-expanded="openAccountability.has(child.unitId)"
                                :aria-controls="`accountability-body-${child.unitId}`"
                                data-testid="accountability-toggle"
                                @click="toggleAccountability(child.unitId)"
                            >
                                <PhCaretRight class="size-3.5 text-muted-foreground transition-transform" :class="{ 'rotate-90': openAccountability.has(child.unitId) }" weight="bold" aria-hidden="true" />
                                {{ child.label }}
                            </button>
                            <div v-show="openAccountability.has(child.unitId)" :id="`accountability-body-${child.unitId}`" class="mt-2 pl-5">
                                <AccountabilityPanel :accountability="child" :unit-id="child.unitId" nested />
                            </div>
                        </div>
                    </div>
                </template>
            </section>
            <StrengthView v-else-if="view === 'strength'" :unit="unit" :trends="strengthTrends" :loading="strengthLoading" @range="loadStrength" />
            <template v-else-if="view === 'orbat'">
                <SavedViews v-model="savedView" :views="savedViews" param="show" label="Roster views" class="mb-3" />
                <UnplacedView v-if="savedView === 'unplaced' && unplaced" :unplaced="unplaced" />
                <section v-else-if="!strength && !troopers.length" class="rounded-md border border-border bg-card py-14">
                    <EmptyState :icon="PhUsersThree" :title="`No troopers in ${shownCallsign(unit.callsign) ?? unit.name} yet`">
                        Troopers appear here once milpac places them in a section of this unit and the roster syncs.
                        <template v-if="sync.lastSuccessAt">The last sync, {{ clock(sync.lastSuccessAt) }}, placed nobody here.</template>
                        <template v-if="can.sync">Check the section mapping in Org structure, then sync.</template>
                    </EmptyState>
                </section>
                <OrbatView
                    v-else
                    ref="orbat"
                    v-model:query="query"
                    :units="shownUnits"
                    :troopers="shownTroopers"
                    :weeks="weeks"
                    :current-week="currentWeek"
                    :loading="navigating"
                    :preset="savedView"
                    :links="links"
                    @open="openTrooper"
                />
            </template>
            <section v-else-if="!strength && !troopers.length" class="rounded-md border border-border bg-card py-14">
                <EmptyState :icon="PhUsersThree" :title="`No troopers in ${shownCallsign(unit.callsign) ?? unit.name} yet`">
                    Troopers appear here once milpac places them in a section of this unit and the roster syncs.
                    <template v-if="sync.lastSuccessAt">The last sync, {{ clock(sync.lastSuccessAt) }}, placed nobody here.</template>
                    <template v-if="can.sync">Check the section mapping in Org structure, then sync.</template>
                </EmptyState>
            </section>
            <MatrixView
                v-else
                v-model:query="query"
                v-model:filter="filter"
                :units="shownUnits"
                :troopers="shownTroopers"
                :weeks="weeks"
                :current-week="currentWeek"
                :loading="navigating"
                :loa-sync="loaSync"
                @open="openTrooper"
            >
                <!-- The way back up to the unit above waits in the attendance view's More menu, as the story has no toolbar. -->
                <template v-if="parentCrumb" #more>
                    <DropdownMenuItem as-child>
                        <Link :href="unitHref(parentCrumb.id)" data-testid="roster-up"
                            ><PhCaretRight class="rotate-180" aria-hidden="true" />Return to {{ shownCallsign(parentCrumb.callsign) ?? parentCrumb.name }}</Link
                        >
                    </DropdownMenuItem>
                </template>
            </MatrixView>

            <PresenceMinimumPanel v-if="presenceMinimum" :minimum="presenceMinimum" :unit-id="unit.id" />
            <!-- Not in the picked attendance story: folded under one quiet line, opened on demand. -->
            <template v-if="guests">
                <button
                    v-if="view === 'matrix'"
                    type="button"
                    class="inline-flex items-center gap-1 text-compact text-muted-foreground hover:text-foreground"
                    :aria-expanded="guestsOpen"
                    aria-controls="roster-guests"
                    data-testid="practice-guests-toggle"
                    @click="guestsOpen = !guestsOpen"
                >
                    <component :is="guestsOpen ? PhCaretDown : PhCaretRight" class="size-3.5" aria-hidden="true" />Guests at our practices
                    <span class="tabular-nums">{{ guests.rows.length }}</span>
                </button>
                <PracticeGuestsPanel v-show="view !== 'matrix' || guestsOpen" id="roster-guests" :guests="guests" :unit-label="shownCallsign(unit.callsign) ?? unit.name" />
            </template>

            <!-- On the Attendance tab the header names the leave source; the note stays for the older weeks still being read. -->
            <LoaSyncNote v-if="loaSync && (view !== 'matrix' || loaSync.backfilling)" :sync="loaSync" />
        </template>
    </div>

    <Dialog v-if="can.editGuidon" v-model:open="guidonOpen">
        <DialogContent class="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-md">
            <DialogTitle>Guidon of {{ shownCallsign(unit.callsign) ?? unit.name }}</DialogTitle>
            <DialogDescription>Pick a format, the colors and the text, then save. The saved guidon shows next to the unit in the portal.</DialogDescription>
            <GuidonGenerator :unit="unit" @saved="guidonOpen = false" />
        </DialogContent>
    </Dialog>

</template>
