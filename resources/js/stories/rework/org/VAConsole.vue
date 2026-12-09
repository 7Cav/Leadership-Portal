<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCaretRight, PhCloudArrowDown, PhMagnifyingGlass, PhWarning, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import MoveDialog from './MoveDialog.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { select, table } from '../foundation/foundation.js';
import { battalion, hasChildren, hidden, platoon, staff, units, unplaced, visible, waiting } from './data.js';

// Org structure, variant A "Console": both trees as one tree-table (unit, lead, game, troopers) under Units and
// Placement changes tabs, with one line above it for what waits on an Admin. The selected unit opens in a flyout:
// its command, game and billets, and the actions on it. Billets that wait open in the same flyout; a move is a dialog
// that says what changes before anything does.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'tree', 'battalion', 'billets', 'move', 'first-run'].includes(value) },
});

const empty = computed(() => props.screen === 'first-run');
const selectedId = computed(() => ({ tree: 4, move: 7, battalion: 2 })[props.screen] ?? null);
const flyout = computed(() => (props.screen === 'tree' ? 'unit' : props.screen === 'battalion' ? 'battalion' : props.screen === 'billets' ? 'billets' : null));
const lineRows = visible(units);
const staffRows = visible(staff);
</script>

<template>
    <AppShell active="org" :crumbs="['Administration', 'Org structure']" title="Org structure" description="The chain of command and the regimental staff. Rosters, roll calls and reports roll up along it." :aside-width="flyout ? 400 : 0">
        <template #actions><FButton><PhCloudArrowDown class="size-4" aria-hidden="true" />Import from Cav roster</FButton><FButton v-if="!empty" variant="primary">Add a unit</FButton></template>

        <div class="mb-4 flex items-center gap-1 border-b border-border" role="tablist">
            <button v-for="tab in ['Units', 'Placement changes']" :key="tab" type="button" role="tab" :aria-selected="tab === 'Units'" class="-mb-px h-9 border-b-2 px-3" :class="tab === 'Units' ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">{{ tab }}</button>
        </div>

        <!-- First run -->
        <div v-if="empty" class="rounded-md border border-dashed border-border px-6 py-14 text-center">
            <p class="font-semibold">No units yet</p>
            <p class="mx-auto mt-1 max-w-[460px] text-muted-foreground">Import the regiment from the Cav roster: it builds the units from regiment down to section and maps each position to its unit. Run it again later and it only adds what is new.</p>
            <FButton variant="primary" class="mt-4"><PhCloudArrowDown class="size-4" aria-hidden="true" />Import from Cav roster</FButton>
        </div>

        <template v-else>
            <!-- What waits on an Admin: one line, each part opening its list -->
            <p class="mb-3 flex items-center gap-2 text-[13px]">
                <PhWarning class="size-4 text-warning" weight="fill" aria-hidden="true" />
                <a href="#" class="font-medium underline underline-offset-2">{{ waiting.length }} billets need a look</a>
                <span class="text-muted-foreground">·</span>
                <a href="#" class="underline underline-offset-2">{{ unplaced }} troopers the sync could not place</a><span class="text-muted-foreground">on Roster sync</span>
            </p>

            <div class="mb-3 flex items-center gap-4 overflow-hidden">
                <label class="flex h-8 w-[240px] shrink-0 items-center gap-2 rounded-md border border-input bg-card px-2.5 text-muted-foreground"><PhMagnifyingGlass class="size-4" aria-hidden="true" /><span class="sr-only">Find a unit</span><input class="min-w-0 flex-1 bg-transparent outline-none placeholder:text-muted-foreground" placeholder="Find a unit or callsign" /></label>
                <span class="text-[13px] whitespace-nowrap text-muted-foreground">Also show</span>
                <label v-for="item in [['Empty units', hidden.empty], ['Inactive', hidden.inactive], ['New Recruits', hidden.recruits]]" :key="item[0]" class="flex items-center gap-1.5 text-[13px] whitespace-nowrap"><input type="checkbox" class="size-4" />{{ item[0] }} <span class="text-muted-foreground">{{ item[1] }}</span></label>
            </div>

            <div :class="table.wrap">
                <table :class="table.table">
                    <thead>
                        <tr :class="table.headRow">
                            <th :class="table.th" scope="col">Unit</th>
                            <th v-if="!flyout" :class="[table.th, 'w-[200px]']" scope="col">Lead</th>
                            <th :class="[table.th, 'w-[72px]']" scope="col">Game</th>
                            <th :class="[table.th, 'w-[88px] text-right']" scope="col">Troopers</th>
                        </tr>
                    </thead>
                    <tbody v-for="group in [{ label: 'Chain of command', rows: lineRows, all: units }, { label: 'Regimental staff', rows: staffRows, all: staff }]" :key="group.label">
                        <tr><th scope="rowgroup" colspan="4" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-[12px] font-semibold">{{ group.label }}</th></tr>
                        <tr v-for="unit in group.rows" :key="unit.id" class="h-10 border-b border-border last:border-b-0 hover:bg-muted/50" :class="unit.id === selectedId ? 'bg-primary/8 shadow-[inset_3px_0_0_var(--primary)]' : ''" :aria-selected="unit.id === selectedId">
                            <td class="px-4">
                                <span class="flex items-center gap-1.5" :style="{ paddingLeft: `${unit.depth * 20}px` }">
                                    <component :is="unit.collapsed ? PhCaretRight : PhCaretDown" v-if="hasChildren(group.all, unit)" class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                    <span v-else class="size-3.5" aria-hidden="true" />
                                    <span :class="unit.id === selectedId ? 'font-semibold' : ''">{{ unit.name }}</span>
                                    <span v-if="unit.callsign && unit.callsign !== unit.name" class="font-mono text-[11px] text-muted-foreground">{{ unit.callsign }}</span>
                                    <span v-if="unit.label" class="text-[12px] text-muted-foreground">“{{ unit.label }}”</span>
                                </span>
                            </td>
                            <td v-if="!flyout" class="px-4 text-[13px]">
                                <span v-if="unit.leadVacant" class="text-warning">{{ unit.leadVacant }}</span>
                                <template v-else>{{ unit.lead }}<span v-if="unit.actingLead" class="text-muted-foreground"> · acting</span></template>
                            </td>
                            <td class="px-4 font-mono text-[11px] font-semibold text-muted-foreground">{{ unit.gameSet ? unit.game : '' }}</td>
                            <td class="px-4 text-right text-[13px] tabular-nums">{{ unit.count }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- Moving a unit: a dialog that says what changes -->
        <MoveDialog v-if="screen === 'move'" />

        <template #aside>
            <!-- A unit -->
            <div v-if="flyout === 'unit' || flyout === 'battalion'" class="flex h-full flex-col">
                <header class="border-b border-border px-5 py-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-[16px] font-semibold">{{ flyout === 'unit' ? platoon.name : battalion.name }} <span class="font-mono text-[12px] font-normal text-muted-foreground">{{ flyout === 'unit' ? platoon.callsign : battalion.callsign }}</span></h2>
                            <p class="text-muted-foreground">{{ flyout === 'unit' ? `${platoon.parent} · “${platoon.label}”` : battalion.parent }}</p>
                        </div>
                        <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                    </div>
                    <div class="mt-3 flex gap-2"><FButton size="sm">Rename</FButton><FButton size="sm">Move</FButton><FButton size="sm">Add under it</FButton><FButton size="sm" variant="ghost">Deactivate</FButton></div>
                </header>
                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
                    <dl class="grid grid-cols-[96px_minmax(0,1fr)] gap-x-3 gap-y-2">
                        <dt class="text-muted-foreground">Lead</dt><dd>{{ flyout === 'unit' ? platoon.lead : battalion.lead }}</dd>
                        <template v-if="flyout === 'unit'"><dt class="text-muted-foreground">Oversight</dt><dd>{{ platoon.oversight }}</dd></template>
                        <dt class="text-muted-foreground">Troopers</dt><dd>{{ flyout === 'unit' ? platoon.count : battalion.count }}</dd>
                        <template v-if="flyout === 'unit'"><dt class="text-muted-foreground">Game</dt><dd>Hell Let Loose<span class="block text-[12px] text-muted-foreground">Set on {{ platoon.gameFrom }}</span></dd></template>
                    </dl>

                    <section v-if="flyout === 'unit'" aria-labelledby="a-billets">
                        <h3 id="a-billets" class="mb-1.5 font-semibold">Billets</h3>
                        <ul class="divide-y divide-border rounded-md border border-border">
                            <li v-for="billet in platoon.billets" :key="billet.title" class="px-3 py-2">
                                <p class="flex items-center justify-between gap-2"><span class="font-medium">{{ billet.title }}</span><span class="text-[12px] text-muted-foreground">{{ billet.holders }} holds it</span></p>
                                <p class="text-[12px] text-muted-foreground">{{ billet.why }}</p>
                                <p v-if="billet.renamed" class="mt-0.5 text-[12px] text-warning">The Cav renamed it {{ billet.renamed }}. <a href="#" class="underline underline-offset-2">Check it</a></p>
                            </li>
                        </ul>
                        <FButton size="sm" variant="link" class="mt-1">Place a billet here</FButton>
                    </section>

                    <template v-else>
                        <label class="block">
                            <span class="mb-1.5 block font-semibold">Game</span>
                            <select :class="select"><option>{{ battalion.game }}</option></select>
                            <span class="mt-1 block text-[12px] text-muted-foreground">{{ battalion.under }}.</span>
                        </label>
                        <fieldset>
                            <legend class="font-semibold">What counts for accountability</legend>
                            <p class="mb-2 text-[12px] text-muted-foreground">{{ battalion.accountabilitySource }}</p>
                            <label v-for="option in battalion.accountability" :key="option.key" class="flex items-start gap-2 py-1"><input type="checkbox" class="mt-0.5 size-4" :checked="option.on" /><span>{{ option.label }}</span></label>
                        </fieldset>
                        <div class="flex gap-2 border-t border-border pt-4"><FButton variant="primary">Save</FButton><FButton variant="ghost">Cancel</FButton></div>
                    </template>
                </div>
            </div>

            <!-- Billets that wait -->
            <div v-else-if="flyout === 'billets'" class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div><h2 class="text-[16px] font-semibold">Billets that need a look</h2><p class="text-muted-foreground">{{ waiting.length }} waiting</p></div>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <ul class="flex-1 divide-y divide-border overflow-y-auto">
                    <li v-for="item in waiting" :key="item.id" class="px-5 py-4">
                        <p class="flex items-center justify-between gap-2"><span class="font-semibold">{{ item.title }}</span><FBadge :tone="item.kind === 'new' ? 'info' : 'warn'">{{ { renamed: 'Renamed', rule: 'Two units', new: 'Unplaced' }[item.kind] }}</FBadge></p>
                        <p class="mt-0.5 text-[13px] text-muted-foreground">{{ item.detail }}</p>
                        <div class="mt-2 flex flex-wrap gap-2"><FButton v-for="(action, index) in item.actions" :key="action" size="sm" :variant="index === 0 ? 'secondary' : 'ghost'">{{ action }}</FButton></div>
                    </li>
                </ul>
            </div>
        </template>
    </AppShell>
</template>
