<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhCaretDown, PhCaretRight, PhCheck, PhFlag, PhSliders } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import EmptyState from '@/components/EmptyState.vue';
import Guidon from '@/components/Guidon.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import AccountabilityPanel from '@/components/roster/AccountabilityPanel.vue';
import AirframeListPanel from '@/components/roster/AirframeListPanel.vue';
import GuidonGenerator from '@/components/roster/GuidonGenerator.vue';
import PatchPanel from '@/components/roster/PatchPanel.vue';
import PresenceMinimumPanel from '@/components/roster/PresenceMinimumPanel.vue';
import UnitArmsPanel from '@/components/roster/UnitArmsPanel.vue';
import FireteamPolicyPanel from '@/components/settings/FireteamPolicyPanel.vue';
import UnitSettingsOverview from '@/components/settings/UnitSettingsOverview.vue';
import { shownCallsign } from '@/lib/callsign';

// Unit settings (18DEC26): every setting a unit's leadership changes, on one page the sidebar links to. Three tabs, as
// the picked mockup (option A): Make-ups and attendance, Roll call, Unit look. A tab with nothing for this unit and
// viewer is left out. Beside the tab, a card lists every setting of the unit at a glance and opens its tab. The unit picker lists the units the viewer may change something on. Each panel saves through
// its own route and says when the viewer may only read it.
const props = defineProps({
    // `{ id, type, kind, name, callsign, label, guidon }`, or null when the viewer has no unit to show.
    unit: { type: Object, default: null },
    // The picker: `[{ id, type, name, callsign, guidon, depth }]`, depth-first.
    options: { type: Array, required: true },
    // `{ accountability, accountabilityUnits: { platoons, sections }, presenceMinimum, fireteamPolicy, arms, airframes, patch }`.
    settings: { type: Object, default: null },
    // `{ editGuidon, editPatch }`
    can: { type: Object, required: true },
});

const page = usePage();
const name = (unit) => shownCallsign(unit?.callsign) ?? unit?.name;

const s = computed(() => props.settings ?? {});
const children = computed(() => [
    { key: 'platoons', title: 'Platoon HQ', units: s.value.accountabilityUnits?.platoons ?? [] },
    { key: 'sections', title: 'Sections', units: s.value.accountabilityUnits?.sections ?? [] },
].filter((group) => group.units.length));

const TABS = [
    { value: 'attendance', label: 'Make-ups and attendance' },
    { value: 'rollcall', label: 'Roll call' },
    { value: 'look', label: 'Unit look' },
];
const has = computed(() => ({
    attendance: Boolean(s.value.accountability || s.value.presenceMinimum || children.value.length),
    rollcall: Boolean(s.value.fireteamPolicy || s.value.arms || s.value.airframes),
    look: Boolean(props.can.editGuidon || (props.can.editPatch && s.value.patch)),
}));
const tabs = computed(() => TABS.filter((tab) => has.value[tab.value]));

const queryTab = () => new URL(page.url, 'http://localhost').searchParams.get('tab');
const tab = ref(queryTab());
const shownTab = computed(() => (tabs.value.some((t) => t.value === tab.value) ? tab.value : tabs.value[0]?.value));
watch(() => props.unit?.id, () => (tab.value = queryTab()));

// The tab lives in the URL so a link or a reload lands on it; a client-side replace, as it needs no new data.
function pick(value) {
    tab.value = value;
    const url = new URL(page.url, 'http://localhost');
    url.searchParams.set('tab', value);
    router.replace({ url: `${url.pathname}${url.search}`, preserveState: true, preserveScroll: true });
}

// The platoons and sections under the unit, each folded under its callsign.
const open = ref(new Set());
function toggle(id) {
    const next = new Set(open.value);
    next.has(id) ? next.delete(id) : next.add(id);
    open.value = next;
}

