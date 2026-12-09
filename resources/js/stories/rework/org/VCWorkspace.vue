<script setup>
import { computed } from 'vue';
import { PhArrowRight, PhCaretDown, PhCaretRight, PhCloudArrowDown, PhMagnifyingGlass, PhPencilSimple, PhTray } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import MoveDialog from './MoveDialog.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select } from '../foundation/foundation.js';
import { battalion, hasChildren, hidden, move, platoon, staff, units, unplaced, visible, waiting } from './data.js';

// Org structure, variant C "Workspace": the trees as an explorer on the left, with an inbox pinned above them for what
// waits on an Admin, and the selected unit on the right as lines, each edited in place. A move happens on the unit's
// own Parent line, with what changes shown under it before saving.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'tree', 'battalion', 'billets', 'move', 'first-run'].includes(value) },
    // The move inline on the unit's Under line, or as variant A's dialog over the page (the picked one).
    moveDialog: { type: Boolean, default: false },
});
const inline = computed(() => props.screen === 'move' && !props.moveDialog);

const empty = computed(() => props.screen === 'first-run');
const selectedId = computed(() => ({ tree: 4, move: 7, battalion: 2 })[props.screen] ?? null);
const inbox = computed(() => props.screen === 'billets' || props.screen === 'overview');
const lineRows = visible(units);
const staffRows = visible(staff);
const section = units[6];
</script>

