<script setup>
import { PhArrowRight, PhCaretRight, PhCloudArrowDown, PhWarningCircle } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select } from '../foundation/foundation.js';
import { battalion, hidden, importResult, move, platoon, staff, units, unplaced, visible, waiting } from './data.js';

// Org structure, variant B "Guided": the page opens on what needs an Admin (billets to sort, troopers to place, units
// with no lead), then the two trees as a plain outline. A unit is its own page that reads as sentences with its
// actions at the end; a move is a page that shows the designation before and after. Billets are sorted one at a time.
// A fresh portal is the import, then what to check after it.
defineProps({
    screen: { type: String, required: true, validator: (value) => ['overview', 'tree', 'battalion', 'billets', 'move', 'first-run'].includes(value) },
});

const lineRows = visible(units);
const staffRows = visible(staff);
const vacant = units.filter((unit) => unit.leadVacant);
</script>

<template>
    <!-- The outline: what needs an Admin, then both trees -->
    <AppShell v-if="screen === 'overview'" active="org" :crumbs="['Administration', 'Org structure']" title="Org structure" description="The chain of command and the regimental staff. Rosters, roll calls and reports roll up along it.">
        <template #actions><FButton><PhCloudArrowDown class="size-4" aria-hidden="true" />Import from Cav roster</FButton><FButton variant="primary">Add a unit</FButton></template>
        <div class="max-w-[860px] space-y-8">
            <section aria-labelledby="b-look">
                <h2 id="b-look" class="mb-2 text-[16px] font-semibold">Needs a look</h2>
                <ul :class="[panel, 'divide-y divide-border']">
                    <li class="flex items-center gap-3 px-4 py-3"><PhWarningCircle class="size-4 text-warning" weight="fill" aria-hidden="true" /><span class="flex-1">{{ waiting.length }} billets to sort: one renamed by the Cav, one in two units, one new and unplaced</span><a href="#" class="flex items-center gap-1 font-medium underline underline-offset-2">Sort them<PhArrowRight class="size-3.5" aria-hidden="true" /></a></li>
                    <li class="flex items-center gap-3 px-4 py-3"><PhWarningCircle class="size-4 text-warning" weight="fill" aria-hidden="true" /><span class="flex-1">{{ unplaced }} troopers the roster sync could not place in a section</span><a href="#" class="flex items-center gap-1 underline underline-offset-2">Roster sync<PhArrowRight class="size-3.5" aria-hidden="true" /></a></li>
                    <li v-for="unit in vacant" :key="unit.id" class="flex items-center gap-3 px-4 py-3"><PhWarningCircle class="size-4 text-muted-foreground" aria-hidden="true" /><span class="flex-1">{{ unit.name }}, {{ unit.callsign }} has no Platoon Leader</span><a href="#" class="underline underline-offset-2">Open</a></li>
                </ul>
            </section>
            <section v-for="group in [{ label: 'Chain of command', rows: lineRows }, { label: 'Regimental staff', rows: staffRows }]" :key="group.label" :aria-label="group.label">
                <h2 class="mb-2 text-[16px] font-semibold">{{ group.label }}</h2>
                <ul class="border-l border-border">
                    <li v-for="unit in group.rows" :key="unit.id" class="flex items-baseline gap-2 py-1" :style="{ paddingLeft: `${16 + unit.depth * 22}px` }">
                        <PhCaretRight v-if="unit.collapsed" class="-ml-4 size-3 self-center text-muted-foreground" aria-label="Has units under it" />
                        <a href="#" class="hover:underline" :class="unit.depth <= 1 ? 'font-semibold' : ''">{{ unit.name }}</a>
                        <span v-if="unit.callsign && unit.callsign !== unit.name" class="font-mono text-[11px] text-muted-foreground">{{ unit.callsign }}</span>
                        <span class="text-[13px] text-muted-foreground">{{ unit.leadVacant ? '' : unit.lead }}</span>
                        <span v-if="unit.leadVacant" class="text-[13px] text-warning">{{ unit.leadVacant }}</span>
                        <span class="ml-auto pr-2 text-[13px] tabular-nums text-muted-foreground">{{ unit.count }}</span>
                    </li>
                </ul>
            </section>
            <p class="text-[13px] text-muted-foreground">Not shown: {{ hidden.empty }} empty units, {{ hidden.inactive }} inactive, {{ hidden.recruits }} New Recruits. <a href="#" class="underline underline-offset-2">Show them</a></p>
        </div>
    </AppShell>

    <!-- A platoon's page -->
    <AppShell v-else-if="screen === 'tree'" active="org" :crumbs="['Administration', 'Org structure', '1-7', 'A/1-7', platoon.callsign]" :title="`${platoon.name}, ${platoon.parent}`">
        <template #description><span class="font-mono">{{ platoon.callsign }}</span> · “{{ platoon.label }}” · {{ platoon.count }} troopers</template>
        <div class="max-w-[720px] space-y-8">
            <section aria-labelledby="b-command">
                <h2 id="b-command" class="mb-2 text-[16px] font-semibold">Command</h2>
                <p>Led by <strong class="font-semibold">{{ platoon.lead }}</strong>, overseen by {{ platoon.oversight }}. It plays Hell Let Loose, set on {{ platoon.gameFrom }}.</p>
                <ul class="mt-3 grid grid-cols-3 gap-2">
                    <li v-for="unit in units.filter((item) => item.depth === 4 && [5, 6, 7].includes(item.id))" :key="unit.id" :class="[panel, 'px-3 py-2']"><a href="#" class="font-medium hover:underline">{{ unit.name }}</a><span class="block text-[12px] text-muted-foreground">{{ unit.lead }} · {{ unit.count }}</span></li>
                </ul>
            </section>
            <section aria-labelledby="b-billets">
                <h2 id="b-billets" class="mb-2 text-[16px] font-semibold">Billets that land here</h2>
                <ul :class="[panel, 'divide-y divide-border']">
                    <li v-for="billet in platoon.billets" :key="billet.title" class="flex items-center justify-between gap-4 px-4 py-2.5">
                        <span><span class="block font-medium">{{ billet.title }}</span><span class="block text-[12px] text-muted-foreground">{{ billet.why }}</span></span>
                        <a v-if="billet.renamed" href="#" class="text-[13px] text-warning underline underline-offset-2">Renamed {{ billet.renamed }}: check</a>
                        <span v-else class="text-[13px] text-muted-foreground">{{ billet.holders }} holds it</span>
                    </li>
                </ul>
            </section>
            <section aria-labelledby="b-change" class="border-t border-border pt-5">
                <h2 id="b-change" class="mb-2 text-[16px] font-semibold">Change this unit</h2>
                <div class="flex flex-wrap gap-2"><FButton>Rename or nickname</FButton><FButton>Move to another company</FButton><FButton>Add a section</FButton><FButton variant="ghost">Deactivate</FButton></div>
            </section>
        </div>
    </AppShell>

    <!-- A battalion's page -->
    <AppShell v-else-if="screen === 'battalion'" active="org" :crumbs="['Administration', 'Org structure', battalion.callsign]" :title="battalion.name">
        <template #description><span class="font-mono">{{ battalion.callsign }}</span> · led by {{ battalion.lead }} · {{ battalion.count }} troopers</template>
        <form class="max-w-[720px] space-y-8" @submit.prevent>
            <section aria-labelledby="b-game">
                <h2 id="b-game" class="text-[16px] font-semibold">The game it plays</h2>
                <p class="mb-2 text-[13px] text-muted-foreground">Every unit under it plays this game unless it has none set above it. {{ battalion.under }}.</p>
                <fieldset class="grid grid-cols-3 gap-2">
                    <legend class="sr-only">Game</legend>
                    <label v-for="game in battalion.games" :key="game" class="flex cursor-pointer items-center gap-2.5 rounded-md border border-border px-3 py-2.5 has-[:checked]:border-primary has-[:checked]:bg-primary/8"><input type="radio" name="b-game" class="size-4" :checked="game === battalion.game" />{{ game }}</label>
                </fieldset>
            </section>
            <section aria-labelledby="b-acc">
                <h2 id="b-acc" class="text-[16px] font-semibold">What counts for accountability</h2>
                <p class="mb-2 text-[13px] text-muted-foreground">A staff member who did one of these in the week met it. {{ battalion.accountabilitySource }}.</p>
                <ul :class="[panel, 'divide-y divide-border']">
                    <li v-for="option in battalion.accountability" :key="option.key"><label class="flex cursor-pointer items-center gap-3 px-4 py-2.5"><input type="checkbox" class="size-4" :checked="option.on" />{{ option.label }}</label></li>
                </ul>
            </section>
            <div class="flex gap-2 border-t border-border pt-5"><FButton variant="primary">Save changes</FButton><FButton variant="ghost">Cancel</FButton></div>
        </form>
    </AppShell>

    <!-- Sorting billets, one at a time -->
    <AppShell v-else-if="screen === 'billets'" active="org" :crumbs="['Administration', 'Org structure', 'Billets to sort']" title="Billets to sort">
        <template #description>2 of {{ waiting.length }}. Each one changes where a trooper counts.</template>
        <div class="max-w-[720px]">
            <ol class="mb-5 flex gap-2" aria-label="Progress">
                <li v-for="(item, index) in waiting" :key="item.id" class="h-1.5 flex-1 rounded-full" :class="index === 1 ? 'bg-primary' : index === 0 ? 'bg-success' : 'bg-muted'"><span class="sr-only">{{ item.title }}</span></li>
            </ol>
            <article :class="[panel, 'px-6 py-5']" aria-labelledby="b-item">
                <h2 id="b-item" class="text-[18px] font-semibold">{{ waiting[1].title }}</h2>
                <p class="mt-1">{{ waiting[1].detail }}</p>
                <fieldset class="mt-5 space-y-2">
                    <legend class="mb-2 font-semibold">Where should it count?</legend>
                    <label class="flex cursor-pointer items-start gap-3 rounded-md border border-border px-4 py-3 has-[:checked]:border-primary has-[:checked]:bg-primary/8"><input type="radio" name="b-keep" class="mt-0.5 size-4" checked /><span><span class="block font-medium">In S1 Personnel, as an Admin placed it</span><span class="block text-[13px] text-muted-foreground">Marked fine; nothing moves.</span></span></label>
                    <label class="flex cursor-pointer items-start gap-3 rounded-md border border-border px-4 py-3 has-[:checked]:border-primary has-[:checked]:bg-primary/8"><input type="radio" name="b-keep" class="mt-0.5 size-4" /><span><span class="block font-medium">In Alpha Company HQ, where the rule puts it</span><span class="block text-[13px] text-muted-foreground">The Admin placement is removed. SGT F. Lacroix moves on the next roster sync.</span></span></label>
                </fieldset>
                <div class="mt-5 flex items-center gap-2"><FButton variant="primary">Save and next<PhArrowRight class="size-4" aria-hidden="true" /></FButton><FButton variant="ghost">Skip for now</FButton></div>
            </article>
        </div>
    </AppShell>

    <!-- Moving a section -->
    <AppShell v-else-if="screen === 'move'" active="org" :crumbs="['Administration', 'Org structure', move.unit.callsign, 'Move']" :title="`Move ${move.unit.name}`">
        <template #description>Now under {{ move.from }}.</template>
        <form class="max-w-[720px] space-y-6" @submit.prevent>
            <label class="block max-w-[420px]"><span class="mb-1.5 block font-semibold">Move it under</span><select :class="select"><option>{{ move.to }}</option></select></label>
            <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-4">
                <div :class="[panel, 'px-4 py-3']"><p class="text-[12px] text-muted-foreground">Today</p><p class="font-mono text-[18px]">{{ move.unit.callsign }}</p><p class="text-[13px] text-muted-foreground">{{ move.unit.name }}, {{ move.from }}</p></div>
                <PhArrowRight class="size-5 text-muted-foreground" aria-hidden="true" />
                <div :class="[panel, 'border-primary px-4 py-3']"><p class="text-[12px] text-muted-foreground">After the move</p><p class="font-mono text-[18px] font-semibold">{{ move.newCallsign }}</p><p class="text-[13px] text-muted-foreground">{{ move.newName }}, {{ move.to }}</p></div>
            </div>
            <section aria-labelledby="b-what">
                <h2 id="b-what" class="mb-2 font-semibold">What changes</h2>
                <ul class="space-y-2"><li v-for="line in move.outcome" :key="line" class="flex gap-2.5"><PhCaretRight class="mt-1 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />{{ line }}</li></ul>
            </section>
            <label class="block max-w-[520px]"><span class="mb-1.5 block font-semibold">Reason</span><input :class="input" placeholder="Who asked for it" /><span class="mt-1 block text-[12px] text-muted-foreground">Written to the audit log with the move.</span></label>
            <div class="flex gap-2 border-t border-border pt-5"><FButton variant="primary" disabled>Move {{ move.unit.name }}</FButton><FButton variant="ghost">Cancel</FButton></div>
        </form>
    </AppShell>

    <!-- A fresh portal: import, then check -->
    <AppShell v-else active="org" :crumbs="['Administration', 'Org structure']" title="Org structure" description="Import the regiment from the Cav roster, then check what it could not read.">
        <ol class="max-w-[720px] space-y-3">
            <li :class="[panel, 'flex gap-4 border-primary px-5 py-4']">
                <span class="grid size-7 shrink-0 place-items-center rounded-full bg-primary text-[13px] font-semibold text-primary-foreground">1</span>
                <div><p class="font-semibold">Import from the Cav roster</p><p class="text-[13px] text-muted-foreground">Builds the units from regiment down to section and maps each position to its unit. Running it again only adds what is new.</p><FButton variant="primary" class="mt-3"><PhCloudArrowDown class="size-4" aria-hidden="true" />Import from Cav roster</FButton></div>
            </li>
            <li v-for="(step, index) in ['Check the positions it could not read', 'Set the game on each battalion', 'Sort the billets that need a look']" :key="step" :class="[panel, 'flex gap-4 px-5 py-4 text-muted-foreground']">
                <span class="grid size-7 shrink-0 place-items-center rounded-full border border-border text-[13px] font-semibold">{{ index + 2 }}</span>
                <p class="self-center font-semibold">{{ step }}</p>
            </li>
        </ol>
        <p class="mt-4 max-w-[720px] text-[13px] text-muted-foreground">A typical import builds about {{ importResult.units }} units and {{ importResult.mappings }} position mappings.</p>
    </AppShell>
</template>