// A tick on what the unit flies or drives can show or hide its airframes list: the save answers it, kept here until the
// page's props change.
const airframesAfterArms = ref(undefined);
watch(() => props.settings, () => (airframesAfterArms.value = undefined));
const airframes = computed(() => (airframesAfterArms.value === undefined ? s.value.airframes : airframesAfterArms.value));

const guidonOpen = ref(false);

// After a panel saves, the side card reads the settings again so it shows what was just saved.
const refresh = () => router.reload({ only: ['settings', 'unit'], preserveScroll: true, preserveState: true });
const unitHref = (id) => `/unit-settings/${id}${shownTab.value ? `?tab=${shownTab.value}` : ''}`;
</script>

<template>
    <Head :title="unit ? `Unit settings ${name(unit)} · 7Cav Leadership Portal` : 'Unit settings · 7Cav Leadership Portal'" />

    <PageHeader :title="unit ? unit.name : 'Unit settings'">
        <template v-if="unit" #title-suffix>
            <Guidon v-if="unit.guidon" :design="unit.guidon" :height="20" class="ml-2.5 align-[-2px]" />
            <span v-if="unit.label" class="ml-2 align-middle text-body font-normal text-muted-foreground">· {{ unit.label }}</span>
        </template>
        <template v-if="unit" #meta>What counts, how roll call is set up and how {{ name(unit) }} looks, for its leadership.</template>
        <template v-if="options.length > 1" #actions>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button data-testid="unit-settings-picker">{{ name(unit) ?? 'Pick a unit' }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="max-h-[min(28rem,calc(100dvh-6rem))] w-72 overflow-y-auto">
                    <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Settings for</DropdownMenuLabel>
                    <DropdownMenuItem v-for="option in options" :key="option.id" as-child>
                        <Link
                            :href="unitHref(option.id)"
                            class="gap-2"
                            :style="{ paddingLeft: `${0.5 + Math.min(option.depth - options[0].depth, 4) * 0.75}rem` }"
                            :aria-current="option.id === unit?.id ? 'true' : undefined"
                            :data-testid="`unit-settings-option-${option.id}`"
                        >
                            <span class="font-medium">{{ name(option) }}</span>
                            <Guidon :design="option.guidon" :height="12" />
                            <span class="truncate text-muted-foreground">{{ option.name }}</span>
                            <PhCheck v-if="option.id === unit?.id" class="ml-auto" aria-label="Current unit" />
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </template>
        <template v-if="tabs.length" #tabs>
            <Tabs :model-value="shownTab" @update:model-value="pick">
                <TabsList aria-label="Unit settings">
                    <TabsTrigger v-for="t in tabs" :key="t.value" :value="t.value" :data-testid="`unit-settings-tab-${t.value}`">{{ t.label }}</TabsTrigger>
                </TabsList>
            </Tabs>
        </template>
    </PageHeader>

    <section v-if="!unit || !tabs.length" class="rounded-md border border-border bg-card py-14" data-testid="unit-settings-empty">
        <EmptyState :icon="PhSliders" :title="unit ? `Nothing to set for ${name(unit)}` : 'No unit to set up'">
            <template v-if="unit">Its settings are made on the unit above it, or by its leadership.</template>
            <template v-else>Unit settings are for a unit's leadership. If you lead a unit and see this, ask an Admin.</template>
        </EmptyState>
    </section>

    <div v-else class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]" data-testid="unit-settings">
        <div class="grid min-w-0 content-start gap-3">
            <template v-if="shownTab === 'attendance'">
                <AccountabilityPanel v-if="s.accountability" :key="`acc-${unit.id}`" :accountability="s.accountability" :unit-id="unit.id" @saved="refresh" />
                <p v-if="s.accountability && !s.accountability.canEdit" class="-mt-1 text-compact text-muted-foreground" data-testid="accountability-who">
                    {{ unit.type === 'battalion' ? 'Admins and Regimental HQ staff set this on Org structure.' : 'Set by the battalion\'s HQ staff, Regimental HQ staff or an Admin.' }}
                </p>
                <div v-for="group in children" :key="group.key" class="rounded-lg border border-border bg-card p-4" :data-testid="`accountability-${group.key}`">
                    <h2 class="font-semibold">{{ group.title }}</h2>
                    <div v-for="child in group.units" :key="child.unitId" class="mt-2 border-t border-border pt-2" :data-testid="`accountability-unit-${child.unitId}`">
                        <button
                            type="button"
                            class="flex items-center gap-1.5 rounded-sm text-body outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :aria-expanded="open.has(child.unitId)"
                            :aria-controls="`accountability-body-${child.unitId}`"
                            data-testid="accountability-toggle"
                            @click="toggle(child.unitId)"
                        >
                            <PhCaretRight class="size-3.5 text-muted-foreground transition-transform" :class="{ 'rotate-90': open.has(child.unitId) }" weight="bold" aria-hidden="true" />
                            {{ child.label }}
                            <span class="text-caption text-muted-foreground">· {{ child.source === 'own' ? 'own rules' : 'the default' }}</span>
                        </button>
                        <div v-show="open.has(child.unitId)" :id="`accountability-body-${child.unitId}`" class="mt-2 pl-5">
                            <AccountabilityPanel :accountability="child" :unit-id="child.unitId" nested @saved="refresh" />
                        </div>
                    </div>
                </div>
                <PresenceMinimumPanel v-if="s.presenceMinimum" :key="`min-${unit.id}`" :minimum="s.presenceMinimum" :unit-id="unit.id" @saved="refresh" />
            </template>

            <template v-else-if="shownTab === 'rollcall'">
                <FireteamPolicyPanel v-if="s.fireteamPolicy" :key="`ft-${unit.id}`" :policy="s.fireteamPolicy" @saved="refresh" />
                <UnitArmsPanel v-if="s.arms" :key="`arms-${unit.id}`" :arms="s.arms" :unit-id="unit.id" @saved="(data) => ((airframesAfterArms = data.airframes), refresh())" />
                <AirframeListPanel v-if="airframes" :key="`air-${unit.id}`" :airframes="airframes" :unit-id="unit.id" @saved="refresh" />
            </template>

            <template v-else-if="shownTab === 'look'">
                <section v-if="can.editGuidon" class="rounded-lg border border-border bg-card p-4" data-testid="unit-settings-guidon">
                    <div class="flex items-center gap-3">
                        <h2 class="flex items-center gap-2 font-semibold"><PhFlag class="size-4" aria-hidden="true" />Guidon</h2>
                        <Button size="sm" variant="secondary" class="ml-auto" data-testid="edit-guidon" @click="guidonOpen = true">{{ unit.guidon ? 'Edit guidon' : 'Make a guidon' }}</Button>
                    </div>
                    <p class="mt-1 text-body text-muted-foreground">Shows next to {{ name(unit) }} on the roster, the org page and the unit picker.</p>
                    <div class="mt-3 flex items-center justify-center rounded-md border border-dashed border-border bg-muted/40 py-6">
                        <Guidon v-if="unit.guidon" :design="unit.guidon" :height="56" />
                        <span v-else class="text-compact text-muted-foreground">No guidon yet.</span>
                    </div>
                </section>
                <PatchPanel v-if="can.editPatch && s.patch" :key="`patch-${unit.id}`" :patch="s.patch" :unit-id="unit.id" />
            </template>
        </div>
        <UnitSettingsOverview :unit="unit" :settings="s" :can="can" :tabs="tabs" :current="shownTab" @pick="pick" />
    </div>

    <Dialog v-if="unit && can.editGuidon" v-model:open="guidonOpen">
        <DialogContent class="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-md">
            <DialogTitle>Guidon of {{ name(unit) }}</DialogTitle>
            <DialogDescription>Pick a format, the colors and the text, then save. The saved guidon shows next to the unit in the portal.</DialogDescription>
            <GuidonGenerator :unit="unit" @saved="guidonOpen = false; refresh()" />
        </DialogContent>
    </Dialog>
</template>