<template>
    <AppShell active="org" :crumbs="['Administration', 'Org structure']" title="Org structure">
        <template #description>{{ empty ? 'Nothing imported yet.' : `${units[0].count} troopers in ${units.length + staff.length} units shown · ${hidden.empty + hidden.inactive} hidden` }}</template>
        <template #actions><FButton><PhCloudArrowDown class="size-4" aria-hidden="true" />Import from Cav roster</FButton></template>

        <div class="grid grid-cols-[340px_minmax(0,1fr)] items-start gap-5">
            <!-- The explorer -->
            <nav :class="[panel, 'overflow-hidden']" aria-label="Units">
                <div class="border-b border-border p-2"><label class="flex h-8 items-center gap-2 rounded-md border border-input bg-background px-2.5 text-muted-foreground"><PhMagnifyingGlass class="size-4" aria-hidden="true" /><span class="sr-only">Find a unit</span><input class="min-w-0 flex-1 bg-transparent outline-none placeholder:text-muted-foreground" placeholder="Find a unit" /></label></div>
                <a v-if="!empty" href="#" class="relative flex items-center gap-2.5 border-b border-border px-3 py-2.5 hover:bg-muted/50" :class="inbox ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''">
                    <PhTray class="size-4 text-muted-foreground" aria-hidden="true" /><span class="flex-1 font-medium">Needs a look</span><span class="rounded-full bg-warning/15 px-2 text-[12px] font-semibold text-warning tabular-nums">{{ waiting.length + unplaced }}</span>
                </a>
                <template v-if="!empty">
                    <template v-for="group in [{ label: 'Chain of command', rows: lineRows, all: units }, { label: 'Regimental staff', rows: staffRows, all: staff }]" :key="group.label">
                        <p class="bg-muted/60 px-3 py-1 text-[12px] font-semibold text-muted-foreground">{{ group.label }}</p>
                        <ul class="py-1">
                            <li v-for="unit in group.rows" :key="unit.id">
                                <a href="#" class="flex h-8 items-center gap-1.5 pr-3 text-[13px] hover:bg-muted/60" :class="unit.id === selectedId ? 'bg-primary/10 font-semibold' : ''" :style="{ paddingLeft: `${8 + unit.depth * 16}px` }" :aria-current="unit.id === selectedId ? 'page' : undefined">
                                    <component :is="unit.collapsed ? PhCaretRight : PhCaretDown" v-if="hasChildren(group.all, unit)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span v-else class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span class="truncate">{{ unit.name }}</span>
                                    <span v-if="unit.leadVacant" class="size-1.5 shrink-0 rounded-full bg-warning" aria-label="No lead" />
                                    <span class="ml-auto font-mono text-[11px] text-muted-foreground">{{ unit.callsign !== unit.name ? unit.callsign : '' }}</span>
                                </a>
                            </li>
                        </ul>
                    </template>
                </template>
                <p v-else class="px-3 py-6 text-center text-[13px] text-muted-foreground">No units yet</p>
                <p class="border-t border-border px-3 py-2 text-[12px] text-muted-foreground">Hidden: {{ hidden.empty }} empty, {{ hidden.inactive }} inactive, New Recruits. <a href="#" class="underline underline-offset-2">Show</a></p>
            </nav>

            <!-- First run -->
            <section v-if="empty" :class="[panel, 'px-6 py-6']" aria-labelledby="c-import">
                <h2 id="c-import" class="text-[16px] font-semibold">Import the regiment</h2>
                <p class="mt-1 max-w-[560px] text-muted-foreground">Builds the units from regiment down to section from the Cav roster and maps each position to its unit. Running it again later only adds what is new and says what it could not read.</p>
                <FButton variant="primary" class="mt-4"><PhCloudArrowDown class="size-4" aria-hidden="true" />Import from Cav roster</FButton>
            </section>

            <!-- Needs a look -->
            <section v-else-if="inbox" :class="panel" aria-labelledby="c-inbox">
                <header class="border-b border-border px-6 py-4"><h2 id="c-inbox" class="text-[16px] font-semibold">Needs a look</h2><p class="text-[13px] text-muted-foreground">Billets that change where a trooper counts, and troopers the sync could not place.</p></header>
                <ul class="divide-y divide-border">
                    <li v-for="item in waiting" :key="item.id" class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-4 px-6 py-3.5">
                        <div>
                            <p class="flex items-center gap-2 font-medium">{{ item.title }}<FBadge :tone="item.kind === 'new' ? 'info' : 'warn'">{{ { renamed: 'Renamed', rule: 'Two units', new: 'Unplaced' }[item.kind] }}</FBadge></p>
                            <p class="text-[13px] text-muted-foreground">{{ item.detail }}</p>
                        </div>
                        <div class="flex gap-2"><FButton v-for="(action, index) in item.actions" :key="action" size="sm" :variant="index === 0 ? 'secondary' : 'ghost'">{{ action }}</FButton></div>
                    </li>
                    <li class="flex items-center justify-between gap-4 px-6 py-3.5">
                        <div><p class="font-medium">{{ unplaced }} troopers the roster sync could not place</p><p class="text-[13px] text-muted-foreground">Their Cav position names no section the portal knows.</p></div>
                        <a href="#" class="flex items-center gap-1 text-[13px] underline underline-offset-2">Place them on Roster sync<PhArrowRight class="size-3.5" aria-hidden="true" /></a>
                    </li>
                </ul>
            </section>

            <!-- A unit -->
            <section v-else :class="panel" aria-labelledby="c-unit">
                <header class="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
                    <div>
                        <h2 id="c-unit" class="text-[18px] font-semibold">{{ screen === 'battalion' ? battalion.name : screen === 'move' ? section.name : platoon.name }} <span class="font-mono text-[12px] font-normal text-muted-foreground">{{ screen === 'battalion' ? battalion.callsign : screen === 'move' ? section.callsign : platoon.callsign }}</span></h2>
                        <p class="text-[13px] text-muted-foreground">{{ screen === 'battalion' ? `${battalion.count} troopers` : screen === 'move' ? `${section.count} troopers · led by ${section.lead}` : `${platoon.count} troopers · “${platoon.label}”` }}</p>
                    </div>
                    <span class="flex gap-2"><FButton size="sm">Add under it</FButton><FButton size="sm" variant="ghost">Deactivate</FButton></span>
                </header>

                <dl class="divide-y divide-border">
                    <!-- Parent, the line a move happens on -->
                    <div class="grid grid-cols-[150px_minmax(0,1fr)_auto] items-start gap-4 px-6 py-2.5" :class="inline ? 'bg-muted/50 py-4' : ''">
                        <dt class="pt-1 text-muted-foreground">Under</dt>
                        <dd v-if="inline">
                            <select :class="[select, 'max-w-[360px]']" aria-label="Move under"><option>{{ move.to }}</option></select>
                            <p class="mt-3 flex items-center gap-2"><span class="font-mono">{{ move.unit.callsign }}</span><PhArrowRight class="size-4 text-muted-foreground" aria-hidden="true" /><span class="font-mono font-semibold">{{ move.newCallsign }}</span></p>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-[13px]"><li v-for="line in move.outcome" :key="line">{{ line }}</li></ul>
                            <label class="mt-3 block max-w-[420px]"><span class="mb-1 block text-[13px] font-semibold">Reason</span><input :class="input" placeholder="Who asked for it" /></label>
                            <div class="mt-3 flex gap-2"><FButton size="sm" variant="primary" disabled>Move it</FButton><FButton size="sm" variant="ghost">Cancel</FButton></div>
                        </dd>
                        <dd v-else class="pt-1">{{ screen === 'battalion' ? battalion.parent : screen === 'move' ? move.from : platoon.parent }}</dd>
                        <dd v-if="!inline"><button type="button" class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted" aria-label="Move"><PhPencilSimple class="size-4" aria-hidden="true" /></button></dd>
                    </div>
                    <div v-for="line in screen === 'battalion' ? [['Lead', battalion.lead], ['Game', battalion.game]] : screen === 'move' ? [['Lead', section.lead], ['Game', 'Hell Let Loose, from 1st Battalion']] : [['Name', `${platoon.name} · nickname ${platoon.label}`], ['Lead', platoon.lead], ['Oversight', platoon.oversight], ['Game', `Hell Let Loose, from ${platoon.gameFrom}`]]" :key="line[0]" class="grid grid-cols-[150px_minmax(0,1fr)_auto] items-center gap-4 px-6 py-2.5">
                        <dt class="text-muted-foreground">{{ line[0] }}</dt><dd>{{ line[1] }}</dd>
                        <dd><button type="button" class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-muted" :aria-label="`Edit ${line[0]}`"><PhPencilSimple class="size-4" aria-hidden="true" /></button></dd>
                    </div>
                </dl>

                <!-- A battalion: accountability, edited in place -->
                <div v-if="screen === 'battalion'" class="border-t border-border px-6 py-4">
                    <h3 class="font-semibold">What counts for accountability</h3>
                    <p class="mb-2 text-[13px] text-muted-foreground">{{ battalion.accountabilitySource }}</p>
                    <div class="grid grid-cols-2 gap-x-6">
                        <label v-for="option in battalion.accountability" :key="option.key" class="flex items-start gap-2 py-1 text-[13px]"><input type="checkbox" class="mt-0.5 size-4" :checked="option.on" />{{ option.label }}</label>
                    </div>
                    <div class="mt-3 flex gap-2"><FButton size="sm" variant="primary">Save</FButton></div>
                </div>

                <!-- A platoon: its billets -->
                <div v-else-if="screen === 'tree'" class="border-t border-border px-6 py-4">
                    <div class="mb-2 flex items-center justify-between"><h3 class="font-semibold">Billets</h3><FButton size="sm" variant="link">Place a billet here</FButton></div>
                    <table class="w-full text-[14px]">
                        <tbody>
                            <tr v-for="billet in platoon.billets" :key="billet.title" class="border-b border-border last:border-b-0">
                                <td class="py-2 font-medium">{{ billet.title }}</td>
                                <td class="py-2 text-[13px] text-muted-foreground">{{ billet.why }}</td>
                                <td class="py-2 text-right text-[13px]"><a v-if="billet.renamed" href="#" class="text-warning underline underline-offset-2">Renamed: check</a><span v-else class="text-muted-foreground">{{ billet.holders }} holds it</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <MoveDialog v-if="screen === 'move' && moveDialog" />
    </AppShell>
</template>
